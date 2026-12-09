<?php

namespace AppBundle\Api\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use AppBundle\Api\Dto\ShiftDispatchSyncInput;
use AppBundle\Api\Resource\ShiftDispatchSync;
use AppBundle\Service\ShiftManager;

final class ShiftDispatchSyncProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly ShiftManager $shiftManager)
    {}

    /**
     * @param ShiftDispatchSyncInput $data
     */
    public function process($data, Operation $operation, array $uriVariables = [], array $context = []): ShiftDispatchSync
    {
        $taskLists = $this->shiftManager->addDayToDispatch(new \DateTimeImmutable($data->date));

        return new ShiftDispatchSync($taskLists);
    }
}
