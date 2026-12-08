<?php

namespace AppBundle\Service\Shift;

use AppBundle\Entity\Shift;
use AppBundle\Entity\ShiftActivity;
use Doctrine\ORM\EntityManagerInterface;
use AppBundle\Entity\User;

/**
 * Builds the "shift_slots" dataset: one row per slot of every shift starting in
 * a given month, for the reporting pipeline (Parquet on S3 -> ClickHouse ->
 * Cube.js) AND for invoicing.
 *
 * BILLING CONTRACT -- shift planning is charged per user per month, and our
 * invoicing reads this dataset directly:
 *
 *   billable users = distinct user_id over the latest snapshot_at of each
 *                    (instance, month), where row_kind = 'slot'
 *
 * The columns instance, month, snapshot_at, row_kind and user_id, and their
 * meaning, must therefore stay stable whatever the reporting UI needs later.
 *
 * Every month is exported as a complete snapshot rather than as the rows
 * modified since the last run: shifts are deleted and reassigned all the time,
 * and a modified-since export never tells ClickHouse a row has gone.
 *
 * Row kinds:
 *  - a filled slot, one per ShiftAssignment;
 *  - an open slot, one per unfilled place (slots - assignments, when positive),
 *    with no user, so that the fill rate needs no other dataset;
 *  - a single "marker" row per month, with no shift, so that a month whose
 *    shifts have all been deleted still produces a newer snapshot (an empty
 *    one) instead of leaving the previous one current.
 */
final class ShiftReportExporter
{
    public const ROW_KIND_SLOT = 'slot';
    public const ROW_KIND_MARKER = 'marker';

    public function __construct(
        private readonly EntityManagerInterface $entityManager)
    {
    }

    /**
     * @param \DateTimeInterface $monthStart any date in the month to export
     *
     * @return array<int, array<string, mixed>>
     */
    public function rows(\DateTimeInterface $monthStart): array
    {
        $start = new \DateTime($monthStart->format('Y-m-01 00:00:00'));
        $end = (clone $start)->modify('+1 month');

        // A shift belongs to the month it starts in, like in PayrollExporter,
        // so that monthly totals never count a shift crossing midnight twice.
        $shifts = $this->entityManager->getRepository(Shift::class)
            ->createQueryBuilder('s')
            ->leftJoin('s.assignments', 'a')
            ->leftJoin('a.user', 'u')
            ->leftJoin('a.adjustment', 'adj')
            ->addSelect('a', 'u', 'adj')
            ->andWhere('s.startsAt >= :start')
            ->andWhere('s.startsAt < :end')
            ->setParameter('start', $start)
            ->setParameter('end', $end)
            ->orderBy('s.startsAt', 'ASC')
            ->addOrderBy('s.id', 'ASC')
            ->getQuery()
            ->getResult();

        $activities = [];
        foreach ($this->entityManager->getRepository(ShiftActivity::class)->findAll() as $activity) {
            $activities[$activity->getSlug()] = $activity;
        }

        return self::buildRows($start, $shifts, $activities);
    }

    /**
     * @param Shift[] $shifts
     * @param array<string, ShiftActivity> $activities by slug
     *
     * @return array<int, array<string, mixed>>
     */
    public static function buildRows(\DateTimeInterface $monthStart, array $shifts, array $activities): array
    {
        $month = $monthStart->format('Y-m');

        $rows = [self::markerRow($month)];

        foreach ($shifts as $shift) {

            $slug = $shift->getActivity();
            $activity = $activities[$slug] ?? null;

            $plannedMinutes = ShiftHours::netMinutes(
                $shift->getStartsAt(),
                $shift->getEndsAt(),
                $shift->getBreakMinutes()
            );

            $base = [
                'month' => $month,
                'row_kind' => self::ROW_KIND_SLOT,
                'shift_id' => $shift->getId(),
                'activity' => $slug,
                // A shift may point at an activity that has since been deleted
                // (the slug is not a foreign key): fall back to the slug.
                'activity_label' => $activity?->getLabel() ?? $slug,
                'activity_color' => $activity?->getColor(),
                'activity_add_to_dispatch' => $activity?->isAddToDispatch() ?? false,
                'starts_at' => \DateTimeImmutable::createFromInterface($shift->getStartsAt()),
                'ends_at' => \DateTimeImmutable::createFromInterface($shift->getEndsAt()),
                'break_minutes' => $shift->getBreakMinutes(),
                'planned_minutes' => $plannedMinutes,
            ];

            $filled = 0;

            foreach ($shift->getAssignments() as $assignment) {

                $filled++;

                /** @var User $user */
                $user = $assignment->getUser();
                $adjustment = $assignment->getAdjustment();

                $rows[] = [
                    ...$base,
                    'assignment_id' => $assignment->getId(),
                    'user_id' => $user->getId(),
                    'user' => $user->getUserIdentifier(),
                    'worked_minutes' => null !== $adjustment
                        ? ShiftHours::netMinutes($adjustment->getStartsAt(), $adjustment->getEndsAt(), $adjustment->getBreakMinutes())
                        : $plannedMinutes,
                    'has_adjustment' => null !== $adjustment,
                    'adjustment_source' => $adjustment?->getSource(),
                    'validated' => $adjustment?->isValidated() ?? false,
                ];
            }

            for ($i = $filled; $i < $shift->getSlots(); $i++) {
                $rows[] = [
                    ...$base,
                    'assignment_id' => null,
                    'user_id' => null,
                    'user' => null,
                    'worked_minutes' => 0,
                    'has_adjustment' => false,
                    'adjustment_source' => null,
                    'validated' => false,
                ];
            }
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    private static function markerRow(string $month): array
    {
        return [
            'month' => $month,
            'row_kind' => self::ROW_KIND_MARKER,
            'shift_id' => null,
            'activity' => null,
            'activity_label' => null,
            'activity_color' => null,
            'activity_add_to_dispatch' => false,
            'starts_at' => null,
            'ends_at' => null,
            'break_minutes' => 0,
            'planned_minutes' => 0,
            'assignment_id' => null,
            'user_id' => null,
            'user' => null,
            'worked_minutes' => 0,
            'has_adjustment' => false,
            'adjustment_source' => null,
            'validated' => false,
        ];
    }
}
