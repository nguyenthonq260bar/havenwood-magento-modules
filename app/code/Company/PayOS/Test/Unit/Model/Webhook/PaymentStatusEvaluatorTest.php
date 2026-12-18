<?php
declare(strict_types=1);

namespace Company\PayOS\Test\Unit\Model\Webhook;

use Company\PayOS\Model\Webhook\PaymentStatusEvaluator;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class PaymentStatusEvaluatorTest extends TestCase
{
    #[DataProvider('evaluateProvider')]
    public function testEvaluate(array $payload, string $expected): void
    {
        $this->assertSame($expected, (new PaymentStatusEvaluator())->evaluate($payload));
    }

    public static function evaluateProvider(): array
    {
        $paid = ['code' => '00', 'success' => true, 'data' => ['code' => '00']];
        /* Payload mẫu chính thức: https://payos.vn/docs/du-lieu-tra-ve/webhook */
        $officialSample = [
            'code' => '00',
            'desc' => 'success',
            'success' => true,
            'data' => [
                'orderCode' => 123,
                'amount' => 3000,
                'description' => 'VQRIO123',
                'accountNumber' => '12345678',
                'reference' => 'TF230204212323',
                'transactionDateTime' => '2023-02-04 18:25:00',
                'currency' => 'VND',
                'paymentLinkId' => '124c33293c43417ab7879e14c8d9eb18',
                'code' => '00',
                'desc' => 'Success',
                'counterAccountBankId' => '',
                'counterAccountBankName' => '',
                'counterAccountName' => '',
                'counterAccountNumber' => '',
                'virtualAccountName' => '',
                'virtualAccountNumber' => '',
            ],
            'signature' => 'whatever',
        ];

        return [
            'official payOS webhook sample' => [$officialSample, PaymentStatusEvaluator::PAID],
            'assumed paid rule' => [$paid, PaymentStatusEvaluator::PAID],
            'success missing (legacy test payload)' => [
                ['code' => '00', 'data' => ['code' => '00']],
                PaymentStatusEvaluator::UNSUPPORTED,
            ],
            'success false' => [
                ['code' => '00', 'success' => false, 'data' => ['code' => '00']],
                PaymentStatusEvaluator::UNSUPPORTED,
            ],
            'top code not 00' => [
                ['code' => '01', 'success' => true, 'data' => ['code' => '00']],
                PaymentStatusEvaluator::UNSUPPORTED,
            ],
            'data code missing' => [
                ['code' => '00', 'success' => true, 'data' => []],
                PaymentStatusEvaluator::UNSUPPORTED,
            ],
            'data code not 00' => [
                ['code' => '00', 'success' => true, 'data' => ['code' => '01']],
                PaymentStatusEvaluator::UNSUPPORTED,
            ],
            'success passed as string' => [
                ['code' => '00', 'success' => 'true', 'data' => ['code' => '00']],
                PaymentStatusEvaluator::UNSUPPORTED,
            ],
            'data missing' => [['code' => '00', 'success' => true], PaymentStatusEvaluator::UNSUPPORTED],
        ];
    }
}
