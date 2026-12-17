<?php

namespace AppBundle\Service;

use AppBundle\Entity\Sylius\Customer;
use AppBundle\Sylius\Customer\CustomerInterface;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;

/**
 * Folds a guest's sylius_customer row into the row of a real account, then
 * drops the guest row.
 *
 * Why raw SQL rather than the Query Builder the project otherwise prefers:
 *
 *  - Sylius.Customer.orm.xml maps "orders" with cascade-all, so
 *    $em->remove($guest) would delete the guest's orders -- the very data
 *    this class exists to rescue. Same story for the orphan-removal on the
 *    three credential one-to-ones.
 *  - sylius_customer_address is a join table with no entity behind it, and
 *    "tagging" is reached by (resource_class, resource_id) with no foreign
 *    key at all. Neither is expressible in DQL.
 *
 * src/Command/DeduplicateCustomerAddressesCommand.php is the existing
 * precedent for raw DML against these tables.
 *
 * This class deliberately does NOT open a transaction -- the caller wraps the
 * merge and the follow-up email change together, because the guest row has to
 * be gone before the account's email can be updated onto it.
 */
class CustomerMerger
{
    /**
     * Every foreign key pointing at sylius_customer, as
     * "table" => "column". Taken from pg_constraint, not from the mappings,
     * so nothing is missed.
     *
     * Handled separately below, and so absent here: api_user (a guest has
     * none, and it is guarded), sylius_customer_address (composite PK),
     * both referral columns (referred_id is unique, and either column can
     * turn a referral into a self-reference), and the three credential
     * tables (unique customer_id, so only one row can survive).
     */
    private const SIMPLE_REFERENCES = [
        'sylius_order' => 'customer_id',
        // Second, easily-missed FK: group-order "players".
        // @see AppBundle\Sylius\Order\OrderModifier
        'sylius_order_item' => 'customer_id',
        'loyalty_points_entry' => 'customer_id',
        'marketing_campaign_recipient' => 'customer_id',
        'gift_card' => 'purchaser_id',
    ];

    private const CREDENTIAL_TABLES = [
        'sylius_customer_loopeat_credentials',
        'sylius_customer_edenred_credentials',
        'sylius_customer_paygreen_details',
    ];

    public function __construct(
        private readonly Connection $connection,
        private readonly LoggerInterface $logger)
    {
    }

    /**
     * @param CustomerInterface $target the account's own row; survives
     * @param CustomerInterface $guest  the guest's row; is deleted
     */
    public function merge(CustomerInterface $target, CustomerInterface $guest): void
    {
        if ($target === $guest || $target->getId() === $guest->getId()) {
            throw new \InvalidArgumentException('Cannot merge a customer into itself.');
        }

        if ($guest->hasUser()) {
            throw new \InvalidArgumentException(
                sprintf('Customer #%d has a user account; only guest customers can be merged.', $guest->getId())
            );
        }

        $targetId = $target->getId();
        $guestId = $guest->getId();

        foreach (self::SIMPLE_REFERENCES as $table => $column) {
            $this->connection->executeStatement(
                sprintf('UPDATE %s SET %s = :target WHERE %s = :guest', $table, $column, $column),
                ['target' => $targetId, 'guest' => $guestId]
            );
        }

        $this->mergeAddresses($targetId, $guestId);
        $this->mergeTags($targetId, $guestId);
        $this->mergeReferrals($targetId, $guestId);
        $this->mergeCredentials($targetId, $guestId);
        $this->fillBlanks($targetId, $guestId);

        $this->connection->executeStatement(
            'DELETE FROM sylius_customer WHERE id = :guest',
            ['guest' => $guestId]
        );

        $this->logger->info('Merged guest customer into account customer', [
            'guest_customer_id' => $guestId,
            'target_customer_id' => $targetId,
        ]);
    }

    /**
     * (customer_id, address_id) is the primary key, so an address both rows
     * already share would collide. Move what the target lacks, drop the rest.
     */
    private function mergeAddresses(int $targetId, int $guestId): void
    {
        $this->connection->executeStatement(
            'UPDATE sylius_customer_address SET customer_id = :target
             WHERE customer_id = :guest
               AND address_id NOT IN (SELECT address_id FROM sylius_customer_address WHERE customer_id = :target)',
            ['target' => $targetId, 'guest' => $guestId]
        );

        // Whatever is left is a duplicate. The FK is ON DELETE CASCADE, so
        // these would go anyway -- being explicit keeps the intent readable.
        $this->connection->executeStatement(
            'DELETE FROM sylius_customer_address WHERE customer_id = :guest',
            ['guest' => $guestId]
        );
    }

