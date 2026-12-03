<?php

namespace Tests\AppBundle\MessageHandler\Order;

use AppBundle\Domain\Order\Event\OrderFulfilled;
use AppBundle\Entity\Sylius\Customer;
use AppBundle\Message\OrderReceiptEmail;
use AppBundle\MessageHandler\Order\SendEmail;
use AppBundle\Service\EmailManager;
use AppBundle\Service\NotificationPreferences;
use AppBundle\Service\SettingsManager;
use AppBundle\Sylius\Order\OrderInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

class SendEmailTest extends TestCase
{
    private MessageBusInterface $messageBus;
    private SendEmail $handler;

    protected function setUp(): void
    {
        $this->messageBus = $this->createMock(MessageBusInterface::class);

        $this->handler = new SendEmail(
            $this->createMock(EmailManager::class),
            $this->createMock(SettingsManager::class),
            $this->messageBus,
            $this->createMock(NotificationPreferences::class)
        );
    }

    private function order(bool $hasVendor, bool $hasCustomer = true): OrderInterface
    {
        $order = $this->createMock(OrderInterface::class);
        $order->method('hasVendor')->willReturn($hasVendor);
        $order->method('getNumber')->willReturn('ABC123');

        if ($hasCustomer) {
            $customer = $this->createMock(Customer::class);
            $customer->method('getEmail')->willReturn('john@example.com');
            $order->method('getCustomer')->willReturn($customer);
        }

        return $order;
    }

    private function expectReceiptEmailFor(string $number): void
    {
        $this->messageBus->expects($this->once())
            ->method('dispatch')
            ->with($this->callback(fn($message): bool =>
                $message instanceof OrderReceiptEmail && $number === $message->getNumber()))
            ->willReturnCallback(fn($message) => new Envelope($message));
    }

    public function testSendsReceiptForFulfilledOrderWithVendor()
    {
        $this->expectReceiptEmailFor('ABC123');

        $this->handler->__invoke(new OrderFulfilled($this->order(true)));
    }

    /**
     * A delivery ordered through a delivery form has no vendor,
     * but the customer paid for it and is owed a receipt.
     */
    public function testSendsReceiptForFulfilledOrderWithoutVendor()
    {
        $this->expectReceiptEmailFor('ABC123');

        $this->handler->__invoke(new OrderFulfilled($this->order(false)));
    }

    public function testDoesNotSendReceiptWhenOrderHasNoCustomer()
    {
        $this->messageBus->expects($this->never())->method('dispatch');

        $this->handler->__invoke(new OrderFulfilled($this->order(false, false)));
    }
}
