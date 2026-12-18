<?php
declare(strict_types=1);

namespace Company\PayOS\Test\Unit\Model\Api;

use Company\PayOS\Model\Api\Exception\InvalidSignatureDataException;
use Company\PayOS\Model\Api\Signature;
use Company\PayOS\Model\Config;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;


#[AllowMockObjectsWithoutExpectations]
class SignatureTest extends TestCase
{
    private const CHECKSUM_KEY = 'test-checksum-key';

    private function createSignature(string $key = self::CHECKSUM_KEY): Signature
    {
        $config = $this->createMock(Config::class);
        $config->method('getChecksumKey')->willReturn($key);

        return new Signature($config);
    }

    public function testHasChecksumKeyFalseWhenKeyIsEmpty(): void
    {
        $this->assertFalse($this->createSignature('')->hasChecksumKey());
        $this->assertFalse($this->createSignature('   ')->hasChecksumKey());
    }

    public function testVerifyWebhookRejectsWhenChecksumKeyIsMissing(): void
    {
        $payload = [
            'data' => ['orderCode' => 1, 'amount' => 1000, 'code' => '00'],
            'signature' => 'whatever',
        ];

        $this->assertFalse($this->createSignature('')->verifyWebhook($payload, 'whatever'));
    }

    public function testVerifyWebhookAcceptsValidSignatureForConfiguredKey(): void
    {
        $data = ['orderCode' => 1, 'amount' => 1000, 'code' => '00'];
        $signature = $this->createSignature();
        $valid = hash_hmac('sha256', $signature->buildWebhookDataString($data), self::CHECKSUM_KEY);

        $this->assertTrue($signature->verifyWebhook(['data' => $data, 'signature' => $valid], $valid));
        $this->assertFalse($signature->verifyWebhook(['data' => $data, 'signature' => str_repeat('0', 64)], str_repeat('0', 64)));
    }

    public function testCreateLinkSignatureThrowsWhenChecksumKeyIsMissing(): void
    {
        $this->expectException(InvalidSignatureDataException::class);
        $this->createSignature('')->createLinkSignature([
            'orderCode' => 1,
            'amount' => 1000,
            'description' => 'DH1',
            'cancelUrl' => 'https://shop.test/cancel',
            'returnUrl' => 'https://shop.test/return',
        ]);
    }

    public function testCreateLinkDataStringUsesOnlyFiveDocumentedFieldsInAlphabeticalOrder(): void
    {
        $payload = [
            'orderCode' => 1901,
            'amount' => 4630000,
            'description' => 'DH0000019',
            'cancelUrl' => 'http://localhost:8080/payos/payment/cancel',
            'returnUrl' => 'http://localhost:8080/payos/payment/return',
            // các field dưới đây KHÔNG được đưa vào chuỗi ký
            'items' => [['name' => 'Sofa', 'quantity' => 1, 'price' => 4630000]],
            'buyerName' => 'Test Buyer',
            'invoice' => ['taxPercentage' => 10],
            'expiredAt' => 1700000000,
        ];

        $expected = 'amount=4630000'
            . '&cancelUrl=http://localhost:8080/payos/payment/cancel'
            . '&description=DH0000019'
            . '&orderCode=1901'
            . '&returnUrl=http://localhost:8080/payos/payment/return';

        $this->assertSame($expected, $this->createSignature()->buildCreateLinkDataString($payload));
    }

    public function testCreateLinkSignatureIsHmacSha256OfDataString(): void
    {
        $payload = [
            'orderCode' => 1901,
            'amount' => 4630000,
            'description' => 'DH0000019',
            'cancelUrl' => 'https://shop.test/cancel',
            'returnUrl' => 'https://shop.test/return',
        ];

        $signature = $this->createSignature();

        $expected = hash_hmac('sha256', $signature->buildCreateLinkDataString($payload), self::CHECKSUM_KEY);
        $this->assertSame($expected, $signature->createLinkSignature($payload));
        $this->assertSame(64, strlen($signature->createLinkSignature($payload)));
    }

    public function testCreateLinkDataStringThrowsWhenRequiredFieldMissing(): void
    {
        $this->expectException(InvalidSignatureDataException::class);
        $this->createSignature()->buildCreateLinkDataString([
            'orderCode' => 1,
            'amount' => 1000,
            'description' => 'DH1',
            'cancelUrl' => 'https://shop.test/cancel',
            // returnUrl thiếu
        ]);
    }

    public function testCreateLinkDataStringThrowsWhenFieldIsNotScalar(): void
    {
        $this->expectException(InvalidSignatureDataException::class);
        $this->createSignature()->buildCreateLinkDataString([
            'orderCode' => 1,
            'amount' => ['not' => 'scalar'],
            'description' => 'DH1',
            'cancelUrl' => 'https://shop.test/cancel',
            'returnUrl' => 'https://shop.test/return',
        ]);
    }

    public function testWebhookDataStringHandlesNullAndStringNulls(): void
    {
        $data = [
            'orderCode' => 123,
            'amount' => 3000,
            'counterAccountName' => null,
            'counterAccountBankId' => 'null',
            'virtualAccountNumber' => 'undefined',
        ];

        $expected = 'amount=3000'
            . '&counterAccountBankId='
            . '&counterAccountName='
            . '&orderCode=123'
            . '&virtualAccountNumber=';

        $this->assertSame($expected, $this->createSignature()->buildWebhookDataString($data));
    }

    public function testWebhookDataStringSortsNestedArrayKeysAndKeepsUnicode(): void
    {
        $data = [
            'items' => [
                ['price' => 100, 'name' => 'Dining Chair'],
            ],
            'orderCode' => 42,
        ];

        $expectedItems = json_encode([['name' => 'Dining Chair', 'price' => 100]], JSON_UNESCAPED_UNICODE);
        $expected = 'items=' . $expectedItems . '&orderCode=42';

        $this->assertSame($expected, $this->createSignature()->buildWebhookDataString($data));
    }

    #[DataProvider('webhookSignatureProvider')]
    public function testVerifyWebhook(array $payload, string $signatureOverride, bool $expected): void
    {
        $signature = $this->createSignature();

        if ($signatureOverride === '') {
            $payload['signature'] = hash_hmac(
                'sha256',
                $signature->buildWebhookDataString($payload['data']),
                self::CHECKSUM_KEY
            );
        } else {
            $payload['signature'] = $signatureOverride;
        }

        $this->assertSame($expected, $signature->verifyWebhook($payload, $payload['signature']));
    }

    public static function webhookSignatureProvider(): array
    {
        $data = [
            'orderCode' => 123,
            'amount' => 3000,
            'description' => 'DH0000019',
            'accountNumber' => '12345678',
            'reference' => 'TF230204212323',
            'transactionDateTime' => '2023-02-04 18:25:00',
            'currency' => 'VND',
            'paymentLinkId' => 'abc123',
            'code' => '00',
            'desc' => 'Success',
            'counterAccountBankId' => '',
        ];

        return [
            'valid signature' => [
                ['code' => '00', 'desc' => 'success', 'success' => true, 'data' => $data],
                '',
                true,
            ],
            'invalid signature' => [
                ['code' => '00', 'desc' => 'success', 'success' => true, 'data' => $data],
                str_repeat('a', 64),
                false,
            ],
            'missing data' => [
                ['code' => '00', 'desc' => 'success', 'success' => true],
                str_repeat('a', 64),
                false,
            ],
        ];
    }

    public function testVerifyWebhookReturnsFalseForEmptySignature(): void
    {
        $this->assertFalse($this->createSignature()->verifyWebhook(['data' => ['orderCode' => 1]], ''));
    }
}
