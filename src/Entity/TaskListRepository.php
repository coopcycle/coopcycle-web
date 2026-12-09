<?php

namespace AppBundle\Entity;

use ApiPlatform\Api\IriConverterInterface;
use AppBundle\Api\Dto\MyTaskListDto;
use AppBundle\Api\Dto\MyTaskDto;
use AppBundle\Api\Dto\MyTaskMetadataDto;
use AppBundle\Api\Dto\MyTourDto;
use AppBundle\Api\Dto\TaskMapper;
use AppBundle\Entity\Sylius\Order;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Security\Core\User\UserInterface;

class TaskListRepository extends ServiceEntityRepository
{
    public function __construct(
        ManagerRegistry $registry,
        private readonly TaskMapper $taskMapper,
        private readonly EntityManagerInterface $entityManager,
        private readonly IriConverterInterface $iriConverter,
    )
    {
        parent::__construct($registry, TaskList::class);
    }

    /**
     * @param bool $withTours When true, tours are returned as MyTourDto items wrapping
     *                        their own tasks, instead of being flattened into the list.
     *                        Opt-in only: every app version released before tours support
     *                        assumes MyTaskListDto::$items is a flat list of tasks.
     */
    public function findMyTaskListAsDto(UserInterface $user, \DateTime $date, bool $withTours = false): ?MyTaskListDto
    {

        /**
         * IMPORTANT: The queries below are optimized for list operations.
         * So that the number of queries is constant and does not depend on the number of tasks.
         * Be careful when adding/modifying them
         * (check Symfony Profiler/Doctine, the number of "Database Queries"
         * should be equal to the number of "Different statements").
         */

        $taskListQueryResult = $this->entityManager->createQueryBuilder()
            ->select([
                'tl',
                // objects are listed below to force them being hydrated / pre-fetched by Doctrine
                // https://www.doctrine-project.org/projects/doctrine-orm/en/3.2/reference/dql-doctrine-query-language.html#result-format
                'item',
                'tour',
                'tourItem',
            ])
            ->from(TaskList::class, 'tl')
            ->leftJoin('tl.items', 'item')
            ->leftJoin('item.tour', 'tour')
            ->leftJoin('tour.items', 'tourItem')
            ->where('tl.courier = :courier')
            ->andWhere('tl.date = :date')
            ->setParameter('courier', $user)
            ->setParameter('date', $date)
            ->getQuery()
            ->getResult();

        $taskList = $taskListQueryResult[0] ?? null;

        if (null === $taskList) {
            return null;
        }


        $orderedTaskIds = array_map(function (Task $task) {
            return $task->getId();
        }, $taskList->getTasks());

        $tasksQueryResult = $this->entityManager->createQueryBuilder()
            ->select([
                't',
                'delivery.id AS deliveryId',
                's.id AS storeId',
                'o.id AS orderId',
                'o.number AS orderNumber',
                'o.total AS orderTotal',
                'org.name AS organizationName',
                'loopeatDetails.returns AS loopeatReturns',
                // objects are listed below to force them being hydrated / pre-fetched by Doctrine
                // https://www.doctrine-project.org/projects/doctrine-orm/en/3.2/reference/dql-doctrine-query-language.html#result-format
                'taskPackage',
                'package',
            ])
            ->from(Task::class, 't')
            ->leftJoin('t.delivery', 'delivery')
            ->leftJoin('delivery.order', 'o')
            ->leftJoin('delivery.store', 's')
            ->leftJoin('t.organization', 'org')
            ->leftJoin('o.loopeatDetails', 'loopeatDetails')
            ->leftJoin('t.packages', 'taskPackage')
            ->leftJoin('taskPackage.package', 'package')
            ->where('t.id IN (:taskIds)')
            ->andWhere('t.status != :statusCancelled')
            ->setParameter('taskIds', $orderedTaskIds) // using IN might cause problems with large number of items
            ->setParameter('statusCancelled', Task::STATUS_CANCELLED)
            ->getQuery()
            ->getResult();


        $tasksByDeliveryId = array_reduce($tasksQueryResult, function ($carry, $row) {
            $deliveryId = $row['deliveryId'] ?? null;

            if (null === $deliveryId) {
                return $carry;
            }

            $task = $row[0];
            $carry[$deliveryId][] = $task; // append to an array
            return $carry;
        }, []);


        $tasksWithIncidentsQueryResult = $this->entityManager->createQueryBuilder()
            ->select([
                't.id AS taskId',
                'COUNT(incidents.id) AS incidentCount',
            ])
            ->from(Task::class, 't')
            ->leftJoin('t.incidents', 'incidents')
            ->where('t.id IN (:taskIds)')
            ->setParameter('taskIds', $orderedTaskIds) // using IN might cause problems with large number of items
            ->groupBy('t.id')
            ->getQuery()
            ->getResult();

        $tasksWithIncidents = array_reduce($tasksWithIncidentsQueryResult, function ($carry, $row) {
            $carry[$row['taskId']] = $row['incidentCount'];
            return $carry;
        }, []);


        $orderIds = array_reduce($tasksQueryResult, function ($carry, $row) {
            $orderId = $row['orderId'] ?? null;

            if (null === $orderId) {
                return $carry;
            }

            $carry[$orderId] = $orderId; // using an associative array to avoid duplicates
            return $carry;
        }, []);


        $paymentMethodsQueryResult = $this->entityManager->createQueryBuilder()
            ->select([
                'o.id AS orderId',
                'paymentMethod.code AS paymentMethodCode',
            ])
            ->from(Order::class, 'o')
            ->leftJoin('o.payments', 'payment')
            ->leftJoin('payment.method', 'paymentMethod')
            ->where('o.id IN (:orderIds)')
            ->setParameter('orderIds', $orderIds) // using IN might cause problems with large number of items
            ->getQuery()
            ->getResult();

        $paymentMethodsByOrderId = array_reduce($paymentMethodsQueryResult, function ($carry, $row) {
            $carry[$row['orderId']][] = $row['paymentMethodCode']; // append to an array
            return $carry;
        }, []);


        $zeroWasteOrdersQueryResult = $this->entityManager->createQueryBuilder()
            ->select([
                'o.id AS orderId',
                'COUNT(reusablePackaging.id) AS reusablePackagingCount',
            ])
            ->from(Order::class, 'o')
            ->leftJoin('o.items', 'orderItem')
            ->leftJoin('orderItem.variant', 'productVariant')
            ->leftJoin('productVariant.product', 'product')
            ->leftJoin('product.reusablePackagings', 'reusablePackaging')
            ->where('o.id IN (:orderIds)')
            ->andWhere('o.reusablePackagingEnabled = TRUE')
            ->andWhere('product.reusablePackagingEnabled = TRUE')
            ->setParameter('orderIds', $orderIds) // using IN might cause problems with large number of items
            ->groupBy('o.id')
            ->getQuery()
            ->getResult();

        $zeroWasteOrders = array_reduce($zeroWasteOrdersQueryResult, function ($carry, $row) {
            $carry[$row['orderId']] = $row['reusablePackagingCount'];
            return $carry;
        }, []);


        $tasks = array_map(function ($row) use ($tasksByDeliveryId, $tasksWithIncidents, $paymentMethodsByOrderId, $zeroWasteOrders) {
            $task = $row[0];
            $deliveryId = $row['deliveryId'] ?? null;
            $orderId = $row['orderId'] ?? null;

            $tasksInTheSameDelivery = $deliveryId ? $tasksByDeliveryId[$deliveryId] : [];

            return new MyTaskDto(
                $task->getId(),
                $task->getCreatedAt(),
                $task->getUpdatedAt(),
                $task->getType(),
                $task->getStatus(),
                $task->getAddress(),
                $task->getDoneAfter(),
                $task->getDoneBefore(),
                $task->getPrevious()?->getId(),
                $task->getNext()?->getId(),
                $task->getTags(),
                $task->isDoorstep(),
                $task->getComments(),
                $this->taskMapper->getPackages($task, $tasksInTheSameDelivery),
                $this->taskMapper->getWeight($task, $tasksInTheSameDelivery),
                ($tasksWithIncidents[$task->getId()] ?? 0) > 0,
                $row['organizationName'],
                new MyTaskMetadataDto(
                    $task->getMetadata()['delivery_position'] ?? null, // FIXME extract from the query
                    $row['storeId'] ? $this->iriConverter->getIriFromResource(Store::class, context: ['uri_variables' => ['id' => $row['storeId']]]) : null,
                    $row['orderId'] ?? null,
                    $row['orderNumber'] ?? null,
                    $this->getPaymentMethod($paymentMethodsByOrderId, $orderId),
                    $row['orderTotal'] ?? null,
                    $this->getLoopeatReturns($orderId, $task, $row),
                    $this->getIsZeroWaste($orderId, $zeroWasteOrders),
                    $task->getMetadata()['documents'] ?? null // FIXME extract from the query
                )
            );
        }, $tasksQueryResult);


        $taskDtosById = array_reduce($tasks, function ($carry, $task) {
            $carry[$task->id] = $task;
            return $carry;
        }, []);


        // Tasks missing from $taskDtosById were not returned by the query above,
        // which happens for cancelled tasks. They are skipped either way.
        if ($withTours) {
            $orderedTasks = $this->buildItemsWithTours($taskList, $taskDtosById);
        } else {
            //restore order of tasks
            $orderedTasks = [];
            foreach ($orderedTaskIds as $taskId) {
                if (isset($taskDtosById[$taskId])) {
                    $orderedTasks[] = $taskDtosById[$taskId];
                }
            }
        }
        return new MyTaskListDto(
            $taskList->getId(),
            $taskList->getCreatedAt(),
            $taskList->getUpdatedAt(),
            $taskList->getDate(),
            $user->getUserIdentifier(),
            $orderedTasks,
            $taskList->getDistance(),
            $taskList->getDuration(),
            $taskList->getPolyline(),
        );
    }

