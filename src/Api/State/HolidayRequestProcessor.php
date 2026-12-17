<?php

namespace AppBundle\Api\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use AppBundle\Entity\HolidayRequest;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

class HolidayRequestProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly ProcessorInterface $persistProcessor,
        private readonly Security $security)
    {}

    /**
     * @param HolidayRequest $data
     */
    public function process($data, Operation $operation, array $uriVariables = [], array $context = [])
    {
        if ($data->isSickLeave()) {
            // A sick leave is not requested by the employee, it is recorded
            // by a dispatcher on their behalf, and needs no approval
            if (!$this->security->isGranted('ROLE_DISPATCHER')) {
                throw new AccessDeniedHttpException('Only dispatchers can record a sick leave');
            }

            if (null === $data->getUser()) {
                throw new BadRequestHttpException('A sick leave needs a user');
            }

            $data->setStatus(HolidayRequest::STATUS_APPROVED);
            $data->setActionedBy($this->security->getUser());
            $data->setActionedAt(new \DateTime());
        } else {
            // The user & status of a holiday can not be set by the client
            $data->setUser($this->security->getUser());
            $data->setStatus(HolidayRequest::STATUS_PENDING);
        }

        return $this->persistProcessor->process($data, $operation, $uriVariables, $context);
    }
}
