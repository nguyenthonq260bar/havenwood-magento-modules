<?php
declare(strict_types=1);

namespace Company\PayOS\Test\Unit\Model\Webhook;

use Company\PayOS\Model\Webhook\InvalidWebhookPayloadException;
use Company\PayOS\Model\Webhook\PayloadValidator;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class PayloadValidatorTest extends TestCase
{
    private PayloadValidator $validator;

    protected function setUp(): void
    {
        $this->validator = new PayloadValidator();
    }

    public static function validPayload(): array
    {
        return [
            'code' => '00',
            'desc' => 'success',
            'success' => true,
            'signature' => 'abc123',
            'data' => [
                'orderCode' => 1901,
                'amount' => 4630000,
                'currency' => 'vnd',
                'paymentLinkId' => 'link-1',
                'reference' => 'TF-1',
                'code' => '00',
                'desc' => 'Success',
                'counterAccountName' => '',
            ],
        ];
    }

    public function testValidPayloadIsNormalized(): void
    {
        $result = $this->validator->validate(self::validPayload());

        $this->assertSame('00', $result['code']);
        $this->assertSame(1901, $result['orderCode']);
        $this->assertSame(4630000, $result['amount']);
        $this->assertSame('VND', $result['currency']);
        $this->assertSame('link-1', $result['paymentLinkId']);
        $this->assertSame('TF-1', $result['reference']);
        $this->assertSame('00', $result['dataCode']);
    }

    public function testNumericStringsAreAccepted(): void
    {
        $payload = self::validPayload();
        $payload['data']['orderCode'] = '1901';
        $payload['data']['amount'] = '4630000';

        $result = $this->validator->validate($payload);

        $this->assertSame(1901, $result['orderCode']);
        $this->assertSame(4630000, $result['amount']);
    }

    #[DataProvider('missingTopLevelKeyProvider')]
    public function testMissingTopLevelKeyThrows(string $key): void
    {
        $payload = self::validPayload();
        unset($payload[$key]);

        $this->expectException(InvalidWebhookPayloadException::class);
        $this->validator->validate($payload);
    }

    public static function missingTopLevelKeyProvider(): array
    {
        return [['code'], ['desc'], ['data'], ['signature']];
    }

    #[DataProvider('invalidPayloadProvider')]
    public function testInvalidPayloadThrows(array $payload): void
    {
        $this->expectException(InvalidWebhookPayloadException::class);
        $this->validator->validate($payload);
    }

    public static function invalidPayloadProvider(): array
    {
        $valid = self::validPayload();

        $dataNotArray = $valid;
        $dataNotArray['data'] = 'not-an-array';

        $emptySignature = $valid;
        $emptySignature['signature'] = '   ';

        $successNotBool = $valid;
        $successNotBool['success'] = 1;

        $missingOrderCode = $valid;
        unset($missingOrderCode['data']['orderCode']);

        $orderCodeNotInt = $valid;
        $orderCodeNotInt['data']['orderCode'] = 'abc';

        $orderCodeTooSmall = $valid;
        $orderCodeTooSmall['data']['orderCode'] = 0;

        $negativeAmount = $valid;
        $negativeAmount['data']['amount'] = -1;

        $emptyCurrency = $valid;
        $emptyCurrency['data']['currency'] = '';

        $emptyLinkId = $valid;
        $emptyLinkId['data']['paymentLinkId'] = '';

        $arrayReference = $valid;
        $arrayReference['data']['reference'] = ['x'];

        return [
            'data not array' => [$dataNotArray],
            'empty signature' => [$emptySignature],
            'success not bool' => [$successNotBool],
            'missing orderCode' => [$missingOrderCode],
            'orderCode not integer' => [$orderCodeNotInt],
            'orderCode too small' => [$orderCodeTooSmall],
            'negative amount' => [$negativeAmount],
            'empty currency' => [$emptyCurrency],
            'empty paymentLinkId' => [$emptyLinkId],
            'reference not scalar' => [$arrayReference],
        ];
    }
}
