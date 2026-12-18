<?php
declare(strict_types=1);

namespace Company\PayOS\Test\Unit\Model\Webhook;

use Company\PayOS\Model\Api\Signature;
use Company\PayOS\Model\Transaction;
use Company\PayOS\Model\TransactionRepository;
use Company\PayOS\Model\Webhook\PayloadValidator;
use Company\PayOS\Model\Webhook\PaymentStatusEvaluator;
use Company\PayOS\Model\Webhook\WebhookProcessor;
use Company\PayOS\Model\Webhook\WebhookResult;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Invoice;
use Magento\Sales\Model\Order\Payment;
use Magento\Sales\Model\ResourceModel\Order\Invoice\Collection as InvoiceCollection;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[AllowMockObjectsWithoutExpectations]
class WebhookProcessorTest extends TestCase
{
    private const ORDER_ID = 22;

    private const ORDER_CODE = 1901;

    private const AMOUNT = 4630000;

    private Signature $signature;

    private TransactionRepository $transactionRepository;

    private OrderRepositoryInterface $orderRepository;

    private AdapterInterface $connection;

    private Payment $payment;

    private Order $order;

    protected function setUp(): void
    {
        $this->signature = $this->createMock(Signature::class);
        $this->signature->method('hasChecksumKey')->willReturn(true);
        $this->signature->method('verifyWebhook')->willReturn(true);

        $this->transactionRepository = $this->createMock(TransactionRepository::class);

        $this->connection = $this->createMock(AdapterInterface::class);
        $this->connection->method('getTableName')->willReturn('sales_payment_transaction');

        $this->payment = $this->createMock(Payment::class);
        $this->payment->method('getMethod')->willReturn(WebhookProcessor::PAYOS_METHOD_CODE);

        $this->order = $this->createMock(Order::class);
        $this->order->method('getPayment')->willReturn($this->payment);
        $this->order->method('getInvoiceCollection')->willReturn($this->invoiceCollection([]));
        $this->order->method('getOrderCurrencyCode')->willReturn('VND');
        $this->order->method('getBaseCurrencyCode')->willReturn('VND');
        $this->order->method('getBaseTotalDue')->willReturn((float)self::AMOUNT);

        $this->orderRepository = $this->createMock(OrderRepositoryInterface::class);
        $this->orderRepository->method('get')->willReturn($this->order);
    }

    private function expectReconciliation(array $invoiceTransactionIds, array $captureTransactionIds, string $expectedCode): void
    {
        $this->transactionRepository->method('getByOrderCodeForUpdate')->willReturn($this->transaction());
        $this->connection->method('fetchCol')->willReturn($captureTransactionIds);
        $this->payment->expects($this->never())->method('registerCaptureNotification');
        $this->orderRepository->expects($this->never())->method('save');

        $saved = null;
        $this->transactionRepository->method('save')->willReturnCallback(
            static function (Transaction $transaction) use (&$saved): Transaction {
                $saved = $transaction;
                return $transaction;
            }
        );

        $this->order = $this->createMock(Order::class);
        $this->order->method('getPayment')->willReturn($this->payment);
        $this->order->method('getInvoiceCollection')
            ->willReturn($this->invoiceCollection($invoiceTransactionIds));
        $this->orderRepository = $this->createMock(OrderRepositoryInterface::class);
        $this->orderRepository->method('get')->willReturn($this->order);

        $result = $this->processor()->process($this->payload());

        $this->assertSame($expectedCode, $result->getCode());
        if ($expectedCode === WebhookResult::ORDER_ALREADY_INVOICED) {
            $this->assertNotNull($saved);
            $this->assertSame(Transaction::STATUS_PAID, $saved->getStatus());
            $this->assertSame(WebhookResult::ORDER_ALREADY_INVOICED, $saved->getLastResult());
        }
    }

