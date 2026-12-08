<?php

namespace AppBundle\Api\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use AppBundle\Api\Resource\ShiftTimeTracking;
use AppBundle\Entity\SchedulePublication;
use AppBundle\Entity\Shift;
use Doctrine\ORM\EntityManagerInterface;
use AppBundle\Service\Shift\TimeTracker;
use AppBundle\Service\Shift\TimeTrackingConfig;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;

final class ShiftTimeTrackingProvider implements ProviderInterface
{
    public function __construct(
        private readonly TimeTracker $timeTracker,
        private readonly TimeTrackingConfig $config,
        private readonly Security $security,
        private readonly EntityManagerInterface $entityManager)
    {}

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ShiftTimeTracking
    {
        $week = $context['filters']['week'] ?? 'now';

        try {
            $monday = (new \DateTime($week))->modify('monday this week')->setTime(0, 0);
        } catch (\Exception $e) {
            throw new BadRequestException('Invalid week parameter');
        }

        $nextMonday = (clone $monday)->modify('+1 week');

        $me = (bool) ($operation->getExtraProperties()['me'] ?? false);
        $user = $me ? $this->security->getUser() : null;

        $entries = $this->timeTracker->entriesBetween($monday, $nextMonday, $user);
        $sessions = [];

        if ($me) {
            // Couriers only see their published shifts (like /me/shifts)
            $published = $this->entityManager->getRepository(SchedulePublication::class)->filterPublished(
                $this->entityManager->getRepository(Shift::class)->findForUserBetween($user, $monday, $nextMonday)
            );
            $iris = array_map(fn (Shift $shift) => sprintf('/api/shifts/%d', $shift->getId()), $published);
            $entries = array_values(array_filter($entries, fn (array $entry) => in_array($entry['shift'], $iris, true)));

            $sessions = array_map(function (array $session) use ($iris) {
                $shift = $session['shift'];
                $iri = null !== $shift ? sprintf('/api/shifts/%d', $shift->getId()) : null;
                // Don't leak a shift from a week that isn't published yet
                $visible = null !== $iri && in_array($iri, $iris, true);

                return [
                    'startedAt' => $session['startedAt'],
                    'endedAt' => $session['endedAt'],
                    'workedMinutes' => $session['workedMinutes'],
                    'shift' => $visible ? $iri : null,
                    'activity' => $visible ? $shift->getActivity() : null,
                ];
            }, $this->timeTracker->sessionsFor($user, $monday, $nextMonday));
        }

        return new ShiftTimeTracking(
            $monday->format('Y-m-d'),
            $this->config->isEnabled(),
            $entries,
            $sessions
        );
    }
}
