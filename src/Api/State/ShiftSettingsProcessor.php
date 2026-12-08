<?php

namespace AppBundle\Api\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use AppBundle\Api\Dto\ShiftSettingsInput;
use AppBundle\Api\Resource\ShiftSettings;
use AppBundle\Service\SettingsManager;
use AppBundle\Service\Shift\Compliance\ConstraintTemplates;
use AppBundle\Service\Shift\Compliance\LegalConfig;
use AppBundle\Service\Shift\ScheduleGenerator;
use AppBundle\Service\Shift\TimeTrackingConfig;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;

final class ShiftSettingsProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly SettingsManager $settingsManager,
        private readonly LegalConfig $legalConfig)
    {}

    /**
     * @param ShiftSettingsInput $data
     */
    public function process($data, Operation $operation, array $uriVariables = [], array $context = []): ShiftSettings
    {
        // Merge the tunables into the schedule-generation config blob, keeping any
        // existing keys not exposed by this endpoint (lookback, hours, min/max)
        $config = $this->currentConfig();

        if (null !== $data->throughput) {
            // Clamp to a sane range: at least a fraction of a delivery/hour
            $config['throughput'] = max(0.1, min(20.0, $data->throughput));
        }
        if (null !== $data->serviceLevel) {
            $config['serviceLevel'] = max(0.5, min(0.99, $data->serviceLevel));
        }

        if (null !== $data->timeTracking) {
            $config[TimeTrackingConfig::KEY] = $data->timeTracking;
        }

        $this->settingsManager->set('shift_planning_config', json_encode($config));
        $this->settingsManager->flush();

        if (null !== $data->legal) {
            $template = $data->legal['template'] ?? null;
            if (null !== $template && (!is_string($template) || !ConstraintTemplates::has($template))) {
                throw new BadRequestException(sprintf('Unknown legal constraints template "%s"', is_string($template) ? $template : gettype($template)));
            }

            $rules = $data->legal['rules'] ?? [];
            $this->legalConfig->save($template, is_array($rules) ? $rules : []);
        }

        return new ShiftSettings(
            (float) ($config['throughput'] ?? ScheduleGenerator::DEFAULTS['throughput']),
            (float) ($config['serviceLevel'] ?? ScheduleGenerator::DEFAULTS['serviceLevel']),
            [
                'template' => $this->legalConfig->getTemplate(),
                'rules' => $this->legalConfig->getOverrides(),
            ],
            ConstraintTemplates::TEMPLATES,
            (bool) ($config[TimeTrackingConfig::KEY] ?? false)
        );
    }

    private function currentConfig(): array
    {
        $json = $this->settingsManager->get('shift_planning_config');
        if (empty($json)) {
            return [];
        }

        $decoded = json_decode($json, true);

        return is_array($decoded) ? $decoded : [];
    }
}