    private function expectNoReconciliation(array $invoiceTransactionIds, array $captureTransactionIds, string $expectedCode): void
    {
        $this->transactionRepository->method('getByOrderCodeForUpdate')->willReturn($this->transaction());
        $this->connection->method('fetchCol')->willReturn($captureTransactionIds);
        $this->payment->expects($this->never())->method('registerCaptureNotification');
        $this->orderRepository->expects($this->never())->method('save');

        $saved = null;
        $this->transactionRepository->method('save')->willReturnCallback(
            static function (Transaction $transaction) use (&$saved): Transaction {
                $saved = $transaction;
                return $transaction;
            }
        );

        $this->order = $this->createMock(Order::class);
        $this->order->method('getPayment')->willReturn($this->payment);
        $this->order->method('getInvoiceCollection')
            ->willReturn($this->invoiceCollection($invoiceTransactionIds));
        $this->orderRepository = $this->createMock(OrderRepositoryInterface::class);
        $this->orderRepository->method('get')->willReturn($this->order);

        $result = $this->processor()->process($this->payload());

        $this->assertSame($expectedCode, $result->getCode());
        $this->assertNotNull($saved, 'The result must be recorded on the transaction for reconciliation');
        $this->assertSame($expectedCode, $saved->getLastResult());
        $this->assertSame(Transaction::STATUS_PENDING, $saved->getStatus(), 'The status must not change when reconciliation is required');
    }

    private function invoiceCollection(array $transactionIds): InvoiceCollection
    {
        $items = [];
        foreach ($transactionIds as $transactionId) {
            $invoice = $this->createMock(Invoice::class);
            $invoice->method('getTransactionId')->willReturn($transactionId);
            $items[] = $invoice;
        }

        $collection = $this->createMock(InvoiceCollection::class);
        $collection->method('getItems')->willReturn($items);

        return $collection;
    }

    private function processor(): WebhookProcessor
    {
        $resourceConnection = $this->createMock(ResourceConnection::class);
        $resourceConnection->method('getConnection')->willReturn($this->connection);

        return new WebhookProcessor(
            $this->signature,
            new PayloadValidator(),
            new PaymentStatusEvaluator(),
            $this->transactionRepository,
            $this->orderRepository,
            $resourceConnection,
            $this->createMock(LoggerInterface::class)
        );
    }

    private function payload(array $dataOverride = [], array $topOverride = []): array
    {
        return array_replace_recursive([
            'code' => '00',
            'desc' => 'success',
            'success' => true,
            'signature' => 'valid-signature',
            'data' => array_replace([
                'orderCode' => self::ORDER_CODE,
                'amount' => self::AMOUNT,
                'currency' => 'VND',
                'paymentLinkId' => 'link-1',
                'reference' => 'TF-1',
                'code' => '00',
                'desc' => 'Success',
            ], $dataOverride),
        ], $topOverride);
    }

    private function transaction(array $override = []): Transaction
    {
        return (new TestTransaction())->setData(array_replace([
            'transaction_id' => 1,
            'order_id' => self::ORDER_ID,
            'order_increment_id' => '000000022',
            'order_code' => self::ORDER_CODE,
            'payment_link_id' => 'link-1',
            'amount' => self::AMOUNT,
            'currency' => 'VND',
            'status' => Transaction::STATUS_PENDING,
            'attempt' => 1,
        ], $override));
    }

    public function testMissingChecksumKeyRejectsWebhookWithoutTouchingDatabase(): void
    {
        $this->signature = $this->createMock(Signature::class);
        $this->signature->method('hasChecksumKey')->willReturn(false);
        $this->signature->expects($this->never())->method('verifyWebhook');

        $this->transactionRepository->expects($this->never())->method('getByOrderCodeForUpdate');
        $this->transactionRepository->expects($this->never())->method('save');
        $this->orderRepository->expects($this->never())->method('get');

        $result = $this->processor()->process($this->payload());

        $this->assertSame(WebhookResult::INVALID_SIGNATURE, $result->getCode());
    }

    public function testInvalidSignatureDoesNotTouchDatabase(): void
    {
        $this->signature = $this->createMock(Signature::class);
        $this->signature->method('verifyWebhook')->willReturn(false);

        $this->transactionRepository->expects($this->never())->method('getByOrderCodeForUpdate');

        $result = $this->processor()->process($this->payload());

        $this->assertSame(WebhookResult::INVALID_SIGNATURE, $result->getCode());
    }

