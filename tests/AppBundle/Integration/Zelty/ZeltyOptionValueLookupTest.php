<?php

namespace Tests\AppBundle\Integration\Zelty;

use ApiPlatform\Metadata\Post;
use AppBundle\Entity\LocalBusiness;
use AppBundle\Entity\Sylius\ProductOption;
use AppBundle\Entity\Sylius\ProductOptionValue;
use AppBundle\Integration\Zelty\Dto\ZeltyOptionWebhookPayload;
use AppBundle\Integration\Zelty\ZeltyActivityRecorder;
use AppBundle\Integration\Zelty\ZeltyOptionWebhookProcessor;
use AppBundle\Integration\Zelty\ZeltyRestaurantResolver;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Real-DB test: this lookup is a query, and it has been wrong twice.
 *
 * It was originally sprintf('%d_%d', $id, $zeltyRestaurantId) — "%d" on a
 * "ZOV…" id yields 0, and the suffix was Zelty's restaurant id rather than
 * ours, so no option webhook ever matched anything. The replacement then
 * assumed the id is always the prefixed "ZOV…" form and missed values whose
 * catalog sent bare numeric ids.
 *
 * ZeltyOptionMapper codes a value "{zeltyValueId}_{coopcycleRestaurantId}"
 * using verbatim whatever the catalog sent, so both forms are real and both
 * are covered here. Mocking the repository, as the scoping tests do, would
 * assert nothing about which row comes back.
 */
class ZeltyOptionValueLookupTest extends KernelTestCase
{
    private const OUR_ZELTY_ID = 877101;

    private ?EntityManagerInterface $em = null;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->beginTransaction();
    }

    protected function tearDown(): void
    {
        if ($this->em !== null && $this->em->getConnection()->isTransactionActive()) {
            $this->em->rollback();
        }

        parent::tearDown();
    }

    /**
     * The live catalogs ship prefixed ids.
     */
    public function testAPrefixedIdFindsItsValue(): void
    {
        [$restaurant, $value] = $this->optionValue('ZOV1211700');

        $this->disable($restaurant, 'ZOV1211700');

        $this->assertFalse($value->isEnabled());
    }

    /**
     * ...but a webhook may carry the bare id for the same value.
     */
    public function testABareIdFindsAPrefixedValue(): void
    {
        [$restaurant, $value] = $this->optionValue('ZOV1211700');

        $this->disable($restaurant, '1211700');

        $this->assertFalse($value->isEnabled());
    }

    public function testABareIdFindsABareValue(): void
    {
        [$restaurant, $value] = $this->optionValue('9011');

        $this->disable($restaurant, '9011');

        $this->assertFalse($value->isEnabled());
    }

    public function testAPrefixedIdFindsABareValue(): void
    {
        [$restaurant, $value] = $this->optionValue('9011');

        $this->disable($restaurant, 'ZOV9011');

        $this->assertFalse($value->isEnabled());
    }

    /**
     * The same Zelty value id exists at every location of a brand, so the
     * lookup must never reach across shops.
     */
    public function testAValueBelongingToAnotherShopIsNotTouched(): void
    {
        [, $ours]   = $this->optionValue('ZOV1211700');
        [, $theirs] = $this->optionValue('ZOV1211700', zeltyRestaurantId: 877102);

        $this->disable($this->shopFor($ours), 'ZOV1211700');

        $this->assertFalse($ours->isEnabled());
        $this->assertTrue($theirs->isEnabled(), 'another location must keep its own value');
    }

    private function disable(LocalBusiness $restaurant, string $zeltyValueId): void
    {
        $resolver = $this->createMock(ZeltyRestaurantResolver::class);
        $resolver->method('resolve')->willReturn($restaurant);

        $processor = new ZeltyOptionWebhookProcessor(
            $this->em,
            $this->createMock(ZeltyActivityRecorder::class),
            $resolver
        );

        $processor->process(
            new ZeltyOptionWebhookPayload(
                eventName: 'option.update',
                restaurantId: $restaurant->getZeltyRestaurantId() ?? 0,
                data: ['options' => [[
                    'id'      => 901,
                    'disable' => true,
                    'values'  => [['id' => $zeltyValueId]],
                ]]],
            ),
            new Post()
        );
    }

    private function shopFor(ProductOptionValue $value): LocalBusiness
    {
        return $value->getOption()->getRestaurant();
    }

    /**
     * @return array{0: LocalBusiness, 1: ProductOptionValue}
     */
    private function optionValue(string $zeltyValueId, int $zeltyRestaurantId = self::OUR_ZELTY_ID): array
    {
        $restaurant = new LocalBusiness();
        $restaurant->setName('Zelty shop ' . uniqid());
        $restaurant->setZeltyApiKey('test-key-' . uniqid());
        $restaurant->setZeltyRestaurantId($zeltyRestaurantId);
        $this->em->persist($restaurant);

        $option = new ProductOption();
        $option->setCode('ZO901_' . uniqid());
        $option->setRestaurant($restaurant);
        $option->setCurrentLocale('fr');
        $option->setFallbackLocale('fr');
        $option->setName('Garnitures');
        $this->em->persist($option);

        // Exactly as ZeltyOptionMapper writes it.
        $value = new ProductOptionValue();
        $value->setCode(sprintf('%s_%d', $zeltyValueId, $restaurant->getId() ?? 0));
        $value->setCurrentLocale('fr');
        $value->setFallbackLocale('fr');
        $value->setValue('Olives');
        $value->setEnabled(true);
        $value->setZeltyId($zeltyValueId);
        $option->addValue($value);
        $this->em->persist($value);

        $this->em->flush();

        // The code carries the restaurant id, which only exists after the
        // insert, so write it the way the mapper would on the next import.
        $value->setCode(sprintf('%s_%d', $zeltyValueId, $restaurant->getId()));
        $this->em->flush();

        return [$restaurant, $value];
    }
}
