<?php

namespace Tests\AppBundle\Service\Shift;

use AppBundle\Entity\DutySession;
use AppBundle\Entity\Shift;
use AppBundle\Entity\ShiftAssignment;
use AppBundle\Entity\ShiftTimeAdjustment;
use AppBundle\Entity\User;
use AppBundle\Service\Shift\TimeTracker;
use PHPUnit\Framework\TestCase;

class TimeTrackerTest extends TestCase
{
    private function assignment(User $user, string $start, string $end, int $breakMinutes = 0): ShiftAssignment
    {
        $shift = new Shift();
        $shift->setActivity('drive');
        $shift->setStartsAt(new \DateTime($start));
        $shift->setEndsAt(new \DateTime($end));
        $shift->setBreakMinutes($breakMinutes);

        $assignment = new ShiftAssignment();
        $assignment->setUser($user);
        $assignment->setShift($shift);

        return $assignment;
    }

    private function session(User $user, string $start, ?string $end = null): DutySession
    {
        $session = new DutySession();
        $session->setUser($user);
        $session->setStartedAt(new \DateTime($start));
        if (null !== $end) {
            $session->setEndedAt(new \DateTime($end));
        }

        return $session;
    }

    public function testEarlyClockInIsCounted()
    {
        $bob = new User();
        $a = $this->assignment($bob, '2026-12-07 11:00', '2026-12-07 15:00');

        [$entry] = TimeTracker::match([$a], [
            $this->session($bob, '2026-12-07 10:50', '2026-12-07 15:10'),
        ], new \DateTime('2026-12-07 18:00'));

        $this->assertSame(TimeTracker::STATUS_PENDING, $entry['status']);
        $this->assertEquals(new \DateTime('2026-12-07 10:50'), $entry['clockIn']);
        $this->assertEquals(new \DateTime('2026-12-07 15:10'), $entry['clockOut']);
        $this->assertSame(-10, $entry['startDeltaMinutes']);
        $this->assertSame(10, $entry['endDeltaMinutes']);
        $this->assertSame(260, $entry['workedMinutes']);
        $this->assertSame(240, $entry['plannedMinutes']);
        $this->assertSame(0, $entry['gapMinutes']);
    }

    public function testSplitShiftSessionsGoToTheClosestShift()
    {
        $bob = new User();
        $lunch = $this->assignment($bob, '2026-12-07 11:00', '2026-12-07 14:00');
        $dinner = $this->assignment($bob, '2026-12-07 18:00', '2026-12-07 22:00');

        [$lunchEntry, $dinnerEntry] = TimeTracker::match([$lunch, $dinner], [
            $this->session($bob, '2026-12-07 10:55', '2026-12-07 14:05'),
            $this->session($bob, '2026-12-07 17:45', '2026-12-07 22:30'),
        ], new \DateTime('2026-12-08 08:00'));

        $this->assertEquals(new \DateTime('2026-12-07 10:55'), $lunchEntry['clockIn']);
        $this->assertEquals(new \DateTime('2026-12-07 14:05'), $lunchEntry['clockOut']);
        $this->assertEquals(new \DateTime('2026-12-07 17:45'), $dinnerEntry['clockIn']);
        $this->assertEquals(new \DateTime('2026-12-07 22:30'), $dinnerEntry['clockOut']);
    }

    public function testOffDutyGapCountsAsBreak()
    {
        $bob = new User();
        $a = $this->assignment($bob, '2026-12-07 10:00', '2026-12-07 18:00', 30);

        [$entry] = TimeTracker::match([$a], [
            $this->session($bob, '2026-12-07 10:00', '2026-12-07 13:00'),
            $this->session($bob, '2026-12-07 13:45', '2026-12-07 18:00'),
        ], new \DateTime('2026-12-07 20:00'));

        $this->assertSame(45, $entry['gapMinutes']);
        $this->assertSame(435, $entry['workedMinutes']);

        // Suggested break = max(gap, planned break)
        $suggested = TimeTracker::suggestedTimes($entry);
        $this->assertSame(45, $suggested['breakMinutes']);
        $this->assertEquals(new \DateTime('2026-12-07 10:00'), $suggested['startsAt']);
        $this->assertEquals(new \DateTime('2026-12-07 18:00'), $suggested['endsAt']);
    }