    public function testMissingDataFailsPayloadValidation(): void
    {
        $payload = $this->payload();
        unset($payload['data']);

        $this->transactionRepository->expects($this->never())->method('getByOrderCodeForUpdate');

        $result = $this->processor()->process($payload);

        $this->assertSame(WebhookResult::INVALID_PAYLOAD, $result->getCode());
    }

    public function testTransactionNotFound(): void
    {
        $this->transactionRepository->method('getByOrderCodeForUpdate')->willReturn(null);
        $this->connection->expects($this->once())->method('commit');

        $result = $this->processor()->process($this->payload());

        $this->assertSame(WebhookResult::TRANSACTION_NOT_FOUND, $result->getCode());
    }

    public function testPaymentLinkIdMismatch(): void
    {
        $this->transactionRepository->method('getByOrderCodeForUpdate')
            ->willReturn($this->transaction(['payment_link_id' => 'another-link']));

        $result = $this->processor()->process($this->payload());

        $this->assertSame(WebhookResult::PAYMENT_LINK_MISMATCH, $result->getCode());
    }

    public function testTransactionAmountMismatch(): void
    {
        $this->transactionRepository->method('getByOrderCodeForUpdate')->willReturn($this->transaction());

        $result = $this->processor()->process($this->payload(['amount' => 1000]));

        $this->assertSame(WebhookResult::TRANSACTION_AMOUNT_MISMATCH, $result->getCode());
    }

    public function testCurrencyMismatch(): void
    {
        $this->transactionRepository->method('getByOrderCodeForUpdate')
            ->willReturn($this->transaction(['currency' => 'USD']));

        $result = $this->processor()->process($this->payload());

        $this->assertSame(WebhookResult::CURRENCY_MISMATCH, $result->getCode());
    }

    public function testTransactionAlreadyPaidIsDuplicate(): void
    {
        $this->transactionRepository->method('getByOrderCodeForUpdate')
            ->willReturn($this->transaction(['status' => Transaction::STATUS_PAID]));

        $this->payment->expects($this->never())->method('registerCaptureNotification');
        $this->orderRepository->expects($this->never())->method('save');

        $result = $this->processor()->process($this->payload());

        $this->assertSame(WebhookResult::DUPLICATE, $result->getCode());
    }

    public function testPaidWebhookSentTwiceOnlyCapturesOnce(): void
    {
        $this->transactionRepository->method('getByOrderCodeForUpdate')
            ->willReturnOnConsecutiveCalls(
                $this->transaction(),
                $this->transaction(['status' => Transaction::STATUS_PAID])
            );

        $this->payment->expects($this->once())
            ->method('registerCaptureNotification')
            ->with((float)self::AMOUNT, true);
        $this->orderRepository->expects($this->once())->method('save')->with($this->order);

        $processor = $this->processor();

        $first = $processor->process($this->payload());
        $second = $processor->process($this->payload());

        $this->assertSame(WebhookResult::PAID, $first->getCode());
        $this->assertSame(WebhookResult::DUPLICATE, $second->getCode());
    }

    public function testConcurrentWebhooksAreSerializedByRowLock(): void
    {
        // Mô phỏng 2 webhook đồng thời: webhook thứ 2 chỉ đọc được sau khi webhook 1 commit,
        // nên thấy transaction đã PAID.
        $this->transactionRepository->method('getByOrderCodeForUpdate')
            ->willReturnOnConsecutiveCalls(
                $this->transaction(),
                $this->transaction(['status' => Transaction::STATUS_PAID])
            );

        $this->connection->expects($this->exactly(2))->method('beginTransaction');
        $this->connection->expects($this->exactly(2))->method('commit');
        $this->connection->expects($this->never())->method('rollBack');
        $this->payment->expects($this->once())->method('registerCaptureNotification');

        $processor = $this->processor();
        $processor->process($this->payload());
        $processor->process($this->payload());
    }

