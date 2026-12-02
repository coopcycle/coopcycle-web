<?php

declare(strict_types=1);

namespace Tests\AppBundle\Entity\Task;

use AppBundle\Entity\Task\RecurrenceRule;
use AppBundle\Entity\Task\RecurrenceRuleGeneration;
use AppBundle\Entity\Task\RecurrenceRuleGenerationRepository;
use AppBundle\Fixtures\DatabasePurger;
use Doctrine\ORM\EntityManagerInterface;
use Recurr\Rule;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The lock that keeps a date from being generated twice is enforced by the
 * database, so it is only worth testing against one.
 */
class RecurrenceRuleGenerationRepositoryTest extends KernelTestCase
{
    private const DATE = '2030-01-15';

    private ?EntityManagerInterface $entityManager;
    private RecurrenceRuleGenerationRepository $repository;

    protected function setUp(): void
    {
        parent::setUp();
        self::bootKernel();

        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->repository = self::getContainer()->get(RecurrenceRuleGenerationRepository::class);

        $this->entityManager->getConnection()->executeStatement('DELETE FROM task_rrule_generation');
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $this->entityManager->close();
        $this->entityManager = null;
    }

    public function testClaimsADateNobodyHasTaken()
    {
        $this->assertTrue($this->repository->claim(self::DATE));

        $generation = $this->repository->findOneByDate(self::DATE);

        $this->assertNotNull($generation);
        $this->assertEquals(RecurrenceRuleGeneration::STATUS_PENDING, $generation->getStatus());
        $this->assertEquals(0, $generation->getAttempts());
    }

    public function testDoesNotClaimADateAlreadyQueued()
    {
        $this->assertTrue($this->repository->claim(self::DATE));

        // A second dispatcher opening the dashboard before the worker got to it
        $this->assertFalse($this->repository->claim(self::DATE));
    }

    public function testDoesNotClaimADateBeingGenerated()
    {
        $this->repository->claim(self::DATE);

        $generation = $this->repository->findOneByDate(self::DATE);
        $generation->start();
        $this->entityManager->flush();

        $this->assertFalse($this->repository->claim(self::DATE));
    }

    public function testClaimsADateWhoseRunWentQuiet()
    {
        $this->repository->claim(self::DATE);

        $generation = $this->repository->findOneByDate(self::DATE);
        $generation->start();
        $this->entityManager->flush();

        // The worker was killed mid-generation and nothing ever finished the
        // row, so the date must not stay locked for good
        $this->entityManager->getConnection()->executeStatement(
            "UPDATE task_rrule_generation SET updated_at = updated_at - INTERVAL '1 hour' WHERE date = :date",
            ['date' => self::DATE]
        );

        $this->assertTrue($this->repository->claim(self::DATE));

        $this->entityManager->refresh($generation);

        $this->assertEquals(RecurrenceRuleGeneration::STATUS_PENDING, $generation->getStatus());
    }

    /**
     * Two rules, last changed well before any run of the tests below
     *
     * @return RecurrenceRule[]
     */
    private function loadRecurrenceRules(): array
    {
        $dbPurger = self::getContainer()->get(DatabasePurger::class);
        $dbPurger->purge();
        $dbPurger->resetSequences();

        $fixturesLoader = self::getContainer()->get('fidry_alice_data_fixtures.loader.doctrine');
        $fixturesLoader->load([
            __DIR__.'/../../../../fixtures/ORM/settings_mandatory.yml',
            __DIR__.'/../../../../fixtures/ORM/sylius_channels.yml',
            __DIR__.'/../../../../fixtures/ORM/sylius_products.yml',
            __DIR__.'/../../../../fixtures/ORM/sylius_taxation.yml',
            __DIR__.'/../../../../fixtures/ORM/payment_methods.yml',
            __DIR__.'/../../../../fixtures/ORM/recurrence_rules_generate_orders.yml',
        ], $_SERVER);

        // Timestamps are stored to the second: without this, a rule loaded in
        // the same second as the run starts would read as changed since
        $this->entityManager->getConnection()->executeStatement(
            "UPDATE task_rrule SET created_at = created_at - INTERVAL '1 day', updated_at = updated_at - INTERVAL '1 day'"
        );

        $this->entityManager->clear();

        return $this->entityManager->getRepository(RecurrenceRule::class)->findBy([], ['id' => 'ASC']);
    }

    private function completeRun(): RecurrenceRuleGeneration
    {
        $this->repository->claim(self::DATE);

        $generation = $this->repository->findOneByDate(self::DATE);
        $generation->start();
        $generation->succeed();
        $generation->finish();
        $this->entityManager->flush();

        $this->assertEquals(RecurrenceRuleGeneration::STATUS_COMPLETED, $generation->getStatus());

        return $generation;
    }

    public function testDoesNotClaimADateAlreadyGenerated()
    {
        $this->loadRecurrenceRules();

        $this->completeRun();

        // The dashboard and the apps ask for the date each time they load
        $this->assertFalse($this->repository->claim(self::DATE));
        $this->assertFalse($this->repository->claim(self::DATE));
    }

    public function testClaimsADateAgainOnceARuleChanged()
    {
        [$firstRule] = $this->loadRecurrenceRules();

        $generation = $this->completeRun();

        $this->assertFalse($this->repository->claim(self::DATE));

        // Paused, edited or created after the run: the run may have missed it
        $firstRule->setPaused(true);
        $this->entityManager->flush();

        $this->assertTrue($this->repository->claim(self::DATE));

        $this->entityManager->refresh($generation);

        $this->assertEquals(RecurrenceRuleGeneration::STATUS_PENDING, $generation->getStatus());
        $this->assertEquals(0, $generation->getSucceeded());
        $this->assertNull($generation->getFinishedAt());
    }

    public function testClaimsADateAgainOnceANewRuleIsCreated()
    {
        [$firstRule] = $this->loadRecurrenceRules();

        $this->completeRun();

        $rule = new RecurrenceRule();
        $rule->setStore($firstRule->getStore());
        $rule->setRule(new Rule('FREQ=WEEKLY;BYDAY=TU'));
        $rule->setTemplate($firstRule->getTemplate());
        $rule->setGenerateOrders(true);

        $this->entityManager->persist($rule);
        $this->entityManager->flush();

        $this->assertTrue($this->repository->claim(self::DATE));
    }

    public function testClaimsADateAgainOnceTheRunFailed()
    {
        $this->repository->claim(self::DATE);

        $generation = $this->repository->findOneByDate(self::DATE);
        $generation->start();
        $generation->fail(1, 'Something went wrong');
        $generation->finish();
        $this->entityManager->flush();

        $this->assertEquals(RecurrenceRuleGeneration::STATUS_FAILED, $generation->getStatus());

        $createdAt = $generation->getCreatedAt();

        // A failed run is tried again
        $this->assertTrue($this->repository->claim(self::DATE));

        $this->entityManager->refresh($generation);

        // The upsert re-queues the row it finds, it does not replace it
        $this->assertEquals($createdAt, $generation->getCreatedAt());

        $this->assertEquals(RecurrenceRuleGeneration::STATUS_PENDING, $generation->getStatus());
        $this->assertEquals(0, $generation->getAttempts());
        $this->assertEquals(0, $generation->getFailed());
        $this->assertEquals([], $generation->getErrors());
        $this->assertNull($generation->getFinishedAt());
    }
}
