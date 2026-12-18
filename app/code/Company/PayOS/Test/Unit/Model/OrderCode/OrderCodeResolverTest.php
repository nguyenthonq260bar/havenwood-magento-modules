<?php
declare(strict_types=1);

namespace Company\PayOS\Test\Unit\Model\OrderCode;

use Company\PayOS\Model\OrderCode\InvalidOrderCodeException;
use Company\PayOS\Model\OrderCode\OrderCodeResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;


#[AllowMockObjectsWithoutExpectations]
class OrderCodeResolverTest extends TestCase
{
    private OrderCodeResolver $resolver;

    protected function setUp(): void
    {
        $this->resolver = new OrderCodeResolver();
    }

    #[DataProvider('resolveProvider')]
    public function testResolve(int $orderId, int $attempt, int $expected): void
    {
        $this->assertSame($expected, $this->resolver->resolve($orderId, $attempt));
    }

    public static function resolveProvider(): array
    {
        return [
            'order 1 attempt 1' => [1, 1, 101],
            'order 19 attempt 1' => [19, 1, 1901],
            'order 19 attempt 4' => [19, 4, 1904],
            'max order id' => [OrderCodeResolver::MAX_ORDER_ID, OrderCodeResolver::MAX_ATTEMPT, 2147483599],
        ];
    }

    public function testMaxResolvedOrderCodeStaysWithinInt32(): void
    {
        $code = $this->resolver->resolve(OrderCodeResolver::MAX_ORDER_ID, OrderCodeResolver::MAX_ATTEMPT);

        $this->assertLessThanOrEqual(2147483647, $code);
        $this->assertSame(['order_id' => OrderCodeResolver::MAX_ORDER_ID, 'attempt' => OrderCodeResolver::MAX_ATTEMPT], $this->resolver->decode($code));
    }

    public function testDecodeIsInverseOfResolve(): void
    {
        $code = $this->resolver->resolve(1901, 3);

        $this->assertSame(['order_id' => 1901, 'attempt' => 3], $this->resolver->decode($code));
    }

    #[DataProvider('invalidResolveProvider')]
    public function testResolveRejectsInvalidInput(int $orderId, int $attempt): void
    {
        $this->expectException(InvalidOrderCodeException::class);
        $this->resolver->resolve($orderId, $attempt);
    }

    public static function invalidResolveProvider(): array
    {
        return [
            'zero order id' => [0, 1],
            'negative order id' => [-5, 1],
            'order id too large' => [OrderCodeResolver::MAX_ORDER_ID + 1, 1],
            'attempt zero' => [10, 0],
            'attempt too large' => [10, 100],
        ];
    }

    #[DataProvider('invalidDecodeProvider')]
    public function testDecodeRejectsInvalidOrderCode(int $orderCode): void
    {
        $this->expectException(InvalidOrderCodeException::class);
        $this->resolver->decode($orderCode);
    }

    public static function invalidDecodeProvider(): array
    {
        return [
            'too small' => [1],
            'attempt zero' => [1900],
            'attempt too large' => [2000],
        ];
    }

    public function testNextAttempt(): void
    {
        $this->assertSame(1, $this->resolver->nextAttempt(0));
        $this->assertSame(6, $this->resolver->nextAttempt(5));
        $this->assertSame(99, $this->resolver->nextAttempt(98));
    }

    public function testNextAttemptThrowsWhenExhausted(): void
    {
        $this->expectException(InvalidOrderCodeException::class);
        $this->resolver->nextAttempt(OrderCodeResolver::MAX_ATTEMPT);
    }
}
