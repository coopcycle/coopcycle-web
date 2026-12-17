<?php

namespace AppBundle\Service\Shift;

use AppBundle\Service\SettingsManager;

/**
 * Reads/writes the "time tracking" switch, stored as the `timeTracking` key
 * of the `shift_planning_config` settings blob. When on, couriers can go on
 * duty from the app and a shift counts from the moment they do.
 */
class TimeTrackingConfig
{
    public const SETTING = 'shift_planning_config';
    public const KEY = 'timeTracking';

    public function __construct(
        private readonly SettingsManager $settingsManager,
        private readonly bool $shiftPlanningEnabled)
    {}

    /**
     * Whether time tracking is switched on in the settings (regardless of the
     * shift planning feature flag).
     */
    public function isConfigured(): bool
    {
        return (bool) ($this->config()[self::KEY] ?? false);
    }

    /**
     * Whether couriers can actually go on duty: needs shift planning enabled
     * on the instance AND the setting switched on.
     */
    public function isEnabled(): bool
    {
        return $this->shiftPlanningEnabled && $this->isConfigured();
    }

    private function config(): array
    {
        $json = $this->settingsManager->get(self::SETTING);
        if (empty($json)) {
            return [];
        }

        $decoded = json_decode($json, true);

        return is_array($decoded) ? $decoded : [];
    }
}
