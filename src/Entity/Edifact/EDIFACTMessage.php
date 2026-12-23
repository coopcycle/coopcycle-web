<?php

namespace AppBundle\Entity\Edifact;

use AppBundle\Entity\Task;
use Doctrine\Common\Collections\ArrayCollection;
use Gedmo\Timestampable\Traits\Timestampable;

class EDIFACTMessage
{
    use Timestampable;

    const DIRECTION_INBOUND = 'INBOUND';
    const DIRECTION_OUTBOUND = 'OUTBOUND';

    const MESSAGE_TYPE_SCONTR = 'SCONTR';
    const MESSAGE_TYPE_PICKUP = 'PICKUP';
    const MESSAGE_TYPE_REPORT = 'REPORT';
    const MESSAGE_TYPE_DISPOR = 'DISPOR';

    private int $id;

    private string $transporter;

    private string $reference;

    private string $direction;

    private string $messageType;

    private ?string $subMessageType = null;

    private ?string $edifactFile = null;

    private ?array $metadata = null;

    private ?\DateTime $syncedAt = null;

    private $tasks;

    public function __construct() {
        $this->tasks = new ArrayCollection();
    }

    /**
     * An outbound REPORT about the shipment imported by $importMessage.
     *
     * @param ?\DateTimeInterface $happenedAt the date of the event in the report, null for now
     */
    public static function createReport(EDIFACTMessage $importMessage, string $subMessageType, ?\DateTimeInterface $happenedAt = null): EDIFACTMessage
    {
        $report = (new EDIFACTMessage())
            ->setMessageType(self::MESSAGE_TYPE_REPORT)
            ->setTransporter($importMessage->getTransporter())
            ->setDirection(self::DIRECTION_OUTBOUND)
            ->setReference($importMessage->getReference())
            ->setSubMessageType($subMessageType);

        if (!is_null($happenedAt)) {
            $report->setCreatedAt(\DateTime::createFromInterface($happenedAt));
        }

        return $report;
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function setId(int $id): EDIFACTMessage
    {
        $this->id = $id;
        return $this;
    }

    public function getTransporter(): string
    {
        return $this->transporter;
    }

    public function setTransporter(string $transporter): EDIFACTMessage
    {
        $this->transporter = $transporter;
        return $this;
    }

    public function getReference(): string
    {
        return $this->reference;
    }

    public function setReference(string $reference): EDIFACTMessage
    {
        $this->reference = $reference;
        return $this;
    }

    public function getDirection(): string
    {
        return $this->direction;
    }

    public function setDirection(string $direction): EDIFACTMessage
    {
        $this->direction = $direction;
        return $this;
    }

    public function getMessageType(): string
    {
        return $this->messageType;
    }

    public function setMessageType(string $messageType): EDIFACTMessage
    {
        $this->messageType = $messageType;
        return $this;
    }

    public function getSubMessageType(): ?string
    {
        return $this->subMessageType;
    }

    public function setSubMessageType(?string $subMessageType): EDIFACTMessage
    {
        $this->subMessageType = $subMessageType;
        return $this;
    }

    public function getEdiMessage(): ?string
    {
        return $this->edifactFile;
    }

    public function setEdifactFile(string $file): EDIFACTMessage
    {
        $this->edifactFile = $file;
        return $this;
    }

    public function getMetadata(): ?array
    {
        return $this->metadata;
    }

    public function setMetadata(?array $metadata): EDIFACTMessage
    {
        $this->metadata = $metadata;
        return $this;
    }

    /**
     * @param array<string> $pods
     */
    public function setPods(array $pods): EDIFACTMessage
    {
        if (!is_array($pods)) {
            $this->metadata = [];
        }
        $this->metadata['pods'] = $pods;
        return $this;
    }

    public function getPods(): array
    {
        return $this->metadata['pods'] ?? [];
    }

    public function setAppointment(\DateTime $appointment): EDIFACTMessage
    {
        $this->metadata['appointment'] = $appointment->format(\DateTime::ISO8601);
        return $this;
    }

    public function getAppointment(): ?\DateTime
    {
        return isset($this->metadata['appointment']) ? new \DateTime($this->metadata['appointment']) : null;
    }

    public function getSyncedAt(): ?\DateTime
    {
        return $this->syncedAt;
    }

    public function setSyncedAt(?\DateTime $syncedAt): EDIFACTMessage
    {
        $this->syncedAt = $syncedAt;
        return $this;
    }

    public function getTasks()
    {
        return $this->tasks;
    }

    public function addTask(Task $task): EDIFACTMessage
    {
        $this->tasks[] = $task;
        return $this;
    }

}
