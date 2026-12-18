<?php
declare(strict_types=1);

namespace Company\PayOS\Test\Unit\Model\Checkout;

use Company\PayOS\Model\Checkout\Token;
use Magento\Sales\Model\Order;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class TokenTest extends TestCase
{
    private function order(string $protectCode = 'abc123', int $entityId = 5, int $storeId = 1): Order
    {
        $order = $this->createMock(Order::class);
        $order->method('getProtectCode')->willReturn($protectCode);
        $order->method('getEntityId')->willReturn($entityId);
        $order->method('getIncrementId')->willReturn('000000005');
        $order->method('getStoreId')->willReturn($storeId);

        return $order;
    }

    public function testGeneratedTokenIsValid(): void
    {
        $token = new Token();
        $order = $this->order();

        $value = $token->generate($order);

        $this->assertSame(64, strlen($value));
        $this->assertTrue($token->isValid($order, $value));
    }

    public function testTokenDependsOnOrder(): void
    {
        $token = new Token();

        $this->assertNotSame(
            $token->generate($this->order()),
            $token->generate($this->order('abc123', 6))
        );
    }

    public function testTamperedTokenIsRejected(): void
    {
        $token = new Token();

        $this->assertFalse($token->isValid($this->order(), str_repeat('a', 64)));
        $this->assertFalse($token->isValid($this->order(), ''));
    }

    public function testEmptyProtectCodeProducesNoToken(): void
    {
        $token = new Token();

        $this->assertSame('', $token->generate($this->order('')));
        $this->assertFalse($token->isValid($this->order(''), 'anything'));
    }
}
