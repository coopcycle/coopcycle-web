<?php

declare(strict_types=1);

namespace AppBundle\Service\Subcontracting;

use AppBundle\Entity\Address;
use AppBundle\Entity\Base\GeoCoordinates;
use AppBundle\Entity\Package;
use AppBundle\Entity\Store;
use AppBundle\Entity\Subcontracting\SubcontractRequest;
use AppBundle\Entity\Task;
use Doctrine\ORM\EntityManagerInterface;
use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberUtil;
use Psr\Log\LoggerInterface;

/**
 * Turns the tasks a contractor sent into our own tasks, not persisted.
 *
 * The payload was validated when the request was received,
 * see AppBundle\Api\Dto\SubcontractRequestInput.
 */
class RequestTaskFactory
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private PhoneNumberUtil $phoneNumberUtil,
        private LoggerInterface $subcontractingLogger,
        private string $country,
    ) {
    }

    /**
     * @return Task[]
     */
    public function createTasks(SubcontractRequest $request): array
    {
        $store = $request->getContractor()->getStore();

        return array_map(
            fn(array $data) => $this->createTask($data, $store),
            $request->getPayloadTasks()
        );
    }

    private function createTask(array $data, Store $store): Task
    {
        $task = new Task();
        $task->setType($data['type']);
        $task->setAddress($this->createAddress($data['address']));
        $task->setBefore($this->parseDate($data['before']));
        $task->setMetadata(SubcontractRequest::TASK_REF_METADATA, $data['ref']);

        if (!empty($data['barcodes'])) {
            $task->setMetadata(SubcontractRequest::TASK_BARCODES_METADATA, array_values($data['barcodes']));
        }

        if (!empty($data['after'])) {
            $task->setAfter($this->parseDate($data['after']));
        }

        if (!empty($data['weight'])) {
            $task->setWeight($data['weight']);
        }

        $comments = array_filter([
            $data['comments'] ?? '',
            $this->addPackages($task, $data['packages'] ?? [], $store),
        ]);
        if (!empty($comments)) {
            $task->setComments(implode("\n\n", $comments));
        }

        return $task;
    }

    private function createAddress(array $data): Address
    {
        $address = new Address();
        $address->setStreetAddress($data['streetAddress']);
        $address->setGeo(new GeoCoordinates($data['geo']['latitude'], $data['geo']['longitude']));
        $address->setPostalCode($data['postalCode'] ?? null);
        $address->setAddressLocality($data['addressLocality'] ?? null);
        $address->setName($data['name'] ?? null);
        $address->setCompany($data['company'] ?? null);
        $address->setContactName($data['contactName'] ?? null);
        $address->setDescription($data['description'] ?? null);

        if (!empty($data['telephone'])) {
            try {
                $address->setTelephone($this->phoneNumberUtil->parse($data['telephone'], strtoupper($this->country)));
            } catch (NumberParseException $e) {
                $this->subcontractingLogger->warning(sprintf('Could not parse telephone: %s', $e->getMessage()));
            }
        }

        return $address;
    }

    /**
     * Packages are matched by name with the contractor store's packages.
     * The ones we don't have are listed in the comments, so the courier still knows.
     *
     * @return string the packages we don't have, for the comments
     */
    private function addPackages(Task $task, array $packages, Store $store): string
    {
        $packageRepository = $this->entityManager->getRepository(Package::class);

        $unknown = [];
        foreach ($packages as $data) {
            /** @var ?Package $package */
            $package = $packageRepository->findOneByNameAndStore($data['name'], $store);

            if (is_null($package)) {
                $unknown[] = sprintf('%d × %s', $data['quantity'], $data['name']);
                continue;
            }

            $task->setQuantityForPackage($package, $data['quantity']);
        }

        return implode("\n", $unknown);
    }

    private function parseDate(string $date): \DateTime
    {
        $dateTime = \DateTime::createFromFormat(\DateTimeInterface::ATOM, $date);

        return $dateTime->setTimezone(new \DateTimeZone(date_default_timezone_get()));
    }
}
