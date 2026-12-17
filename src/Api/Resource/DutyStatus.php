<?php

namespace AppBundle\Api\Resource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Put;
use AppBundle\Api\Dto\DutyStatusInput;
use AppBundle\Api\State\DutyStatusProcessor;
use AppBundle\Api\State\DutyStatusProvider;
use Symfony\Component\Serializer\Annotation\Groups;

/**
 * The current courier's on/off duty state (time tracking). Going on duty
 * opens a DutySession at the server's current time, going off duty closes it.
 * Only available when time tracking is enabled in the shift settings.
 */
#[ApiResource(
    shortName: 'DutyStatus',
    operations: [
        new Get(
            uriTemplate: '/me/duty',
            provider: DutyStatusProvider::class,
            security: 'is_granted(\'ROLE_COURIER\')'
        ),
        new Put(
            uriTemplate: '/me/duty',
            input: DutyStatusInput::class,
            processor: DutyStatusProcessor::class,
            security: 'is_granted(\'ROLE_COURIER\')'
        ),
    ],
    normalizationContext: ['groups' => ['duty_status']],
    denormalizationContext: ['groups' => ['duty_status_update']]
)]
final class DutyStatus
{
    #[Groups(['duty_status'])]
    public bool $enabled;

    #[Groups(['duty_status'])]
    public bool $onDuty;

    /**
     * When the current duty session started (ATOM), null when off duty.
     */
    #[Groups(['duty_status'])]
    public ?string $since;

    /**
     * The planned shift the current session counts against:
     * {shift, activity, startsAt, endsAt}, null when none.
     *
     * @var array<string, mixed>|null
     */
    #[Groups(['duty_status'])]
    public ?array $currentShift;

    public function __construct(bool $enabled, bool $onDuty, ?string $since = null, ?array $currentShift = null)
    {
        $this->enabled = $enabled;
        $this->onDuty = $onDuty;
        $this->since = $since;
        $this->currentShift = $currentShift;
    }
}
