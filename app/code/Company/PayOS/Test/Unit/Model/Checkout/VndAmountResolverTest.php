<?php
declare(strict_types=1);

namespace Company\PayOS\Test\Unit\Model\Checkout;

use Company\PayOS\Model\Api\Exception\InvalidPayloadException;
use Company\PayOS\Model\Checkout\VndAmountResolver;
use Company\PayOS\Model\Config;
use Magento\Sales\Api\Data\OrderInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class VndAmountResolverTest extends TestCase
{
    private function order(string $currency, float $total): OrderInterface
    {
        $order = $this->createMock(OrderInterface::class);
        $order->method('getOrderCurrencyCode')->willReturn($currency);
        $order->method('getGrandTotal')->willReturn($total);
        $order->method('getIncrementId')->willReturn('000000100');

        return $order;
    }

    private function resolver(float $rate): VndAmountResolver
    {
        $config = $this->createMock(Config::class);
        $config->method('getVndRate')->willReturn($rate);

        return new VndAmountResolver($config);
    }

    public function testVndOrderUsesGrandTotalAsIs(): void
    {
        $amount = $this->resolver(25000.0)->resolve($this->order('VND', 4630000.0));

        $this->assertSame(4630000, $amount->getAmount());
        $this->assertSame(1.0, $amount->getRate());
    }

    public function testUsdOrderIsConvertedWithConfiguredRate(): void
    {
        $amount = $this->resolver(25000.0)->resolve($this->order('USD', 201.9));

        $this->assertSame(5047500, $amount->getAmount());
        $this->assertSame(25000.0, $amount->getRate());
    }

    public function testMissingRateForNonVndOrderThrows(): void
    {
        $this->expectException(InvalidPayloadException::class);
        $this->resolver(0.0)->resolve($this->order('USD', 201.9));
    }

    public function testFractionalVndAmountThrows(): void
    {
        $this->expectException(InvalidPayloadException::class);
        $this->resolver(1.0)->resolve($this->order('VND', 100.5));
    }

    public function testNonPositiveTotalThrows(): void
    {
        $this->expectException(InvalidPayloadException::class);
        $this->resolver(25000.0)->resolve($this->order('USD', 0.0));
    }
}
