<?php

namespace AppBundle\Api\Resource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Post;
use AppBundle\Api\Dto\ShiftTimeValidationInput;
use AppBundle\Api\State\ShiftTimeTrackingProvider;
use AppBundle\Api\State\ShiftTimeValidationProcessor;
use Symfony\Component\Serializer\Annotation\Groups;

/**
 * Planned shift assignments vs the couriers' duty sessions (clock-in/out) for
 * a week (?week=, any date in the target week), and the validate action that
 * turns clock times into the assignment's worked time (ShiftTimeAdjustment).
 */
#[ApiResource(
    shortName: 'ShiftTimeTracking',
    operations: [
        new Get(
            uriTemplate: '/shifts/time_tracking',
            provider: ShiftTimeTrackingProvider::class,
            security: 'is_granted(\'ROLE_DISPATCHER\')'
        ),
        // The current courier's own entries (clock-in/out per shift)
        new Get(
            uriTemplate: '/me/time_tracking',
            provider: ShiftTimeTrackingProvider::class,
            security: 'is_granted(\'ROLE_COURIER\')',
            extraProperties: ['me' => true],
            normalizationContext: ['groups' => ['shift_time_tracking', 'shift_time_tracking_me']]
        ),
        new Post(
            uriTemplate: '/shifts/time_tracking/validate',
            input: ShiftTimeValidationInput::class,
            processor: ShiftTimeValidationProcessor::class,
            security: 'is_granted(\'ROLE_DISPATCHER\')',
            status: 200,
            denormalizationContext: ['groups' => ['shift_time_validation']]
        ),
    ],
    normalizationContext: ['groups' => ['shift_time_tracking']]
)]
final class ShiftTimeTracking
{
    #[Groups(['shift_time_tracking'])]
    public ?string $week;

    #[Groups(['shift_time_tracking'])]
    public bool $enabled;

    /**
     * @var array<int, array<string, mixed>> see TimeTracker::normalize()
     */
    #[Groups(['shift_time_tracking'])]
    public array $entries;

    /**
     * The courier's own duty sessions of the week (/me/time_tracking only),
     * most recent first: [{startedAt, endedAt, workedMinutes, shift, activity}].
     * shift/activity are the published shift the session counts against.
     *
     * @var array<int, array<string, mixed>>
     */
    #[Groups(['shift_time_tracking_me'])]
    public array $sessions;

    public function __construct(?string $week, bool $enabled, array $entries, array $sessions = [])
    {
        $this->week = $week;
        $this->enabled = $enabled;
        $this->entries = $entries;
        $this->sessions = $sessions;
    }
}
