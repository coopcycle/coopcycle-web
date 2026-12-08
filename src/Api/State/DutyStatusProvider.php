<?php

namespace AppBundle\Api\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use AppBundle\Api\Resource\DutyStatus;
use AppBundle\Service\Shift\DutyStatusFactory;
use Symfony\Bundle\SecurityBundle\Security;

final class DutyStatusProvider implements ProviderInterface
{
    public function __construct(
        private readonly Security $security,
        private readonly DutyStatusFactory $factory)
    {}

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): DutyStatus
    {
        return $this->factory->create($this->security->getUser());
    }
}
