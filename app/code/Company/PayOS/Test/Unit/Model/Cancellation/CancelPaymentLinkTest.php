<?php
declare(strict_types=1);

namespace Company\PayOS\Test\Unit\Model\Cancellation;

use Company\PayOS\Model\Api\Client;
use Company\PayOS\Model\Api\Exception\ApiException;
use Company\PayOS\Model\Api\Exception\TransportException;
use Company\PayOS\Model\Api\ResponseVerifier;
use Company\PayOS\Model\Cancellation\CancelPaymentLink;
use Company\PayOS\Model\Transaction;
use Company\PayOS\Model\TransactionRepository;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Payment;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[AllowMockObjectsWithoutExpectations]
class CancelPaymentLinkTest extends TestCase
{
    private const ORDER_ID = 10;

    private const ORDER_CODE = 1001;

    private function order(string $method = 'payos'): Order
    {
        $payment = $this->createMock(Payment::class);
        $payment->method('getMethod')->willReturn($method);

        $order = $this->createMock(Order::class);
        $order->method('getEntityId')->willReturn(self::ORDER_ID);
        $order->method('getPayment')->willReturn($payment);

        return $order;
    }

    private function transaction(string $status = Transaction::STATUS_PENDING, string $linkId = 'link-1'): Transaction
    {
        return (new TestCancellationTransaction())->setData([
            'transaction_id' => 1,
            'order_id' => self::ORDER_ID,
            'order_code' => self::ORDER_CODE,
            'payment_link_id' => $linkId,
            'amount' => 5000,
            'currency' => 'VND',
            'status' => $status,
        ]);
    }

    private function service(
        Transaction $transaction,
        Client $client,
        bool $signatureValid = true,
        ?TransactionRepository &$saved = null
    ): CancelPaymentLink {
        $repository = $this->createMock(TransactionRepository::class);
        $repository->method('getLatestByOrderId')->willReturn($transaction);
        $repository->method('save')->willReturnCallback(
            static function (Transaction $tx) use (&$saved): Transaction {
                $saved = $tx;
                return $tx;
            }
        );

        $verifier = $this->createMock(ResponseVerifier::class);
        $verifier->method('verify')->willReturn($signatureValid);

        $lock = $this->createMock(LockManagerInterface::class);
        $lock->method('lock')->willReturn(true);

        return new CancelPaymentLink($repository, $client, $verifier, $lock, $this->createMock(LoggerInterface::class));
    }

    private function cancelResponse(string $status = 'CANCELLED'): array
    {
        return [
            'code' => '00',
            'desc' => 'success',
            'data' => ['id' => 'link-1', 'orderCode' => self::ORDER_CODE, 'status' => $status],
            'signature' => 'sig',
        ];
    }

    public function testNonPayosOrderIsSkipped(): void
    {
        $client = $this->createMock(Client::class);
        $client->expects($this->never())->method('cancelPaymentLink');

        $this->service($this->transaction(), $client)->execute($this->order('checkmo'));
    }

    public function testPaidTransactionIsNotCancelled(): void
    {
        $client = $this->createMock(Client::class);
        $client->expects($this->never())->method('cancelPaymentLink');
        $saved = null;

        $this->service($this->transaction(Transaction::STATUS_PAID), $client, true, $saved)
            ->execute($this->order());

        $this->assertNull($saved);
    }

    public function testConfirmedCancellationMarksTransactionCancelled(): void
    {
        $client = $this->createMock(Client::class);
        $client->method('cancelPaymentLink')->willReturn($this->cancelResponse());
        $saved = null;

        $this->service($this->transaction(), $client, true, $saved)->execute($this->order());

        $this->assertNotNull($saved);
        $this->assertSame(Transaction::STATUS_CANCELLED, $saved->getStatus());
        $this->assertSame(CancelPaymentLink::RESULT_CANCELLED, $saved->getLastResult());
    }

    public function testInvalidSignatureKeepsTransactionPending(): void
    {
        $client = $this->createMock(Client::class);
        $client->method('cancelPaymentLink')->willReturn($this->cancelResponse());
        $saved = null;

        $this->service($this->transaction(), $client, false, $saved)->execute($this->order());

        $this->assertNull($saved);
    }

    public function testNonCancelledStatusKeepsTransactionPending(): void
    {
        $client = $this->createMock(Client::class);
        $client->method('cancelPaymentLink')->willReturn($this->cancelResponse('PENDING'));
        $saved = null;

        $this->service($this->transaction(), $client, true, $saved)->execute($this->order());

        $this->assertNull($saved);
    }

    public function testApiExceptionKeepsTransactionPending(): void
    {
        $client = $this->createMock(Client::class);
        $client->method('cancelPaymentLink')->willThrowException(new ApiException('cannot cancel', 200, '01'));
        $saved = null;

        $this->service($this->transaction(), $client, true, $saved)->execute($this->order());

        $this->assertNull($saved);
    }

    public function testTransportExceptionKeepsTransactionPending(): void
    {
        $client = $this->createMock(Client::class);
        $client->method('cancelPaymentLink')->willThrowException(new TransportException('timeout'));
        $saved = null;

        $this->service($this->transaction(), $client, true, $saved)->execute($this->order());

        $this->assertNull($saved);
    }
}

final class TestCancellationTransaction extends Transaction
{
    public function __construct()
    {
    }
}
