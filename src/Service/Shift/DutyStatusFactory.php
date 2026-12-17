<?php

namespace AppBundle\Service\Shift;

use AppBundle\Api\Resource\DutyStatus;
use AppBundle\Entity\DutySession;
use AppBundle\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Builds the DutyStatus resource for a user (shared by provider and processor).
 */
class DutyStatusFactory
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly TimeTrackingConfig $config,
        private readonly TimeTracker $timeTracker)
    {}

    public function create(User $user): DutyStatus
    {
        $session = $this->entityManager->getRepository(DutySession::class)->findOpenForUser($user);

        if (null === $session) {
            return new DutyStatus($this->config->isEnabled(), false);
        }

        $currentShift = null;
        if (null !== ($assignment = $this->timeTracker->currentAssignment($user, $session))) {
            $shift = $assignment->getShift();
            $currentShift = [
                'shift' => sprintf('/api/shifts/%d', $shift->getId()),
                'activity' => $shift->getActivity(),
                'startsAt' => $shift->getStartsAt()->format(\DateTimeInterface::ATOM),
                'endsAt' => $shift->getEndsAt()->format(\DateTimeInterface::ATOM),
            ];
        }

        return new DutyStatus(
            $this->config->isEnabled(),
            true,
            $session->getStartedAt()->format(\DateTimeInterface::ATOM),
            $currentShift
        );
    }
}
