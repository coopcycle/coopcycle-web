<?php

namespace AppBundle\Api\Resource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Post;
use AppBundle\Api\Dto\ShiftDispatchSyncInput;
use AppBundle\Api\State\ShiftDispatchSyncProcessor;
use AppBundle\Entity\TaskList;
use Symfony\Component\Serializer\Annotation\Groups;

/**
 * Adds every courier assigned to a shift on a given day to the dispatch
 * (an empty TaskList), called by the dispatch dashboard when it is opened.
 * Returns the TaskLists that were created, so they can be shown right away.
 */
#[ApiResource(
    shortName: 'ShiftDispatchSync',
    operations: [
        new Post(
            uriTemplate: '/shifts/dispatch_sync',
            input: ShiftDispatchSyncInput::class,
            processor: ShiftDispatchSyncProcessor::class,
            security: 'is_granted(\'ROLE_DISPATCHER\')',
            status: 200,
            normalizationContext: ['groups' => ['shift_dispatch_sync', 'task_list']],
            denormalizationContext: ['groups' => ['shift_dispatch_sync_create']]
        ),
    ]
)]
final class ShiftDispatchSync
{
    #[Groups(['shift_dispatch_sync'])]
    public int $added;

    /**
     * @var TaskList[]
     */
    #[Groups(['shift_dispatch_sync'])]
    public array $taskLists;

    /**
     * @param TaskList[] $taskLists
     */
    public function __construct(array $taskLists)
    {
        $this->taskLists = array_values($taskLists);
        $this->added = count($this->taskLists);
    }
}
