<?php
declare(strict_types=1);

namespace Company\PayOS\Test\Unit\Model\Reconciliation;

use Company\PayOS\Model\Api\Client;
use Company\PayOS\Model\Api\Exception\TransportException;
use Company\PayOS\Model\Api\ResponseVerifier;
use Company\PayOS\Model\Api\Signature;
use Company\PayOS\Model\Config;
use Company\PayOS\Model\Reconciliation\PaymentReconciler;
use Company\PayOS\Model\Transaction;
use Company\PayOS\Model\TransactionRepository;
use Company\PayOS\Model\Webhook\WebhookProcessor;
use Magento\Framework\Lock\LockManagerInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[AllowMockObjectsWithoutExpectations]
class PaymentReconcilerTest extends TestCase
{
    private function transaction(int $id, int $orderCode, int $amount = 5000): Transaction
    {
        return (new TestReconcilerTransaction())->setData([
            'transaction_id' => $id,
            'order_id' => 100 + $id,
            'order_code' => $orderCode,
            'payment_link_id' => 'link-' . $id,
            'amount' => $amount,
            'currency' => 'VND',
            'status' => Transaction::STATUS_PENDING,
            'reconcile_attempts' => 0,
            'last_result_at' => null,
        ]);
    }

    private function config(int $batch = 10): Config
    {
        $config = $this->createMock(Config::class);
        $config->method('isReconcileEnabled')->willReturn(true);
        $config->method('getReconcileBatchSize')->willReturn($batch);
        $config->method('getReconcileMinAgeMinutes')->willReturn(0);
        $config->method('getReconcileMaxAttempts')->willReturn(10);

        return $config;
    }

    private function reconciler(
        Client $client,
        TransactionRepository $repository,
        Config $config,
        ?WebhookProcessor $processor = null,
        ?ResponseVerifier $verifier = null
    ): PaymentReconciler {
        $lock = $this->createMock(LockManagerInterface::class);
        $lock->method('lock')->willReturn(true);

        return new PaymentReconciler(
            $client,
            $this->createMock(Signature::class),
            $verifier ?? $this->createMock(ResponseVerifier::class),
            $config,
            $repository,
            $processor ?? $this->createMock(WebhookProcessor::class),
            $lock,
            $this->createMock(LoggerInterface::class)
        );
    }

    public function testUnexpectedExceptionIsIsolatedPerTransaction(): void
    {
        $tx1 = $this->transaction(1, 1001);
        $tx2 = $this->transaction(2, 1002);

        $repository = $this->createMock(TransactionRepository::class);
        $repository->method('getPendingForReconciliation')->willReturn([$tx1, $tx2]);

        $updated = [];
        $repository->method('updateReconciliationFields')->willReturnCallback(
            static function (int $id, ?string $code, bool $increment) use (&$updated): int {
                $updated[] = [$id, $code, $increment];
                return 1;
            }
        );

        $client = $this->createMock(Client::class);
        $client->expects($this->exactly(2))->method('getPaymentLink')->willReturnCallback(
            static function (int $orderCode): array {
                if ($orderCode === 1001) {
                    throw new \RuntimeException('boom');
                }
                throw new TransportException('timeout');
            }
        );

        $summary = $this->reconciler($client, $repository, $this->config())->run();

        $this->assertSame(2, $summary['checked']);
        $this->assertSame(2, $summary['errors']);
        $this->assertContains([1, PaymentReconciler::RESULT_EXCEPTION, true], $updated);
    }

    public function testFailureUsesGuardedPartialUpdateInsteadOfFullSave(): void
    {
        $tx = $this->transaction(3, 1003);

        $repository = $this->createMock(TransactionRepository::class);
        $repository->method('getPendingForReconciliation')->willReturn([$tx]);
        $repository->expects($this->never())->method('save');
        $repository->expects($this->once())
            ->method('updateReconciliationFields')
            ->with(3, PaymentReconciler::RESULT_TIMEOUT, true)
            ->willReturn(1);

        $client = $this->createMock(Client::class);
        $client->method('getPaymentLink')->willThrowException(new TransportException('timeout'));

        $this->reconciler($client, $repository, $this->config())->run();
    }

    public function testSuccessfulPaymentDoesNotRewriteTransaction(): void
    {
        $tx = $this->transaction(4, 1004);

        $repository = $this->createMock(TransactionRepository::class);
        $repository->expects($this->never())->method('save');
        $repository->expects($this->never())->method('updateReconciliationFields');

        $client = $this->createMock(Client::class);
        $client->method('getPaymentLink')->willReturn([
            'code' => '00',
            'data' => [
                'id' => 'link-4',
                'orderCode' => 1004,
                'amount' => 5000,
                'amountPaid' => 5000,
                'status' => 'PAID',
                'transactions' => [[
                    'reference' => 'FT-4',
                    'accountNumber' => '1',
                    'transactionDateTime' => '2026-12-03 10:00:00',
                    'counterAccountBankId' => '',
                    'counterAccountName' => '',
                    'counterAccountNumber' => '',
                ]],
            ],
            'signature' => 'sig',
        ]);

        $verifier = $this->createMock(ResponseVerifier::class);
        $verifier->method('verify')->willReturn(true);

        $processor = $this->createMock(WebhookProcessor::class);
        $processor->expects($this->once())
            ->method('process')
            ->willReturn(new \Company\PayOS\Model\Webhook\WebhookResult('paid', 'ok', 1004, 104));

        $result = $this->reconciler($client, $repository, $this->config(), $processor, $verifier)
            ->reconcileOne($tx);

        $this->assertSame('paid', $result);
    }
}

final class TestReconcilerTransaction extends Transaction
{
    public function __construct()
    {
    }

    public function getId()
    {
        return (int)$this->getData('transaction_id');
    }
}
