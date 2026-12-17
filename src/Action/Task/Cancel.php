<?php

namespace AppBundle\Action\Task;

use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class Cancel extends Base
{
    public function __invoke($data)
    {
        try {
            $this->taskManager->cancel($data, recalculatePrice: true);
        } catch (\Throwable $e) {
            // A subcontractor refusing may happen while the order is cancelled, wrapped by the message bus
            for ($cause = $e; null !== $cause; $cause = $cause->getPrevious()) {
                if ($cause instanceof ConflictHttpException) {
                    throw $cause;
                }
            }

            throw $e;
        }

        return $data;
    }
}
