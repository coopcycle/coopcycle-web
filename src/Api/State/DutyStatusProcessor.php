<?php

namespace AppBundle\Api\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use AppBundle\Api\Dto\DutyStatusInput;
use AppBundle\Api\Resource\DutyStatus;
use AppBundle\Entity\DutySession;
use AppBundle\Entity\User;
use AppBundle\Service\Shift\DutyStatusFactory;
use AppBundle\Service\Shift\TimeTrackingConfig;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Carbon\Carbon;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Goes on/off duty. Idempotent: asking for the current state changes nothing.
 * Times come from the server clock, the client sends no timestamp.
 */
final class DutyStatusProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly Security $security,
        private readonly TimeTrackingConfig $config,
        private readonly DutyStatusFactory $factory)
    {}

    /**
     * @param DutyStatusInput $data
     */
    public function process($data, Operation $operation, array $uriVariables = [], array $context = []): DutyStatus
    {
        /** @var User $user */
        $user = $this->security->getUser();

        $repository = $this->entityManager->getRepository(DutySession::class);
        $open = $repository->findOpenForUser($user);
        $now = Carbon::now()->toDateTime();

        if ($data->onDuty && null === $open) {
            if (!$this->config->isEnabled()) {
                throw new BadRequestHttpException('Time tracking is not enabled');
            }

            $session = new DutySession();
            $session->setUser($user);
            $session->setStartedAt($now);
            $this->entityManager->persist($session);
            $this->entityManager->flush();
        }

        // Going off duty is always allowed, so a session left open when the
        // setting was switched off can still be closed
        if (!$data->onDuty && null !== $open) {
            $open->setEndedAt($now);
            $this->entityManager->flush();
        }

        return $this->factory->create($user);
    }
}
