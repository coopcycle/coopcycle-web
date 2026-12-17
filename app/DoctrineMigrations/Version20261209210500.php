<?php

declare(strict_types=1);

namespace Application\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * nucleos/user-bundle 3 removes the canonical fields.
 *
 * Until now username_canonical and email_canonical held the lowercased values
 * and carried the unique indexes, while username and email kept whatever case
 * the user typed. nucleos 3 drops those columns, lowercases username and email
 * in the setters, and looks users up with
 * findUserBy(['email' => strtolower($email)]).
 *
 * So the stored username and email have to be lowercased here. A row left in
 * mixed case would simply stop being found -- that user could not log in, and
 * would be able to register again over the top.
 */
final class Version20261209210500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Drop the nucleos canonical fields, lowercasing username and email in their place.';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\PostgreSQLPlatform,
            'Written for PostgreSQL.'
        );

        // The unique indexes are on the canonical columns today, so lowercasing
        // username and email cannot collide *unless* a canonical value drifted
        // from its source column -- which only happens if a row was written
        // around the entity, by raw SQL or an import. Check before destroying
        // the evidence: after the columns are dropped there is no way to tell
        // which of two colliding rows was which.
        foreach (['username', 'email'] as $column) {
            $lowered = $this->asciiLower($column);

            $duplicates = $this->connection->fetchFirstColumn(sprintf(
                'SELECT %1$s FROM api_user GROUP BY %1$s HAVING count(*) > 1 ORDER BY 1 LIMIT 20',
                $lowered
            ));

            $this->abortIf(
                [] !== $duplicates,
                sprintf(
                    'Users share a %1$s once lowercased, so they cannot all keep it: %2$s. '
                    . 'List them with: SELECT id, username, email, enabled, last_login, created_at '
                    . 'FROM api_user WHERE lower(%1$s) IN (SELECT lower(%1$s) FROM api_user '
                    . 'GROUP BY lower(%1$s) HAVING count(*) > 1) ORDER BY lower(%1$s), last_login '
                    . 'DESC NULLS LAST. Only one of each set can keep the value: free up the others '
                    . 'by renaming or deleting them -- disabling an account is not enough, the row '
                    . 'still holds the %1$s. Then run this migration again.',
                    $column,
                    implode(', ', $duplicates)
                )
            );
        }

        foreach (['username', 'email'] as $column) {
            $lowered = $this->asciiLower($column);
            $this->addSql(sprintf('UPDATE api_user SET %1$s = %2$s WHERE %1$s <> %2$s', $column, $lowered));
        }

        $this->addSql('DROP INDEX uniq_ac64a0ba92fc23a8');
        $this->addSql('DROP INDEX uniq_ac64a0baa0d96fbf');
        $this->addSql('ALTER TABLE api_user DROP username_canonical');
        $this->addSql('ALTER TABLE api_user DROP email_canonical');

        $this->addSql('CREATE UNIQUE INDEX UNIQ_AC64A0BAF85E0677 ON api_user (username)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_AC64A0BAE7927C74 ON api_user (email)');
    }

    public function down(Schema $schema): void
    {
        // The columns come back, but the original casing of username and email
        // does not: it was overwritten above and nothing recorded it.
        $this->addSql('DROP INDEX UNIQ_AC64A0BAF85E0677');
        $this->addSql('DROP INDEX UNIQ_AC64A0BAE7927C74');

        $this->addSql('ALTER TABLE api_user ADD username_canonical VARCHAR(180)');
        $this->addSql('ALTER TABLE api_user ADD email_canonical VARCHAR(180)');
        $this->addSql('UPDATE api_user SET username_canonical = lower(username), email_canonical = lower(email)');
        $this->addSql('ALTER TABLE api_user ALTER username_canonical SET NOT NULL');
        $this->addSql('ALTER TABLE api_user ALTER email_canonical SET NOT NULL');

        $this->addSql('CREATE UNIQUE INDEX uniq_ac64a0ba92fc23a8 ON api_user (username_canonical)');
        $this->addSql('CREATE UNIQUE INDEX uniq_ac64a0baa0d96fbf ON api_user (email_canonical)');
    }

    /**
     * PHP's strtolower() as a SQL expression.
     *
     * Not lower(): Postgres lowercases the whole Unicode range, PHP's
     * strtolower() has been ASCII-only since 8.2, and they disagree on
     * anything accented -- lower('ÉMILE@x.com') is 'émile@x.com' where
     * strtolower() gives 'Émile@x.com'. Lowercasing a column with lower()
     * would then store a value the application can never look it up by, and
     * lock that user out: the thing this migration exists to avoid.
     *
     * Belt and braces, in truth. Usernames are [a-zA-Z0-9_] by validation and
     * the e-mail mode is html5, which is ASCII too, so only a row predating
     * those rules could differ. It costs nothing to be exact, and the cost of
     * being wrong is an account nobody can sign into.
     */
    private function asciiLower(string $column): string
    {
        return sprintf(
            "translate(%s, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz')",
            $column
        );
    }
}