    public function testOrderNotFound(): void
    {
        $this->transactionRepository->method('getByOrderCodeForUpdate')->willReturn($this->transaction());

        $this->orderRepository = $this->createMock(OrderRepositoryInterface::class);
        $this->orderRepository->method('get')->willThrowException(
            new NoSuchEntityException(__('Order not found'))
        );

        $result = $this->processor()->process($this->payload());

        $this->assertSame(WebhookResult::ORDER_NOT_FOUND, $result->getCode());
    }

    public function testOrderIdNullIsNotProcessed(): void
    {
        $this->transactionRepository->method('getByOrderCodeForUpdate')
            ->willReturn($this->transaction(['order_id' => null]));

        $this->orderRepository->expects($this->never())->method('get');
        $this->payment->expects($this->never())->method('registerCaptureNotification');

        $result = $this->processor()->process($this->payload());

        $this->assertSame(WebhookResult::ORDER_ID_MISSING, $result->getCode());
    }

    public function testInvoiceCreatedByThisPayosTransactionIsReconciled(): void
    {
        $this->expectReconciliation(
            ['TF-1'],   // invoice.transaction_id khớp transaction id của webhook
            [],         // không cần capture transaction để kết luận
            WebhookResult::ORDER_ALREADY_INVOICED
        );
    }

    public function testInvoiceWithEmptyTransactionIdButMatchingCaptureTransactionIsReconciled(): void
    {
        $this->expectReconciliation(
            [''],
            ['TF-1'],
            WebhookResult::ORDER_ALREADY_INVOICED
        );
    }

    public function testInvoiceWithDifferentTransactionIdIsConflict(): void
    {
        $this->expectNoReconciliation(
            ['OTHER-TXN'],
            ['OTHER-TXN'],
            WebhookResult::INVOICE_CONFLICT
        );
    }

    public function testInvoiceWithoutTransactionIdAndWithoutCaptureTransactionNeedsReview(): void
    {
        $this->expectNoReconciliation(
            [''],
            [],
            WebhookResult::NEEDS_REVIEW
        );
    }

    public function testCaptureTransactionWithoutInvoiceNeedsReview(): void
    {
        $this->expectNoReconciliation(
            [],
            ['TF-1'],
            WebhookResult::NEEDS_REVIEW
        );
    }

    public function testMixedInvoicesWithUnknownTransactionIdNeedsReview(): void
    {
        $this->expectNoReconciliation(
            ['TF-1', ''],
            ['TF-1'],
            WebhookResult::NEEDS_REVIEW
        );
    }

    public function testPaidAmountLowerThanOrderDueDoesNotInvoice(): void
    {
        $this->transactionRepository->method('getByOrderCodeForUpdate')
            ->willReturn($this->transaction(['amount' => 4000000]));

        $this->payment->expects($this->never())->method('registerCaptureNotification');
        $this->orderRepository->expects($this->never())->method('save');

        $result = $this->processor()->process($this->payload(['amount' => 4000000]));

        $this->assertSame(WebhookResult::ORDER_AMOUNT_MISMATCH, $result->getCode());
    }

    public function testPaidAmountHigherThanOrderDueDoesNotInvoice(): void
    {
        $this->transactionRepository->method('getByOrderCodeForUpdate')
            ->willReturn($this->transaction(['amount' => 5000000]));

        $this->payment->expects($this->never())->method('registerCaptureNotification');
        $this->orderRepository->expects($this->never())->method('save');

        $result = $this->processor()->process($this->payload(['amount' => 5000000]));

        $this->assertSame(WebhookResult::ORDER_AMOUNT_MISMATCH, $result->getCode());
    }

    public function testTransactionStatusNotAllowed(): void
    {
        $this->transactionRepository->method('getByOrderCodeForUpdate')
            ->willReturn($this->transaction(['status' => Transaction::STATUS_CANCELLED]));

        $result = $this->processor()->process($this->payload());

        $this->assertSame(WebhookResult::TRANSACTION_STATE_NOT_ALLOWED, $result->getCode());
    }

