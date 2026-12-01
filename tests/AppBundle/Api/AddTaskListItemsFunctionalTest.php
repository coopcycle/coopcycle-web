<?php

namespace Tests\AppBundle\Api;

use ApiPlatform\Symfony\Bundle\Test\ApiTestCase;
use AppBundle\Entity\Address;
use AppBundle\Entity\Base\GeoCoordinates;
use AppBundle\Entity\Task;
use AppBundle\Entity\TaskList;
use AppBundle\Entity\User;
use AppBundle\Fixtures\DatabasePurger;
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Nucleos\UserBundle\Model\UserManager as UserManagerInterface;
use Nucleos\UserBundle\Util\UserManipulator;

/**
 * `POST /api/task_lists/{id}/items` names what it wants. Everything it does
 * not name has to survive untouched — that is the whole point of it existing
 * next to `set_items`.
 *
 * @see https://github.com/coopcycle/coopcycle-web/issues/5372
 */
class AddTaskListItemsFunctionalTest extends ApiTestCase
{
    private $entityManager;

    protected function setUp(): void
    {
        parent::setUp();
        self::bootKernel();

        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);

        $dbPurger = self::getContainer()->get(DatabasePurger::class);
        $dbPurger->purge();
        $dbPurger->resetSequences();
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        $this->entityManager->close();
        $this->entityManager = null;
    }

    private function createTask(\DateTime $date, int $minute): Task
    {
        $geo = new GeoCoordinates('48.86'.str_pad((string) $minute, 4, '0', STR_PAD_LEFT), '2.33');

        $address = new Address();
        $address->setStreetAddress(sprintf('%d, rue de Test, Paris', $minute));
        $address->setAddressLocality('Paris');
        $address->setPostalCode('75001');
        $address->setGeo($geo);

        $task = new Task();
        $task->setAddress($address);
        $task->setAfter((clone $date)->setTime(10, 0));
        $task->setBefore((clone $date)->setTime(18, 0));

        $this->entityManager->persist($address);
        $this->entityManager->persist($task);

        return $task;
    }

    /**
     * @return array{0: User, 1: User, 2: User} dispatcher, and two couriers
     */
    private function bootstrapUsers(): array
    {
        $userManipulator = self::getContainer()->get(UserManipulator::class);
        $userManager = self::getContainer()->get(UserManagerInterface::class);
        $fixturesLoader = self::getContainer()->get('fidry_alice_data_fixtures.loader.doctrine');

        $fixturesLoader->load([
            __DIR__.'/../../../fixtures/ORM/settings_mandatory.yml',
            __DIR__.'/../../../fixtures/ORM/sylius_channels.yml',
        ], $_SERVER);

        $userManipulator->create('dispatcher', '12345678', 'dispatcher@demo.coopcycle.org', true, false);
        $userManipulator->addRole('dispatcher', 'ROLE_ADMIN');

        foreach (['courier', 'courier2'] as $username) {
            $userManipulator->create($username, '12345678', $username.'@demo.coopcycle.org', true, false);
            $userManipulator->addRole($username, 'ROLE_COURIER');
        }

        return [
            $userManager->findUserByUsername('dispatcher'),
            $userManager->findUserByUsername('courier'),
            $userManager->findUserByUsername('courier2'),
        ];
    }

    /**
     * Assign tasks the way production does, letting the Doctrine subscribers
     * build the task list and its items.
     *
     * @param Task[] $tasks
     */
    private function assignAll(array $tasks, User $courier): void
    {
        foreach ($tasks as $task) {
            $task->assignTo($courier);
        }

        $this->entityManager->flush();
    }

    private function listFor(User $courier, \DateTime $date): TaskList
    {
        $taskList = $this->entityManager->getRepository(TaskList::class)
            ->findOneBy(['courier' => $courier, 'date' => $date]);

        $this->assertNotNull($taskList, sprintf('%s should have a task list', $courier->getUsername()));

        return $taskList;
    }

    /**
     * @return array<int, string> the task IRIs on a list, in order
     */
    private function readItemIris(int $taskListId): array
    {
        $rows = $this->entityManager->getConnection()->fetchAllAssociative(
            'SELECT task_id, tour_id FROM task_list_item WHERE parent_id = ? ORDER BY position ASC',
            [$taskListId]
        );

        return array_map(
            fn (array $row) => null !== $row['task_id']
                ? '/api/tasks/'.$row['task_id']
                : '/api/tours/'.$row['tour_id'],
            $rows
        );
    }

    private function client(User $admin)
    {
        $jwtManager = self::getContainer()->get(JWTTokenManagerInterface::class);

        return static::createClient(defaultOptions: [
            'headers' => ['authorization' => 'Bearer '.$jwtManager->create($admin)],
        ]);
    }

    /**
     * Putting a courier on the dispatch board opens their list through this,
     * so it has to be callable for a courier who already has one — adding the
     * same courier twice, or two dispatchers doing it at once.
     */
    public function testOpeningAListIsRepeatable()
    {
        [ $admin, $courier ] = $this->bootstrapUsers();

        $date = new \DateTime('today');

        $client = $this->client($admin);

        $payload = [
            'json' => [
                'courier' => '/api/users/'.$courier->getId(),
                'date' => $date->format('Y-m-d'),
            ],
        ];

        $client->request('POST', '/api/task_lists', $payload);
        $this->assertResponseIsSuccessful();
        $first = json_decode($client->getResponse()->getContent(), true);

        $client->request('POST', '/api/task_lists', $payload);
        $this->assertResponseIsSuccessful();
        $second = json_decode($client->getResponse()->getContent(), true);

        $this->assertSame(
            $first['@id'],
            $second['@id'],
            'the second call should hand back the same list, not fail on the unique constraint'
        );

        // The dashboard keys its task lists by username and addresses them by
        // IRI, so both have to be in the response it stores.
        $this->assertSame('courier', $second['username']);
        $this->assertSame([], $second['items']);
    }

    /**
     * A task named more than once in a single request, before it is on the
     * list. Only the first mention may create an item.
     */
    public function testNamingANewTaskTwiceInOneRequestFilesItOnce()
    {
        [ $admin, $courier ] = $this->bootstrapUsers();

        $date = new \DateTime('today');

        $pickup = $this->createTask($date, 1);
        $dropoff = $this->createTask($date, 2);
        $this->entityManager->flush();

        $iris = ['/api/tasks/'.$pickup->getId(), '/api/tasks/'.$dropoff->getId()];

        $this->entityManager->clear();

        $client = $this->client($admin);

        $client->request('POST', '/api/task_lists', ['json' => [
            'courier' => '/api/users/'.$courier->getId(),
            'date' => $date->format('Y-m-d'),
        ]]);
        $this->assertResponseIsSuccessful();
        $taskListId = (int) basename(json_decode($client->getResponse()->getContent(), true)['@id']);

        $client->request('POST', sprintf('/api/task_lists/%d/items', $taskListId), [
            'json' => ['items' => array_merge($iris, $iris)],
        ]);
        $this->assertResponseStatusCodeSame(201);

        $this->assertSame($iris, $this->readItemIris($taskListId));
    }

    public function testTheItemsAlreadyOnTheListAreLeftAlone()
    {
        [ $admin, $courier ] = $this->bootstrapUsers();

        $date = new \DateTime('today');

        $existing = [];
        for ($i = 0; $i < 5; $i++) {
            $existing[] = $this->createTask($date, $i);
        }
        $newTask = $this->createTask($date, 99);
        $this->entityManager->flush();

        $this->assignAll($existing, $courier);

        $taskListId = $this->listFor($courier, $date)->getId();
        $existingIris = array_map(fn (Task $t) => '/api/tasks/'.$t->getId(), $existing);
        $newTaskIri = '/api/tasks/'.$newTask->getId();

        $this->entityManager->clear();

        $client = $this->client($admin);
        $client->request('POST', sprintf('/api/task_lists/%d/items', $taskListId), [
            'json' => ['items' => [$newTaskIri]],
        ]);

        $this->assertResponseStatusCodeSame(201);

        $this->assertSame(
            array_merge($existingIris, [$newTaskIri]),
            $this->readItemIris($taskListId),
            'naming one task must not disturb the five that were already there'
        );
    }

    /**
     * The dashboard upserts this response straight into its store, so it has
     * to look like an ordinary task list: items flattened to IRIs, and the
     * canonical `@id` rather than this operation's URI.
     */
    public function testTheResponseIsAnOrdinaryTaskList()
    {
        [ $admin, $courier ] = $this->bootstrapUsers();

        $date = new \DateTime('today');

        $existing = $this->createTask($date, 1);
        $added = $this->createTask($date, 2);
        $this->entityManager->flush();

        $this->assignAll([$existing], $courier);

        $taskListId = $this->listFor($courier, $date)->getId();
        $existingIri = '/api/tasks/'.$existing->getId();
        $addedIri = '/api/tasks/'.$added->getId();

        $this->entityManager->clear();

        $client = $this->client($admin);
        $client->request('POST', sprintf('/api/task_lists/%d/items', $taskListId), [
            'json' => ['items' => [$addedIri]],
        ]);

        $this->assertResponseStatusCodeSame(201);

        $json = json_decode($client->getResponse()->getContent(), true);

        $this->assertSame(sprintf('/api/task_lists/%d', $taskListId), $json['@id']);
        $this->assertSame([$existingIri, $addedIri], $json['items']);
        $this->assertArrayHasKey('version', $json, 'the client needs it to write back safely');
    }

    public function testAnItemCanBeInsertedAtAPosition()
    {
        [ $admin, $courier ] = $this->bootstrapUsers();

        $date = new \DateTime('today');

        $existing = [];
        for ($i = 0; $i < 3; $i++) {
            $existing[] = $this->createTask($date, $i);
        }
        $newTask = $this->createTask($date, 99);
        $this->entityManager->flush();

        $this->assignAll($existing, $courier);

        $taskListId = $this->listFor($courier, $date)->getId();
        $existingIris = array_map(fn (Task $t) => '/api/tasks/'.$t->getId(), $existing);
        $newTaskIri = '/api/tasks/'.$newTask->getId();

        $this->entityManager->clear();

        $client = $this->client($admin);
        $client->request('POST', sprintf('/api/task_lists/%d/items', $taskListId), [
            'json' => ['items' => [$newTaskIri], 'position' => 1],
        ]);

        $this->assertResponseStatusCodeSame(201);

        $expected = [$existingIris[0], $newTaskIri, $existingIris[1], $existingIris[2]];

        $this->assertSame(
            $expected,
            $this->readItemIris($taskListId),
            'the task should land where the dispatcher dropped it'
        );

        // And the response has to agree with the database. Inserting an item
        // sets positions without reordering the in-memory collection, so a
        // client upserting this response would otherwise show the drop in the
        // wrong place until its next read.
        $this->assertSame(
            $expected,
            json_decode($client->getResponse()->getContent(), true)['items'],
            'the response should list the items in the order the list holds them'
        );
    }

    /**
     * A drag from one courier to another has to be one operation: the task
     * must not end up on both lists, nor on neither.
     */
    public function testATaskIsMovedOffTheListThatHeldIt()
    {
        [ $admin, $courier, $otherCourier ] = $this->bootstrapUsers();

        $date = new \DateTime('today');

        $task = $this->createTask($date, 1);
        $staysPut = $this->createTask($date, 2);
        $this->entityManager->flush();

        $this->assignAll([$task, $staysPut], $otherCourier);

        $sourceListId = $this->listFor($otherCourier, $date)->getId();
        $taskIri = '/api/tasks/'.$task->getId();
        $staysPutIri = '/api/tasks/'.$staysPut->getId();

        // The receiving courier has no list yet, which is the normal case for
        // the first assignment of the day.
        $this->entityManager->clear();

        $client = $this->client($admin);
        $client->request('POST', '/api/task_lists', [
            'json' => [
                'courier' => '/api/users/'.$courier->getId(),
                'date' => $date->format('Y-m-d'),
            ],
        ]);
        $this->assertResponseIsSuccessful();

        $targetListId = $this->listFor($courier, $date)->getId();

        $this->entityManager->clear();

        $client->request('POST', sprintf('/api/task_lists/%d/items', $targetListId), [
            'json' => ['items' => [$taskIri]],
        ]);

        $this->assertResponseStatusCodeSame(201);

        $this->assertSame(
            [$taskIri],
            $this->readItemIris($targetListId),
            'the task should be on the list it was dropped on'
        );
        $this->assertSame(
            [$staysPutIri],
            $this->readItemIris($sourceListId),
            'and gone from the one it came from, without taking its neighbour along'
        );
    }

    public function testNamingATaskTwiceMovesItRatherThanDuplicatingIt()
    {
        [ $admin, $courier ] = $this->bootstrapUsers();

        $date = new \DateTime('today');

        $tasks = [];
        for ($i = 0; $i < 3; $i++) {
            $tasks[] = $this->createTask($date, $i);
        }
        $this->entityManager->flush();

        $this->assignAll($tasks, $courier);

        $taskListId = $this->listFor($courier, $date)->getId();
        $iris = array_map(fn (Task $t) => '/api/tasks/'.$t->getId(), $tasks);

        $this->entityManager->clear();

        $client = $this->client($admin);
        $client->request('POST', sprintf('/api/task_lists/%d/items', $taskListId), [
            'json' => ['items' => [$iris[2]], 'position' => 0],
        ]);

        $this->assertResponseStatusCodeSame(201);

        $this->assertSame(
            [$iris[2], $iris[0], $iris[1]],
            $this->readItemIris($taskListId),
            'the task should have moved to the top, not been added a second time'
        );
    }

    /**
     * The guard from `rejectItemsFromOtherDays()` still applies: a task that
     * cannot be carried out that day is dropped rather than filed, so it stays
     * visible on the board for its own day.
     */
    public function testATaskFromAnotherDayIsNotFiled()
    {
        [ $admin, $courier ] = $this->bootstrapUsers();

        $date = new \DateTime('today');

        $onTime = $this->createTask($date, 1);
        $this->entityManager->flush();
        $this->assignAll([$onTime], $courier);

        $nextWeek = new \DateTime('today +7 days');
        $wrongDay = $this->createTask($nextWeek, 2);
        $this->entityManager->flush();

        $taskListId = $this->listFor($courier, $date)->getId();
        $onTimeIri = '/api/tasks/'.$onTime->getId();
        $wrongDayIri = '/api/tasks/'.$wrongDay->getId();

        $this->entityManager->clear();

        $client = $this->client($admin);
        $client->request('POST', sprintf('/api/task_lists/%d/items', $taskListId), [
            'json' => ['items' => [$wrongDayIri]],
        ]);

        $this->assertResponseStatusCodeSame(201);

        $this->assertSame(
            [$onTimeIri],
            $this->readItemIris($taskListId),
            'next week\'s task has no business on today\'s list'
        );
    }

    private function createTour(\DateTime $date, array $tasks): \AppBundle\Entity\Tour
    {
        $tour = new \AppBundle\Entity\Tour();
        $tour->setName('Tour de test');
        $tour->setDate($date);

        foreach ($tasks as $task) {
            $tour->addTask($task);
        }

        $this->entityManager->persist($tour);

        return $tour;
    }

    public function testRemovingAnItemLeavesTheRestOfTheListAlone()
    {
        [ $admin, $courier ] = $this->bootstrapUsers();

        $date = new \DateTime('today');

        $tasks = [];
        for ($i = 0; $i < 4; $i++) {
            $tasks[] = $this->createTask($date, $i);
        }
        $this->entityManager->flush();

        $this->assignAll($tasks, $courier);

        $taskListId = $this->listFor($courier, $date)->getId();
        $iris = array_map(fn (Task $t) => '/api/tasks/'.$t->getId(), $tasks);
        $removedId = $tasks[1]->getId();

        $this->entityManager->clear();

        $client = $this->client($admin);
        $client->request('DELETE', sprintf('/api/task_lists/%d/items/tasks/%d', $taskListId, $removedId));

        $this->assertResponseStatusCodeSame(204);

        $this->assertSame(
            [$iris[0], $iris[2], $iris[3]],
            $this->readItemIris($taskListId),
            'only the named task should be gone, and the positions should close up'
        );

        $removed = $this->entityManager->getRepository(Task::class)->find($removedId);
        $this->assertFalse(
            $removed->isAssigned(),
            'a task off the list must not stay assigned, or it becomes invisible on the board'
        );
    }

    /**
     * Clearing a list is one thing the dispatcher does. Doing it as one
     * request per item had each one renumbering every surviving row, so they
     * deadlocked against each other on `task_list_item`.
     */
    public function testAWholeListCanBeClearedInOneRequest()
    {
        [ $admin, $courier ] = $this->bootstrapUsers();

        $date = new \DateTime('today');

        $tasks = [];
        for ($i = 0; $i < 12; $i++) {
            $tasks[] = $this->createTask($date, $i);
        }
        $this->entityManager->flush();

        $this->assignAll($tasks, $courier);

        $taskListId = $this->listFor($courier, $date)->getId();
        $iris = array_map(fn (Task $t) => '/api/tasks/'.$t->getId(), $tasks);
        $ids = array_map(fn (Task $t) => $t->getId(), $tasks);

        $this->entityManager->clear();

        $client = $this->client($admin);
        $client->request('POST', sprintf('/api/task_lists/%d/items/remove', $taskListId), [
            'json' => ['items' => $iris],
        ]);

        $this->assertResponseStatusCodeSame(200);
        $this->assertSame([], $this->readItemIris($taskListId));

        foreach ($ids as $taskId) {
            $task = $this->entityManager->getRepository(Task::class)->find($taskId);
            $this->assertFalse($task->isAssigned(), 'everything on the list should be unassigned');
        }
    }

    public function testRemovingSomeItemsClosesUpThePositionsOnce()
    {
        [ $admin, $courier ] = $this->bootstrapUsers();

        $date = new \DateTime('today');

        $tasks = [];
        for ($i = 0; $i < 5; $i++) {
            $tasks[] = $this->createTask($date, $i);
        }
        $this->entityManager->flush();

        $this->assignAll($tasks, $courier);

        $taskListId = $this->listFor($courier, $date)->getId();
        $iris = array_map(fn (Task $t) => '/api/tasks/'.$t->getId(), $tasks);

        $this->entityManager->clear();

        $client = $this->client($admin);
        $client->request('POST', sprintf('/api/task_lists/%d/items/remove', $taskListId), [
            'json' => ['items' => [$iris[1], $iris[3]]],
        ]);

        $this->assertResponseStatusCodeSame(200);
        $this->assertSame([$iris[0], $iris[2], $iris[4]], $this->readItemIris($taskListId));

        $positions = $this->entityManager->getConnection()->fetchFirstColumn(
            'SELECT position FROM task_list_item WHERE parent_id = ? ORDER BY position ASC',
            [$taskListId]
        );
        $this->assertSame([0, 1, 2], array_map('intval', $positions));
    }

    /**
     * An item somebody else already took off is not an error: the batch is
     * applied as far as it still makes sense.
     */
    public function testRemovingWhatIsNoLongerThereIsNotAnError()
    {
        [ $admin, $courier ] = $this->bootstrapUsers();

        $date = new \DateTime('today');

        $onTheList = $this->createTask($date, 1);
        $neverOnIt = $this->createTask($date, 2);
        $this->entityManager->flush();

        $this->assignAll([$onTheList], $courier);

        $taskListId = $this->listFor($courier, $date)->getId();
        $iris = ['/api/tasks/'.$onTheList->getId(), '/api/tasks/'.$neverOnIt->getId()];

        $this->entityManager->clear();

        $client = $this->client($admin);
        $client->request('POST', sprintf('/api/task_lists/%d/items/remove', $taskListId), [
            'json' => ['items' => $iris],
        ]);

        $this->assertResponseStatusCodeSame(200);
        $this->assertSame([], $this->readItemIris($taskListId));
    }

    /**
     * @return string[] the SQL statements a request ran
     */
    private function queriesOf($client): array
    {
        $statements = [];

        foreach ($client->getProfile()->getCollector('db')->getQueries() as $queries) {
            foreach ($queries as $query) {
                $statements[] = preg_replace('/\s+/', ' ', is_array($query) ? $query['sql'] : $query->getSql());
            }
        }

        return $statements;
    }

    /**
     * Every mutation holds the list's row while it runs, so concurrent ones
     * queue instead of interleaving. They rewrite overlapping sets of
     * `task_list_item` rows, and interleaving got them deadlocked.
     *
     * @dataProvider mutations
     */
    public function testAMutationHoldsTheListWhileItRuns(string $method, string $path, ?array $body)
    {
        [ $admin, $courier ] = $this->bootstrapUsers();

        $date = new \DateTime('today');

        $tasks = [$this->createTask($date, 1), $this->createTask($date, 2)];
        $this->entityManager->flush();

        $this->assignAll($tasks, $courier);

        $taskListId = $this->listFor($courier, $date)->getId();
        $iris = array_map(fn (Task $t) => '/api/tasks/'.$t->getId(), $tasks);
        $version = (int) $this->entityManager->getConnection()->fetchOne(
            'SELECT version FROM task_list WHERE id = ?',
            [$taskListId]
        );

        $this->entityManager->clear();

        $client = $this->client($admin);
        $client->enableProfiler();

        $options = ['headers' => ['If-Match' => sprintf('"%d"', $version)]];

        if (null !== $body) {
            $options['json'] = ['items' => array_map(
                fn (string $placeholder) => strtr($placeholder, ['{task}' => $iris[0], '{task2}' => $iris[1]]),
                $body
            )];
        }

        $client->request($method, sprintf($path, $taskListId, $tasks[0]->getId()), $options);

        $this->assertResponseIsSuccessful();

        $locks = array_filter(
            $this->queriesOf($client),
            fn (string $sql) => str_contains($sql, 'FROM task_list t0') && str_contains($sql, 'FOR UPDATE')
        );

        $this->assertNotEmpty(
            $locks,
            sprintf('%s %s should take the row before writing to the list', $method, $path)
        );
    }

    public function mutations(): array
    {
        return [
            'adding items' => ['POST', '/api/task_lists/%d/items', ['{task}']],
            'removing items' => ['POST', '/api/task_lists/%d/items/remove', ['{task}']],
            'removing one item' => ['DELETE', '/api/task_lists/%d/items/tasks/%d', null],
            // Ordering is refused unless it names the whole list
            'reordering' => ['PUT', '/api/task_lists/%d/order', ['{task2}', '{task}']],
        ];
    }

    /**
     * Removal addresses a list that API Platform reads for us, so a list that
     * is not there is its 404 rather than ours. An item that is not there is
     * still ours.
     */
    public function testRemovingFromSomethingThatDoesNotExist()
    {
        [ $admin, $courier ] = $this->bootstrapUsers();

        $date = new \DateTime('today');
        $task = $this->createTask($date, 1);
        $this->entityManager->flush();

        $this->assignAll([$task], $courier);

        $taskListId = $this->listFor($courier, $date)->getId();
        $taskId = $task->getId();

        $this->entityManager->clear();

        $client = $this->client($admin);

        $client->request('DELETE', sprintf('/api/task_lists/999999/items/tasks/%d', $taskId));
        $this->assertResponseStatusCodeSame(404, 'no such task list');

        $client->request('DELETE', sprintf('/api/task_lists/%d/items/tasks/999999', $taskListId));
        $this->assertResponseStatusCodeSame(404, 'no such task');

        // Refused by the route's own requirement before any of this runs
        $client->request('DELETE', sprintf('/api/task_lists/%d/items/pigeons/%d', $taskListId, $taskId));
        $this->assertResponseStatusCodeSame(404, 'a list item is a task or a tour');
    }

    /**
     * The safety property that makes this endpoint better than omission: a
     * dispatcher working from a stale board cannot reach across and unassign
     * a task that has since moved to somebody else.
     */
    public function testRemovingATaskThatHasMovedOnDoesNothing()
    {
        [ $admin, $courier, $otherCourier ] = $this->bootstrapUsers();

        $date = new \DateTime('today');

        $task = $this->createTask($date, 1);
        $this->entityManager->flush();

        // It starts on the first courier's list, then moves to the second.
        $this->assignAll([$task], $courier);
        $staleListId = $this->listFor($courier, $date)->getId();

        $this->assignAll([$task], $otherCourier);
        $currentListId = $this->listFor($otherCourier, $date)->getId();

        $taskId = $task->getId();
        $taskIri = '/api/tasks/'.$taskId;

        $this->entityManager->clear();

        // The stale client still believes the task is on the first list.
        $client = $this->client($admin);
        $client->request('DELETE', sprintf('/api/task_lists/%d/items/tasks/%d', $staleListId, $taskId));

        $this->assertResponseStatusCodeSame(204);

        $this->assertSame(
            [$taskIri],
            $this->readItemIris($currentListId),
            'the task should still be where it actually is'
        );

        $current = $this->entityManager->getRepository(Task::class)->find($taskId);
        $this->assertTrue(
            $current->isAssigned(),
            'and still assigned: the stale call must not unassign somebody else\'s work'
        );
    }

    public function testRemovingATourUnassignsItsTasks()
    {
        [ $admin, $courier ] = $this->bootstrapUsers();

        $date = new \DateTime('today');

        $loose = $this->createTask($date, 1);
        $inTour = [$this->createTask($date, 2), $this->createTask($date, 3)];
        $this->entityManager->flush();

        $tour = $this->createTour($date, $inTour);
        $this->entityManager->flush();

        $this->assignAll([$loose], $courier);

        $taskListId = $this->listFor($courier, $date)->getId();
        $tourId = $tour->getId();
        $looseIri = '/api/tasks/'.$loose->getId();
        $inTourIds = array_map(fn (Task $t) => $t->getId(), $inTour);

        $this->entityManager->clear();

        $client = $this->client($admin);
        $client->request('POST', sprintf('/api/task_lists/%d/items', $taskListId), [
            'json' => ['items' => ['/api/tours/'.$tourId]],
        ]);
        $this->assertResponseStatusCodeSame(201);

        $this->entityManager->clear();

        $client->request('DELETE', sprintf('/api/task_lists/%d/items/tours/%d', $taskListId, $tourId));
        $this->assertResponseStatusCodeSame(204);

        $this->assertSame(
            [$looseIri],
            $this->readItemIris($taskListId),
            'the tour should be off the list, the loose task untouched'
        );

        foreach ($inTourIds as $taskId) {
            $task = $this->entityManager->getRepository(Task::class)->find($taskId);
            $this->assertFalse(
                $task->isAssigned(),
                'a tour\'s tasks go with it, or they are assigned to a courier whose list they are not on'
            );
        }
    }

    /**
     * A task that is on the list through a tour is not an item of the list.
     * Quietly doing nothing would read as the board ignoring the dispatcher.
     */
    public function testATaskInsideATourCannotBeRemovedOnItsOwn()
    {
        [ $admin, $courier ] = $this->bootstrapUsers();

        $date = new \DateTime('today');

        $inTour = [$this->createTask($date, 1), $this->createTask($date, 2)];
        $this->entityManager->flush();

        $tour = $this->createTour($date, $inTour);
        $this->entityManager->flush();

        $client = $this->client($admin);
        $client->request('POST', '/api/task_lists', [
            'json' => [
                'courier' => '/api/users/'.$courier->getId(),
                'date' => $date->format('Y-m-d'),
            ],
        ]);
        $this->assertResponseIsSuccessful();

        $taskListId = $this->listFor($courier, $date)->getId();
        $tourId = $tour->getId();
        $nestedTaskId = $inTour[0]->getId();

        $this->entityManager->clear();

        $client->request('POST', sprintf('/api/task_lists/%d/items', $taskListId), [
            'json' => ['items' => ['/api/tours/'.$tourId]],
        ]);
        $this->assertResponseStatusCodeSame(201);

        $client->request('DELETE', sprintf('/api/task_lists/%d/items/tasks/%d', $taskListId, $nestedTaskId));

        $this->assertResponseStatusCodeSame(422);
    }

    /**
     * Dragging a task from a courier's list into a tour on that same list is
     * two requests: the tour's PUT, and taking the task's own item off the
     * list. When the PUT lands first, the task is still on the list through
     * the tour, so it must stay assigned — otherwise the courier sees it and
     * is refused when completing it.
     */
    public function testATaskMovedIntoATourOfTheSameListStaysAssigned()
    {
        [ $admin, $courier ] = $this->bootstrapUsers();

        $date = new \DateTime('today');

        $loose = $this->createTask($date, 1);
        $inTour = [$this->createTask($date, 2), $this->createTask($date, 3)];
        $this->entityManager->flush();

        $tour = $this->createTour($date, $inTour);
        $this->entityManager->flush();

        $this->assignAll([$loose], $courier);

        $taskListId = $this->listFor($courier, $date)->getId();
        $tourId = $tour->getId();
        $looseId = $loose->getId();
        $inTourIris = array_map(fn (Task $t) => '/api/tasks/'.$t->getId(), $inTour);

        $this->entityManager->clear();

        $client = $this->client($admin);
        $client->request('POST', sprintf('/api/task_lists/%d/items', $taskListId), [
            'json' => ['items' => ['/api/tours/'.$tourId]],
        ]);
        $this->assertResponseStatusCodeSame(201);

        // The tour's PUT lands first: the task is now in the tour, and still
        // has its own item on the list.
        $client->request('PUT', '/api/tours/'.$tourId, [
            'json' => ['tasks' => [$inTourIris[0], '/api/tasks/'.$looseId, $inTourIris[1]]],
        ]);
        $this->assertResponseIsSuccessful();

        $client->request('POST', sprintf('/api/task_lists/%d/items/remove', $taskListId), [
            'json' => ['items' => ['/api/tasks/'.$looseId]],
        ]);
        $this->assertResponseStatusCodeSame(200);

        $this->assertSame(
            ['/api/tours/'.$tourId],
            $this->readItemIris($taskListId),
            'the task\'s own item should be gone, the tour left in place'
        );

        $moved = $this->entityManager->getRepository(Task::class)->find($looseId);
        $this->assertTrue(
            $moved->isAssigned(),
            'the task is still on the courier\'s list through the tour, so it must stay assigned'
        );
        $this->assertSame('courier', $moved->getAssignedCourier()->getUsername());
    }
}
