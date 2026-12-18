<?php

namespace AppBundle\Utils\Barcode;

use AppBundle\Entity\Task;
use AppBundle\Entity\Task\Package;

class BarcodeUtils {

    // The instance is 3 hexadecimal digits, upper case: 002 to FFF
    const WITHOUT_PACKAGE = '6767%03X%d%d8076';
    const WITH_PACKAGE =    '6767%03X%d%dP%dU%d8076';

    /**
     * Printed by every instance before each had its own number: still ours
     * wherever it is scanned, so labels printed before keep working
     */
    public const LEGACY_INSTANCE = 1;

    private static string $appName = "";
    private static string $salt = "";
    private static int $instance = self::LEGACY_INSTANCE;

    public static function init(string $appName, string $salt, int $instance = self::LEGACY_INSTANCE): void {
        self::$appName = $appName;
        self::$salt = $salt;
        self::$instance = $instance;
    }

    /**
     * The number of this instance in its labels, printed in hexadecimal.
     * Instances that subcontract to each other each have their own, so they
     * can tell their labels apart.
     */
    public static function getInstance(): int
    {
        return self::$instance;
    }

    /**
     * Printed by this instance: its id is one of our tasks.
     * A label of another instance names one of its own tasks, not ours.
     */
    public static function isOurs(Barcode $barcode): bool
    {
        return $barcode->isInternal()
            && in_array($barcode->getInstance(), [self::$instance, self::LEGACY_INSTANCE], true);
    }

    public static function parse(string $barcode): Barcode {
        $matches = [];
        if (!preg_match(
            '/6767(?<instance>[0-9A-Fa-f]{3})(?<entity>[1-2])(?<id>[0-9]+)(P(?<package>[0-9]+))?(U(?<unit>[0-9]+))?8076/',
            $barcode,
            $matches,
            PREG_OFFSET_CAPTURE
        )) { return new Barcode($barcode); }

        return new Barcode(
            $barcode,
            $matches['entity'][0],
            $matches['id'][0],
            $matches['package'][0] ?? null,
            $matches['unit'][0] ?? null,
            hexdec($matches['instance'][0])
        );
    }

    /**
     * @return Barcode[]|Barcode|null
     */
    public static function getBarcodeFromEntity(object $entity): array|Barcode|null {
        switch (get_class($entity)) {
            case Task::class:
                return self::getBarcodeFromTask($entity);
            case Package::class:
                return self::getBarcodesFromPackage($entity);
            default:
                return null;
        }
    }

    public static function getRawBarcodeFromTask(Task $task): string
    {
        return sprintf(
            self::WITHOUT_PACKAGE,
            self::$instance,
            Barcode::TYPE_TASK, $task->getId()
        );
    }

    public static function getBarcodeFromTask(Task $task): Barcode {
        $code = self::getRawBarcodeFromTask($task);
        return self::parse($code);
    }

    /**
     * Returns a list of barcodes for a package.
     * May return multiple barcodes for the same package when quantity is > 1.
     * @return Barcode[]
     */
    public static function getBarcodesFromPackage(Package $package, int $start = 0): array
    {
        $quantity = $package->getQuantity();
        $taskId = $package->getTask()->getId();
        $packageId = $package->getId();

        return self::getBarcodesFromTaskAndPackageIds($taskId, $packageId, $quantity, $start);
    }


    /**
     * Returns the list of barcodes for a package, numbering the units the same way
     * Task::getBarcodes() does : the unit index is continuous across all the packages
     * of the task, not restarted for every package.
     * @return Barcode[]
     */
    public static function getBarcodesFromTaskPackage(Package $package): array
    {
        $start = 0;
        foreach ($package->getTask()->getPackages() as $taskPackage) {
            if ($taskPackage === $package) {
                break;
            }
            $start += $taskPackage->getQuantity();
        }

        return self::getBarcodesFromPackage($package, $start);
    }

    /**
     * @param string|Barcode $barcode
     */
    public static function getToken($barcode): string
    {
        if ($barcode instanceof Barcode) {
            $barcode = $barcode->getRawBarcode();
        }

        return hash('xxh3', sprintf("%s%s%s", self::$appName, self::$salt, $barcode));
    }

    /**
     * Returns a list of barcodes for a package.
     * May return multiple barcodes for the same package when quantity is > 1.
     * @return Barcode[]
     */
    public static function getBarcodesFromTaskAndPackageIds(int $taskId, int $packageId, int $quantity = 1, int $start = 0): array
    {
        return array_map(
            fn(int $index) => self::parse(sprintf(
                self::WITH_PACKAGE,
                self::$instance,
                Barcode::TYPE_TASK,
                $taskId,
                $packageId,
                $index + $start + 1
            )),
            range(0, $quantity - 1)
        );
    }
}
