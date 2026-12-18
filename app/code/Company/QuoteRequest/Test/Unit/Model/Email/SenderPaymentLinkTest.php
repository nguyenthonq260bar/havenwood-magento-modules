<?php
declare(strict_types=1);

namespace Company\QuoteRequest\Test\Unit\Model\Email;

use Company\QuoteRequest\Model\Config;
use Company\QuoteRequest\Model\Email\Sender;
use Company\QuoteRequest\Model\QuoteRequest;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Escaper;
use Magento\Framework\Mail\Template\TransportBuilder;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[AllowMockObjectsWithoutExpectations]
class SenderPaymentLinkTest extends TestCase
{
    private function sender(TransportBuilder $transportBuilder): Sender
    {
        $config = $this->createMock(Config::class);
        $config->method('getEmailTemplate')->willReturn('quote_request_email_payment_link');
        $config->method('getEmailIdentity')->willReturn('sales');

        return new Sender(
            $transportBuilder,
            $this->createMock(Escaper::class),
            $config,
            $this->createMock(StoreManagerInterface::class),
            $this->createMock(ScopeConfigInterface::class),
            $this->createMock(LoggerInterface::class)
        );
    }

    private function request(): QuoteRequest
    {
        $request = $this->createMock(QuoteRequest::class);
        $request->method('getData')->willReturnMap([
            ['customer_email', null, 'customer@example.com'],
            ['store_id', null, 1],
            ['customer_name', null, 'Customer'],
            ['request_number', null, 'QR-1'],
        ]);

        return $request;
    }

    public function testInvalidPaymentUrlIsRejectedWithoutBuildingTransport(): void
    {
        $transportBuilder = $this->createMock(TransportBuilder::class);
        $transportBuilder->expects($this->never())->method('getTransport');

        $error = $this->sender($transportBuilder)->sendPaymentLink(
            $this->request(),
            null,
            $this->createMock(\Magento\Sales\Api\Data\OrderInterface::class),
            'javascript:alert(1)'
        );

        $this->assertStringContainsString('invalid', $error);
    }

    public function testEmptyPaymentUrlIsRejected(): void
    {
        $transportBuilder = $this->createMock(TransportBuilder::class);
        $transportBuilder->expects($this->never())->method('getTransport');

        $error = $this->sender($transportBuilder)->sendPaymentLink(
            $this->request(),
            null,
            $this->createMock(\Magento\Sales\Api\Data\OrderInterface::class),
            ''
        );

        $this->assertStringContainsString('invalid', $error);
    }
}
