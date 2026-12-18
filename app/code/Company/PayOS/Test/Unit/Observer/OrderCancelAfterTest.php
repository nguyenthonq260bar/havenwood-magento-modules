<?php
declare(strict_types=1);

namespace Company\PayOS\Test\Unit\Observer;

use Company\PayOS\Model\Cancellation\CancelPaymentLink;
use Company\PayOS\Observer\OrderCancelAfter;
use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\Sales\Model\Order;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[AllowMockObjectsWithoutExpectations]
class OrderCancelAfterTest extends TestCase
{
    private function observer(?Order $order): Observer
    {
        $event = new Event(['order' => $order]);

        $observer = $this->createMock(Observer::class);
        $observer->method('getEvent')->willReturn($event);

        return $observer;
    }

    public function testCancelsPaymentLinkForOrder(): void
    {
        $order = $this->createMock(Order::class);
        $service = $this->createMock(CancelPaymentLink::class);
        $service->expects($this->once())->method('execute')->with($order);

        (new OrderCancelAfter($service, $this->createMock(LoggerInterface::class)))->execute($this->observer($order));
    }

    public function testIgnoresEventWithoutOrder(): void
    {
        $service = $this->createMock(CancelPaymentLink::class);
        $service->expects($this->never())->method('execute');

        (new OrderCancelAfter($service, $this->createMock(LoggerInterface::class)))->execute($this->observer(null));
    }
}