    /**
     * Walks the TaskList items in order, keeping tours as groups.
     *
     * Both TaskList::$items and Tour::$items are mapped with an ORDER BY position,
     * so the order here matches the flattened one produced by TaskList::getTasks().
     *
     * @param array<int, MyTaskDto> $taskDtosById
     * @return array<int, MyTaskDto|MyTourDto>
     */
    private function buildItemsWithTours(TaskList $taskList, array $taskDtosById): array
    {
        $items = [];

        foreach ($taskList->getItems() as $item) {
            $tour = $item->getTour();

            if (null === $tour) {
                $task = $item->getTask();

                if (null !== $task && isset($taskDtosById[$task->getId()])) {
                    $items[] = $taskDtosById[$task->getId()];
                }

                continue;
            }

            $tourTasks = [];
            foreach ($tour->getTasks() as $task) {
                if (isset($taskDtosById[$task->getId()])) {
                    $tourTasks[] = $taskDtosById[$task->getId()];
                }
            }

            // A tour whose tasks were all cancelled would show up as an empty
            // group in the app, so skip it entirely.
            if (count($tourTasks) === 0) {
                continue;
            }

            $items[] = new MyTourDto(
                $tour->getId(),
                $tour->getName() ?? '',
                $tourTasks
            );
        }

        return $items;
    }

