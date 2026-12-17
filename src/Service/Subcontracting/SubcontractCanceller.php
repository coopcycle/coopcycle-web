<?php

declare(strict_types=1);

namespace AppBundle\Service\Subcontracting;

use AppBundle\Entity\Subcontracting\Subcontract;
use AppBundle\Entity\Task;
use AppBundle\Service\Subcontracting\Exception\RequestAlreadyAcceptedException;
use AppBundle\Service\Subcontracting\Exception\SubcontractCancelRefusedException;
use AppBundle\Service\Subcontracting\Exception\SubcontractPickedUpException;
use Carbon\Carbon;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Some of the tasks we handed to a subcontractor are being cancelled: the
 * subcontractor stops first, so its couriers don't go for nothing.
 *
 * A request the subcontractor hasn't answered yet is withdrawn. An accepted
 * one is cancelled, until the subcontractor picks the delivery up.
 *
 * @see docs/subcontracting.md
 */
class SubcontractCanceller
{
    public function __construct(
        private SubcontractorClient $client,
        private TranslatorInterface $translator,
        private LoggerInterface $subcontractingLogger,
    ) {
    }

    /**
     * @throws SubcontractCancelRefusedException with a message for our dispatchers
     */
    public function cancel(Subcontract $subcontract, Task ...$cancelled): void
    {
        if ($subcontract->getState()->isFinal()) {
            return;
        }

        $name = $subcontract->getSubcontractor()->getName();

        // Still being sent: we can't stop it before we know its id on the other side
        if (!$subcontract->isReceived()) {
            throw $this->refused('subcontracting.cancel.error.being_sent', $name);
        }

        if ($subcontract->isPending()) {
            try {
                $this->client->withdraw($subcontract);
                $subcontract->withdraw();
                $this->log('Subcontract withdrawn: its tasks are cancelled', $subcontract);

                return;
            } catch (RequestAlreadyAcceptedException $e) {
                // Accepted in the meantime: we haven't received the event yet, cancel it instead
                $subcontract->accept(Carbon::now());
            } catch (ExceptionInterface $e) {
                throw $this->refused('subcontracting.cancel.error.unreachable', $name, $e);
            }
        }

        $pickedUp = array_filter($subcontract->getTasks(), fn(Task $task) => $task->isPickup() && $task->isDone());
        if (!empty($pickedUp)) {
            throw $this->refused('subcontracting.cancel.error.picked_up', $name);
        }

        try {
            $this->client->cancel($subcontract);
        } catch (SubcontractPickedUpException $e) {
            throw $this->refused('subcontracting.cancel.error.picked_up', $name, $e);
        } catch (ExceptionInterface $e) {
            throw $this->refused('subcontracting.cancel.error.unreachable', $name, $e);
        }

        $subcontract->cancel(...$cancelled);
        $this->log('Subcontract cancelled before pickup', $subcontract);
    }

    private function refused(string $key, string $name, ?\Throwable $previous = null): SubcontractCancelRefusedException
    {
        return new SubcontractCancelRefusedException(
            $this->translator->trans($key, ['%subcontractor%' => $name]),
            0,
            $previous
        );
    }

    private function log(string $message, Subcontract $subcontract): void
    {
        $this->subcontractingLogger->info($message, [
            'subcontractor' => $subcontract->getSubcontractor()->getHost(),
            'subcontract_id' => $subcontract->getId(),
        ]);
    }
}
