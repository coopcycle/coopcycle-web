<?php

namespace Tests\AppBundle\Service\Shift;

use AppBundle\Entity\Shift;
use AppBundle\Entity\ShiftActivity;
use AppBundle\Entity\ShiftAssignment;
use AppBundle\Entity\ShiftTimeAdjustment;
use AppBundle\Entity\User;
use AppBundle\Service\Shift\ShiftReportExporter;
use PHPUnit\Framework\TestCase;

class ShiftReportExporterTest extends TestCase
{
    private static function setId(object $entity, int $id): void
    {
        $property = new \ReflectionProperty($entity, 'id');
        $property->setValue($entity, $id);
    }

    private function user(int $id, string $username): User
    {
        $user = new User();
        $user->setUsername($username);
        self::setId($user, $id);

        return $user;
    }

    private function shift(int $id, string $start, string $end, int $slots = 1, int $breakMinutes = 0, string $activity = 'delivery'): Shift
    {
        $shift = new Shift();
        $shift->setActivity($activity);
        $shift->setStartsAt(new \DateTime($start));
        $shift->setEndsAt(new \DateTime($end));
        $shift->setSlots($slots);
        $shift->setBreakMinutes($breakMinutes);
        self::setId($shift, $id);

        return $shift;
    }

    private function assign(Shift $shift, User $user, int $id): ShiftAssignment
    {
        $assignment = new ShiftAssignment();
        $assignment->setUser($user);
        self::setId($assignment, $id);
        $shift->addAssignment($assignment);

        return $assignment;
    }

    /**
     * @return array<string, ShiftActivity>
     */
    private function activities(): array
    {
        $delivery = new ShiftActivity();
        $delivery->setSlug('delivery');
        $delivery->setLabel('Delivery');
        $delivery->setColor('#1890ff');
        $delivery->setAddToDispatch(true);

        return ['delivery' => $delivery];
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    private static function slots(array $rows): array
    {
        return array_values(array_filter($rows, fn ($row) => $row['row_kind'] === ShiftReportExporter::ROW_KIND_SLOT));
    }

    public function testEmptyMonthStillHasAMarker(): void
    {
        $rows = ShiftReportExporter::buildRows(new \DateTime('2026-12-01'), [], $this->activities());

        $this->assertCount(1, $rows);
        $this->assertSame(ShiftReportExporter::ROW_KIND_MARKER, $rows[0]['row_kind']);
        $this->assertSame('2026-12', $rows[0]['month']);
        $this->assertNull($rows[0]['user_id']);
        $this->assertSame(0, $rows[0]['planned_minutes']);
    }

    public function testOpenSlotsAreExportedWithoutUser(): void
    {
        $shift = $this->shift(1, '2026-12-07 11:00', '2026-12-07 15:00', slots: 3, breakMinutes: 30);
        $this->assign($shift, $this->user(10, 'bob'), 100);

        $slots = self::slots(ShiftReportExporter::buildRows(new \DateTime('2026-12-01'), [$shift], $this->activities()));

        $this->assertCount(3, $slots);

        $this->assertSame(10, $slots[0]['user_id']);
        $this->assertSame('bob', $slots[0]['user']);
        $this->assertSame(100, $slots[0]['assignment_id']);
        $this->assertSame(210, $slots[0]['planned_minutes']);
        $this->assertSame(210, $slots[0]['worked_minutes']);
        $this->assertSame('Delivery', $slots[0]['activity_label']);
        $this->assertSame('#1890ff', $slots[0]['activity_color']);
        $this->assertTrue($slots[0]['activity_add_to_dispatch']);

        foreach ([$slots[1], $slots[2]] as $open) {
            $this->assertNull($open['user_id']);
            $this->assertNull($open['user']);
            $this->assertNull($open['assignment_id']);
            // An open slot still carries its planned length, for "open hours"
            $this->assertSame(210, $open['planned_minutes']);
            $this->assertSame(0, $open['worked_minutes']);
        }
    }

    public function testOverstaffedShiftHasNoOpenSlot(): void
    {
        $shift = $this->shift(1, '2026-12-07 11:00', '2026-12-07 15:00', slots: 1);
        $this->assign($shift, $this->user(10, 'bob'), 100);
        $this->assign($shift, $this->user(11, 'sarah'), 101);

        $slots = self::slots(ShiftReportExporter::buildRows(new \DateTime('2026-12-01'), [$shift], $this->activities()));

        $this->assertCount(2, $slots);
        $this->assertSame([10, 11], array_column($slots, 'user_id'));
    }

    public function testAdjustmentOverridesWorkedTime(): void
    {
        $shift = $this->shift(1, '2026-12-07 11:00', '2026-12-07 15:00');
        $assignment = $this->assign($shift, $this->user(10, 'bob'), 100);

        $adjustment = new ShiftTimeAdjustment();
        $adjustment->setStartsAt(new \DateTime('2026-12-07 10:30'));
        $adjustment->setEndsAt(new \DateTime('2026-12-07 16:00'));
        $adjustment->setBreakMinutes(15);
        $adjustment->setSource(ShiftTimeAdjustment::SOURCE_DUTY);
        $assignment->setAdjustment($adjustment);

        [$slot] = self::slots(ShiftReportExporter::buildRows(new \DateTime('2026-12-01'), [$shift], $this->activities()));

        $this->assertSame(240, $slot['planned_minutes']);
        $this->assertSame(315, $slot['worked_minutes']);
        $this->assertTrue($slot['has_adjustment']);
        $this->assertSame('duty', $slot['adjustment_source']);
        $this->assertFalse($slot['validated']);
    }

    public function testUnknownActivityFallsBackToSlug(): void
    {
        $shift = $this->shift(1, '2026-12-07 11:00', '2026-12-07 15:00', activity: 'deleted-activity');

        [$slot] = self::slots(ShiftReportExporter::buildRows(new \DateTime('2026-12-01'), [$shift], $this->activities()));

        $this->assertSame('deleted-activity', $slot['activity_label']);
        $this->assertNull($slot['activity_color']);
        $this->assertFalse($slot['activity_add_to_dispatch']);
    }

    public function testBillableUsersAreDistinctAssignedUsers(): void
    {
        $bob = $this->user(10, 'bob');

        $morning = $this->shift(1, '2026-12-07 08:00', '2026-12-07 12:00', slots: 2);
        $this->assign($morning, $bob, 100);

        $evening = $this->shift(2, '2026-12-07 18:00', '2026-12-07 22:00');
        $this->assign($evening, $bob, 101);

        $rows = ShiftReportExporter::buildRows(new \DateTime('2026-12-01'), [$morning, $evening], $this->activities());

        $userIds = array_filter(array_column(self::slots($rows), 'user_id'));

        $this->assertSame([10], array_values(array_unique($userIds)));
    }
}