    /**
     * Tags live in "tagging" keyed by (resource_class, resource_id) with no
     * foreign key, so nothing cascades here -- they have to be moved by hand,
     * respecting the tagging_unique index.
     */
    private function mergeTags(int $targetId, int $guestId): void
    {
        $resourceClass = Customer::class;

        $this->connection->executeStatement(
            'UPDATE tagging SET resource_id = :target
             WHERE resource_class = :class
               AND resource_id = :guest
               AND tag_id NOT IN (
                   SELECT tag_id FROM tagging WHERE resource_class = :class AND resource_id = :target
               )',
            ['target' => $targetId, 'guest' => $guestId, 'class' => $resourceClass]
        );

        $this->connection->executeStatement(
            'DELETE FROM tagging WHERE resource_class = :class AND resource_id = :guest',
            ['guest' => $guestId, 'class' => $resourceClass]
        );
    }

    /**
     * Both referral columns are NOT NULL, and referred_id is UNIQUE: a
     * customer can be referred only once. Two hazards here, in order.
     */
    private function mergeReferrals(int $targetId, int $guestId): void
    {
        // 1. A referral that links the two rows to each other would become a
        // self-referral the moment they are the same row. Drop it.
        $this->connection->executeStatement(
            'DELETE FROM referral
             WHERE (referrer_id = :guest AND referred_id = :target)
                OR (referrer_id = :target AND referred_id = :guest)',
            ['target' => $targetId, 'guest' => $guestId]
        );

        $this->connection->executeStatement(
            'UPDATE referral SET referrer_id = :target WHERE referrer_id = :guest',
            ['target' => $targetId, 'guest' => $guestId]
        );

        // 2. referred_id is unique. If the account was already referred by
        // somebody, that stands and the guest's row goes.
        $targetIsReferred = (bool) $this->connection->fetchOne(
            'SELECT 1 FROM referral WHERE referred_id = :target',
            ['target' => $targetId]
        );

        if ($targetIsReferred) {
            $this->connection->executeStatement(
                'DELETE FROM referral WHERE referred_id = :guest',
                ['guest' => $guestId]
            );

            return;
        }

        $this->connection->executeStatement(
            'UPDATE referral SET referred_id = :target WHERE referred_id = :guest',
            ['target' => $targetId, 'guest' => $guestId]
        );
    }

    /**
     * customer_id is UNIQUE on each credential table, so the two rows cannot
     * both survive. The account's own credentials win; in practice only
     * Paygreen is reachable for a guest (LoopEat and Edenred need an OAuth
     * round-trip, which needs an account), but all three are handled.
     */
    private function mergeCredentials(int $targetId, int $guestId): void
    {
        foreach (self::CREDENTIAL_TABLES as $table) {
            $targetHasOne = (bool) $this->connection->fetchOne(
                sprintf('SELECT 1 FROM %s WHERE customer_id = :target', $table),
                ['target' => $targetId]
            );

            if ($targetHasOne) {
                $this->connection->executeStatement(
                    sprintf('DELETE FROM %s WHERE customer_id = :guest', $table),
                    ['guest' => $guestId]
                );

                continue;
            }

            $this->connection->executeStatement(
                sprintf('UPDATE %s SET customer_id = :target WHERE customer_id = :guest', $table),
                ['target' => $targetId, 'guest' => $guestId]
            );
        }
    }

    /**
     * The account wins every conflict; the guest's details only fill in what
     * the account never had.
     *
     * first_name and last_name move together, never one without the other.
     * They are not independent fields in practice: Customer::setFullName()
     * puts the whole name in first_name and blanks last_name, so filling
     * just the empty half would splice two people's names into one --
     * "Alexandre Segura" + "Dupont".
     *
     * successful_referral_count is the exception to "the account wins": it is
     * a denormalised counter behind the referral reward levels, and
     * mergeReferrals() has just moved the guest's referrer_id rows over, so
     * the counter has to follow them.
     *
     * Columns left alone on purpose:
     *  - subscribed_to_newsletter is a consent flag. Merging must never opt
     *    somebody in.
     *  - referral_code is unique and still held by the guest row at this
     *    point, so writing it here would collide. The account keeps its own;
     *    a guest has none anyway, since codes are minted at registration.
     *  - email/email_canonical, which the caller sets afterwards through the
     *    ORM so CustomerListener can recompute referral_canonical_email.
     */
    private function fillBlanks(int $targetId, int $guestId): void
    {
        $this->connection->executeStatement(
            "UPDATE sylius_customer AS t SET
                 first_name = CASE WHEN COALESCE(t.first_name, '') = '' AND COALESCE(t.last_name, '') = ''
                                   THEN g.first_name ELSE t.first_name END,
                 last_name  = CASE WHEN COALESCE(t.first_name, '') = '' AND COALESCE(t.last_name, '') = ''
                                   THEN g.last_name  ELSE t.last_name  END,
                 phone_number = COALESCE(NULLIF(t.phone_number, ''), g.phone_number),
                 default_address_id = COALESCE(t.default_address_id, g.default_address_id),
                 successful_referral_count = t.successful_referral_count + g.successful_referral_count
             FROM sylius_customer AS g
             WHERE t.id = :target AND g.id = :guest",
            ['target' => $targetId, 'guest' => $guestId]
        );
    }
}