    /**
     * Find the most recent tasklist this task has been assigned in.
     *
     * The task has been done in the context of this TaskList.
     */
    public function findLastTaskListByTask(Task $task) {
        return $this->findTaskListContainingTask($task);
    }

    /**
     * Find the (most recent) task list that actually contains this task,
     * whether directly or through a tour, optionally restricted to a courier.
     *
     * This is the source of truth for "which task list a task belongs to":
     * it relies on the persisted TaskList\Item structure rather than guessing
     * a date from the task (see issue #874).
     */
    public function findTaskListContainingTask(Task $task, ?UserInterface $courier = null): ?TaskList
    {
        $qb = $this->entityManager->createQueryBuilder()
            ->select('tl')
            ->from(TaskList::class, 'tl')
            ->leftJoin('tl.items', 'item')
            ->leftJoin('item.tour', 'tour')
            ->leftJoin('tour.items', 'tourItem')
            // NB: keep the task match grouped, otherwise the courier filter
            // below would bind to the tour branch only (AND binds tighter than OR).
            ->where('item.task = :task OR tourItem.task = :task')
            ->setParameter('task', $task)
            ->orderBy('tl.date', 'desc')
            ->setMaxResults(1);

        if (null !== $courier) {
            $qb->andWhere('tl.courier = :courier')
                ->setParameter('courier', $courier);
        }

        return $qb->getQuery()->getOneOrNullResult();
    }

    private function getPaymentMethod($paymentMethodsByOrderId, ?int $orderId): ?string
    {
        if (null === $orderId) {
            return null;
        }

        $paymentMethods = $paymentMethodsByOrderId[$orderId] ?? null;

        if (null === $paymentMethods || count($paymentMethods) === 0) {
            return null;
        }

        //FIXME what payment method to show if there are multiple?
        return $paymentMethods[0];
    }

    private function getLoopeatReturns(?int $orderId, $task, $row): bool
    {
        if (null === $orderId) {
            return false;
        }

        if (!$task->isDropoff()) {
            return false;
        }

        return $row['loopeatReturns'] && count($row['loopeatReturns']) > 0;
    }

    private function getIsZeroWaste(?int $orderId, $zeroWasteOrders): ?bool
    {
        if (null === $orderId) {
            return null;
        }

        return ($zeroWasteOrders[$orderId] ?? 0) > 0;
    }
}