    public function testPlannedBreakAppliesWhenNoGap()
    {
        $bob = new User();
        $a = $this->assignment($bob, '2026-12-07 10:00', '2026-12-07 18:00', 30);

        [$entry] = TimeTracker::match([$a], [
            $this->session($bob, '2026-12-07 09:58:42', '2026-12-07 18:03:10'),
        ], new \DateTime('2026-12-07 20:00'));

        $suggested = TimeTracker::suggestedTimes($entry);
        $this->assertSame(30, $suggested['breakMinutes']);
        // Seconds are dropped
        $this->assertEquals(new \DateTime('2026-12-07 09:58:00'), $suggested['startsAt']);
        $this->assertEquals(new \DateTime('2026-12-07 18:03:00'), $suggested['endsAt']);
    }

    public function testOpenSession()
    {
        $bob = new User();
        $a = $this->assignment($bob, '2026-12-07 11:00', '2026-12-07 15:00');

        [$entry] = TimeTracker::match([$a], [
            $this->session($bob, '2026-12-07 11:05'),
        ], new \DateTime('2026-12-07 12:05'));

        $this->assertSame(TimeTracker::STATUS_OPEN, $entry['status']);
        $this->assertNull($entry['clockOut']);
        $this->assertSame(60, $entry['workedMinutes']);
        $this->assertSame(5, $entry['startDeltaMinutes']);
    }

    public function testNoSession()
    {
        $bob = new User();
        $past = $this->assignment($bob, '2026-12-07 11:00', '2026-12-07 15:00');
        $future = $this->assignment($bob, '2026-12-09 11:00', '2026-12-09 15:00');

        [$pastEntry, $futureEntry] = TimeTracker::match([$past, $future], [], new \DateTime('2026-12-08 12:00'));

        $this->assertSame(TimeTracker::STATUS_MISSING, $pastEntry['status']);
        $this->assertSame(TimeTracker::STATUS_UPCOMING, $futureEntry['status']);
        $this->assertNull($pastEntry['clockIn']);
        $this->assertSame(0, $pastEntry['workedMinutes']);
    }

    public function testSessionFarFromAnyShiftOrOfAnotherUserIsIgnored()
    {
        $bob = new User();
        $alice = new User();
        $a = $this->assignment($bob, '2026-12-07 11:00', '2026-12-07 15:00');

        [$entry] = TimeTracker::match([$a], [
            $this->session($bob, '2026-12-07 20:00', '2026-12-07 22:00'),
            $this->session($alice, '2026-12-07 11:00', '2026-12-07 15:00'),
        ], new \DateTime('2026-12-08 08:00'));

        $this->assertSame(TimeTracker::STATUS_MISSING, $entry['status']);
        $this->assertCount(0, $entry['sessions']);
    }

    public function testStatusPrecedence()
    {
        $bob = new User();
        $now = new \DateTime('2026-12-08 08:00');

        $reported = $this->assignment($bob, '2026-12-07 11:00', '2026-12-07 15:00');
        $reported->setAdjustment((new ShiftTimeAdjustment())
            ->setStartsAt(new \DateTime('2026-12-07 11:00'))
            ->setEndsAt(new \DateTime('2026-12-07 16:00')));

        [$entry] = TimeTracker::match([$reported], [], $now);
        $this->assertSame(TimeTracker::STATUS_REPORTED, $entry['status']);

        $reported->getAdjustment()->validate($bob, $now);
        [$entry] = TimeTracker::match([$reported], [
            $this->session($bob, '2026-12-07 11:00', '2026-12-07 15:00'),
        ], $now);
        $this->assertSame(TimeTracker::STATUS_VALIDATED, $entry['status']);
    }
}
