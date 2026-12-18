<?php

declare(strict_types=1);

namespace AppBundle\Service\Subcontracting;

use AppBundle\Entity\Address;
use AppBundle\Entity\Subcontracting\Subcontract;
use AppBundle\Entity\Subcontracting\SubcontractRequest;
use AppBundle\Entity\Task;
use AppBundle\Entity\Task\Package as TaskPackage;
use AppBundle\Utils\Barcode\Barcode;
use AppBundle\Utils\Barcode\BarcodeUtils;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;
use Sylius\Component\Currency\Context\CurrencyContextInterface;

/**
 * The request we send to a subcontractor, built from our tasks.
 *
 * Built from the tasks rather than from a store form, so a delivery qualifies
 * whatever created it (dispatch, store form or API, imports, recurrences).
 *
 * @see docs/subcontracting.md
 */
class RequestPayloadBuilder
{
    public function __construct(
        private PhoneNumberUtil $phoneNumberUtil,
        private CurrencyContextInterface $currencyContext,
        private string $instanceHost,
    ) {
    }

    public function build(Subcontract $subcontract): array
    {
        return [
            'remoteId' => $subcontract->getId(),
            'chain' => $subcontract->getChain(),
            'price' => $subcontract->getPrice(),
            'currency' => $this->currencyContext->getCurrencyCode(),
            'expiresAt' => $subcontract->getExpiresAt()->format(\DateTimeInterface::ATOM),
            'orderNumber' => $subcontract->getDelivery()?->getOrder()?->getNumber(),
            'externalReference' => $subcontract->getDelivery()?->getExternalReference(),
            'tasks' => array_map(fn(Task $task) => $this->buildTask($task), $subcontract->getTasks()),
        ];
    }

    /**
     * How the subcontractor refers to our task in the events it sends back.
     */
    public function getRef(Task $task): string
    {
        return sprintf('%s/tasks/%d', $this->instanceHost, $task->getId());
    }

    private function buildTask(Task $task): array
    {
        return array_filter([
            'ref' => $this->getRef($task),
            'type' => $task->getType(),
            'address' => $this->buildAddress($task->getAddress()),
            'after' => $task->getAfter()?->format(\DateTimeInterface::ATOM),
            'before' => $task->getBefore()->format(\DateTimeInterface::ATOM),
            'comments' => $task->getComments(),
            'packages' => array_values(array_map(fn(TaskPackage $package) => [
                'name' => $package->getPackage()->getName(),
                'quantity' => $package->getQuantity(),
            ], $task->getPackages()->toArray())),
            'weight' => $task->getWeight(),
            'barcodes' => $this->getBarcodes($task),
        ], fn($value) => !empty($value));
    }

    /**
     * What the subcontractor's couriers may scan on the parcels: our labels
     * (the task's and each package unit's), the carrier's, and the labels of
     * the coop that sent it to us, when it came through a chain.
     *
     * @return string[]
     */
    public function getBarcodes(Task $task): array
    {
        $metadata = $task->getMetadata();

        $barcodes = array_merge(
            [BarcodeUtils::getRawBarcodeFromTask($task)],
            array_merge([], ...array_map(
                fn(TaskPackage $package) => array_map(fn(Barcode $barcode) => $barcode->getRawBarcode(), BarcodeUtils::getBarcodesFromTaskPackage($package)),
                $task->getPackages()->toArray()
            )),
            is_string($metadata['barcode'] ?? null) ? [$metadata['barcode']] : [],
            is_array($metadata[SubcontractRequest::TASK_BARCODES_METADATA] ?? null) ? $metadata[SubcontractRequest::TASK_BARCODES_METADATA] : [],
        );

        return array_values(array_unique(array_filter($barcodes, fn($barcode) => is_string($barcode) && '' !== $barcode)));
    }

    private function buildAddress(Address $address): array
    {
        $telephone = $address->getTelephone();

        return array_filter([
            'streetAddress' => $address->getStreetAddress(),
            'postalCode' => $address->getPostalCode(),
            'addressLocality' => $address->getAddressLocality(),
            'geo' => [
                'latitude' => $address->getGeo()->getLatitude(),
                'longitude' => $address->getGeo()->getLongitude(),
            ],
            'name' => $address->getName(),
            'company' => $address->getCompany(),
            'contactName' => $address->getContactName(),
            'telephone' => is_null($telephone) ? null : $this->phoneNumberUtil->format($telephone, PhoneNumberFormat::E164),
            'description' => $address->getDescription(),
        ], fn($value) => !empty($value));
    }
}
