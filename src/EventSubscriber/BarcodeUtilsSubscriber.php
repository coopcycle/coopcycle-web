<?php

namespace AppBundle\EventSubscriber;

use AppBundle\Utils\Barcode\BarcodeUtils;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Sets up BarcodeUtils for web requests and for commands, workers included:
 * they print and read labels too, and send them to subcontractors.
 */
class BarcodeUtilsSubscriber implements EventSubscriberInterface
{
    private static bool $initialized = false;
    private string $appName;
    private string $salt;

    /**
     * @param ?string $instance BARCODE_INSTANCE_ID, null or empty when not set
     */
    public function __construct(
        string $appName,
        string $salt,
        private ?string $instance = null,
        private bool $subcontractingEnabled = false,
    ) {
        $this->appName = $appName;
        $this->salt = hash('xxh3', $salt);
    }

    public function onKernelRequest(): void
    {
        $this->init();
    }

    public function onConsoleCommand(): void
    {
        $this->init();
    }

    private function init(): void
    {
        if (!self::$initialized) {
            BarcodeUtils::init($this->appName, $this->salt, $this->getInstance());
            self::$initialized = true;
        }
    }

    /**
     * @throws \LogicException when subcontracting is enabled without a number of our own
     */
    private function getInstance(): int
    {
        if ('' === trim((string) $this->instance)) {
            if ($this->subcontractingEnabled) {
                throw new \LogicException('BARCODE_INSTANCE_ID must be set when SUBCONTRACTING_ENABLED is on: a hexadecimal number from 2 to FFF, different from the instances we subcontract with.');
            }

            return BarcodeUtils::LEGACY_INSTANCE;
        }

        // Hexadecimal, as printed in the labels: 3 digits at most
        $hex = trim($this->instance);
        if (1 !== preg_match('/^[0-9A-Fa-f]{1,3}$/', $hex) || 0 === ($instance = (int) hexdec($hex))) {
            throw new \LogicException(sprintf('BARCODE_INSTANCE_ID must be a hexadecimal number from 1 to FFF, "%s" given.', $this->instance));
        }

        // Every instance printed 1 before: our partners would read our labels as theirs
        if ($this->subcontractingEnabled && BarcodeUtils::LEGACY_INSTANCE === $instance) {
            throw new \LogicException('BARCODE_INSTANCE_ID can\'t be 1 when SUBCONTRACTING_ENABLED is on: every instance printed 1 before. Choose a hexadecimal number from 2 to FFF.');
        }

        return $instance;
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['onKernelRequest', 255],
            ConsoleEvents::COMMAND => ['onConsoleCommand', 255],
        ];
    }
}