    public function testUnsupportedWebhookStatusSkipsProcessing(): void
    {
        $this->transactionRepository->expects($this->never())->method('getByOrderCodeForUpdate');

        // success=true + code 00 nhưng data.code != 00 -> chưa có enum chính thức -> bỏ qua
        $result = $this->processor()->process($this->payload(['code' => '01']));

        $this->assertSame(WebhookResult::UNSUPPORTED_STATUS, $result->getCode());
    }

    public function testNativeCaptureExceptionKeepsTransactionPending(): void
    {
        $this->transactionRepository->method('getByOrderCodeForUpdate')->willReturn($this->transaction());

        $this->payment->method('registerCaptureNotification')
            ->willThrowException(new \Exception('capture failed'));

        $this->orderRepository->expects($this->never())->method('save');
        $this->connection->expects($this->once())->method('rollBack');

        $saved = null;
        $this->transactionRepository->method('save')->willReturnCallback(
            static function (Transaction $transaction) use (&$saved): Transaction {
                $saved = $transaction;
                return $transaction;
            }
        );

        $result = $this->processor()->process($this->payload());

        $this->assertSame(WebhookResult::PROCESSING_ERROR, $result->getCode());
        $this->assertNotNull($saved);
        $this->assertSame(WebhookResult::PROCESSING_ERROR, $saved->getLastResult());
        $this->assertSame(Transaction::STATUS_PENDING, $saved->getStatus());
    }

    public function testOrderPaymentMethodIsNotPayos(): void
    {
        $this->transactionRepository->method('getByOrderCodeForUpdate')->willReturn($this->transaction());

        $otherPayment = $this->createMock(Payment::class);
        $otherPayment->method('getMethod')->willReturn('checkmo');

        $this->order = $this->createMock(Order::class);
        $this->order->method('getPayment')->willReturn($otherPayment);

        $this->orderRepository = $this->createMock(OrderRepositoryInterface::class);
        $this->orderRepository->method('get')->willReturn($this->order);

        $otherPayment->expects($this->never())->method('registerCaptureNotification');

        $result = $this->processor()->process($this->payload());

        $this->assertSame(WebhookResult::ORDER_METHOD_MISMATCH, $result->getCode());
    }

    public function testSuccessfulPaymentCapturesViaNativeOperation(): void
    {
        $this->transactionRepository->method('getByOrderCodeForUpdate')->willReturn($this->transaction());

        $saved = null;
        $this->transactionRepository->method('save')->willReturnCallback(
            static function (Transaction $transaction) use (&$saved): Transaction {
                $saved = $transaction;
                return $transaction;
            }
        );

        $this->payment->expects($this->once())->method('setTransactionId')->with('TF-1');
        $this->payment->expects($this->once())
            ->method('registerCaptureNotification')
            ->with((float)self::AMOUNT, true);
        $this->orderRepository->expects($this->once())->method('save')->with($this->order);
        $this->connection->expects($this->once())->method('commit');

        $result = $this->processor()->process($this->payload());

        $this->assertSame(WebhookResult::PAID, $result->getCode());
        $this->assertNotNull($saved);
        $this->assertSame(Transaction::STATUS_PAID, $saved->getStatus());
        $this->assertSame('link-1', $saved->getPaymentLinkId());
        $this->assertSame(WebhookResult::PAID, $saved->getLastResult());
    }

    public function testReferenceFallbackTransactionId(): void
    {
        $this->transactionRepository->method('getByOrderCodeForUpdate')->willReturn($this->transaction());

        $this->payment->expects($this->once())
            ->method('setTransactionId')
            ->with('PAYOS-' . self::ORDER_CODE);

        $this->processor()->process($this->payload(['reference' => '']));
    }
}

/**
 * Transaction giả cho unit test (không gọi constructor của AbstractModel).
 */
final class TestTransaction extends Transaction
{
    public function __construct()
    {
        $this->_data = [];
    }

    protected function _construct()
    {
    }
}
