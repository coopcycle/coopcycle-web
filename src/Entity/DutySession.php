<?php

namespace AppBundle\Entity;

use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Serializer\Annotation\Groups;

/**
 * A period during which a courier was "on duty" (clocked in), as toggled from
 * the app. Sessions belong to the user, not to a shift: they are matched to
 * planned shift assignments at read time (see Service\Shift\TimeTracker).
 *
 * endedAt = null means the courier is currently on duty.
 */
class DutySession
{
    protected $id;

    protected ?UserInterface $user = null;

    #[Groups(['duty_session'])]
    protected ?\DateTime $startedAt = null;

    #[Groups(['duty_session'])]
    protected ?\DateTime $endedAt = null;

    protected $createdAt;

    protected $updatedAt;

    #[Groups(['duty_session'])]
    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): ?UserInterface
    {
        return $this->user;
    }

    public function setUser(UserInterface $user): self
    {
        $this->user = $user;

        return $this;
    }

    public function getStartedAt(): ?\DateTime
    {
        return $this->startedAt;
    }

    public function setStartedAt(\DateTime $startedAt): self
    {
        $this->startedAt = $startedAt;

        return $this;
    }

    public function getEndedAt(): ?\DateTime
    {
        return $this->endedAt;
    }

    public function setEndedAt(?\DateTime $endedAt): self
    {
        $this->endedAt = $endedAt;

        return $this;
    }

    public function isOpen(): bool
    {
        return null === $this->endedAt;
    }

    public function getCreatedAt()
    {
        return $this->createdAt;
    }

    public function getUpdatedAt()
    {
        return $this->updatedAt;
    }
}
