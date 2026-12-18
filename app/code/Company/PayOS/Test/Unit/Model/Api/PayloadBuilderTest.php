<?php
declare(strict_types=1);

namespace Company\PayOS\Test\Unit\Model\Api;

use Company\PayOS\Model\Api\DescriptionPolicy;
use Company\PayOS\Model\Api\Exception\InvalidPayloadException;
use Company\PayOS\Model\Api\PayloadBuilder;
use Company\PayOS\Model\Api\Signature;
use Company\PayOS\Model\Config;
use Magento\Sales\Api\Data\OrderInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class PayloadBuilderTest extends TestCase
{
    private const CANCEL_URL = 'https://shop.test/payos/cancel';
    private const RETURN_URL = 'https://shop.test/payos/return';
    private const AMOUNT = 4630000;

    private function createBuilder(): PayloadBuilder
    {
        $config = $this->createMock(Config::class);
        $config->method('getChecksumKey')->willReturn('checksum-key');

        return new PayloadBuilder(new DescriptionPolicy(), new Signature($config));
    }

    private function createOrder(string $incrementId = '000000019'): OrderInterface
    {
        $order = $this->createMock(OrderInterface::class);
        $order->method('getIncrementId')->willReturn($incrementId);

        return $order;
    }

    public function testBuildReturnsExpectedPayloadWithGivenVndAmount(): void
    {
        $payload = $this->createBuilder()->build(
            $this->createOrder(),
            1901,
            self::AMOUNT,
            self::CANCEL_URL,
            self::RETURN_URL
        );

        $this->assertSame([
            'orderCode' => 1901,
            'amount' => self::AMOUNT,
            'description' => 'DH0000019',
            'cancelUrl' => self::CANCEL_URL,
            'returnUrl' => self::RETURN_URL,
        ], $payload);
    }

    public function testBuildSignedAddsSignatureAndIgnoresItems(): void
    {
        $builder = $this->createBuilder();
        $order = $this->createOrder();

        $withoutItems = $builder->buildSigned($order, 1901, self::AMOUNT, self::CANCEL_URL, self::RETURN_URL);
        $withItems = $builder->buildSigned(
            $order,
            1901,
            self::AMOUNT,
            self::CANCEL_URL,
            self::RETURN_URL,
            [['name' => 'Oslo Sofa', 'quantity' => 1, 'price' => self::AMOUNT]]
        );

        $this->assertArrayHasKey('signature', $withoutItems);
        $this->assertArrayHasKey('items', $withItems);
        $this->assertSame($withoutItems['signature'], $withItems['signature']);
    }

    #[DataProvider('invalidAmountProvider')]
    public function testInvalidAmountThrows(int $amount): void
    {
        $this->expectException(InvalidPayloadException::class);
        $this->createBuilder()->build($this->createOrder(), 1901, $amount, self::CANCEL_URL, self::RETURN_URL);
    }

    public static function invalidAmountProvider(): array
    {
        return [
            'zero amount' => [0],
            'negative amount' => [-1000],
        ];
    }

    #[DataProvider('invalidUrlProvider')]
    public function testInvalidUrlsThrow(string $cancelUrl, string $returnUrl): void
    {
        $this->expectException(InvalidPayloadException::class);
        $this->createBuilder()->build($this->createOrder(), 1901, self::AMOUNT, $cancelUrl, $returnUrl);
    }

    public static function invalidUrlProvider(): array
    {
        return [
            'empty cancel url' => ['', self::RETURN_URL],
            'relative return url' => [self::CANCEL_URL, '/payos/return'],
            'non http scheme' => [self::CANCEL_URL, 'ftp://shop.test/return'],
        ];
    }

    public function testNonPositiveOrderCodeThrows(): void
    {
        $this->expectException(InvalidPayloadException::class);
        $this->createBuilder()->build($this->createOrder(), 0, self::AMOUNT, self::CANCEL_URL, self::RETURN_URL);
    }

    public function testItemsRequireNameAndQuantity(): void
    {
        $this->expectException(InvalidPayloadException::class);
        $this->createBuilder()->build(
            $this->createOrder(),
            1901,
            self::AMOUNT,
            self::CANCEL_URL,
            self::RETURN_URL,
            [['quantity' => 1, 'price' => 1000]]
        );
    }
}
