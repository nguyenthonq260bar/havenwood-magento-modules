<?php
declare(strict_types=1);

namespace Company\QuoteRequest\Test\Unit\Model\Payment;

use Company\PayOS\Model\Checkout\PaymentLinkManager;
use Company\PayOS\Model\Checkout\Token as PayosToken;
use Company\PayOS\Model\Config as PayosConfig;
use Company\QuoteRequest\Model\Config;
use Company\QuoteRequest\Model\Email\Sender;
use Company\QuoteRequest\Model\Payment\PayosLinkService;
use Company\QuoteRequest\Model\QuoteRequest;
use Magento\Framework\UrlInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Payment;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[AllowMockObjectsWithoutExpectations]
class PayosLinkServiceTest extends TestCase
{
    private function service(
        bool $active,
        bool $configured,
        ?PaymentLinkManager $manager = null
    ): PayosLinkService {
        $payosConfig = $this->createMock(PayosConfig::class);
        $payosConfig->method('isActive')->willReturn($active);
        $payosConfig->method('isConfigured')->willReturn($configured);

        return new PayosLinkService(
            $manager ?? $this->createMock(PaymentLinkManager::class),
            $this->createMock(PayosToken::class),
            $payosConfig,
            $this->createMock(Config::class),
            $this->createMock(Sender::class),
            $this->createMock(UrlInterface::class),
            $this->createMock(LoggerInterface::class)
        );
    }

    private function payosOrder(): Order
    {
        $payment = $this->createMock(Payment::class);
        $payment->method('getMethod')->willReturn('payos');

        $order = $this->createMock(Order::class);
        $order->method('getStoreId')->willReturn(1);
        $order->method('getEntityId')->willReturn(55);
        $order->method('getPayment')->willReturn($payment);

        return $order;
    }

    public function testAvailableWhenActiveAndConfigured(): void
    {
        $this->assertTrue($this->service(true, true)->isAvailable(1));
    }

    public function testUnavailableWhenCredentialsMissing(): void
    {
        $this->assertFalse($this->service(true, false)->isAvailable(1));
        $this->assertFalse($this->service(false, true)->isAvailable(1));
    }

    public function testCreateAndSendReturnsErrorWithoutCallingPayosWhenUnavailable(): void
    {
        $manager = $this->createMock(PaymentLinkManager::class);
        $manager->expects($this->never())->method('getOrCreate');

        $request = $this->createMock(QuoteRequest::class);
        $result = $this->service(true, false, $manager)->createAndSend($request, null, $this->payosOrder());

        $this->assertSame('error', $result['state']);
        $this->assertStringContainsString('not available', $result['message']);
    }
}
