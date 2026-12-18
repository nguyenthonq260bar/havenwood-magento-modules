<?php
declare(strict_types=1);

namespace Company\PayOS\Test\Unit\Model\Checkout;

use Company\PayOS\Model\Api\Client;
use Company\PayOS\Model\Api\Exception\ApiException;
use Company\PayOS\Model\Api\Exception\TransportException;
use Company\PayOS\Model\Api\PayloadBuilder;
use Company\PayOS\Model\Checkout\PaymentLinkManager;
use Company\PayOS\Model\Checkout\PaymentLinkResult;
use Company\PayOS\Model\Checkout\VndAmount;
use Company\PayOS\Model\Checkout\VndAmountResolver;
use Company\PayOS\Model\OrderCode\OrderCodeResolver;
use Company\PayOS\Model\Transaction;
use Company\PayOS\Model\TransactionFactory;
use Company\PayOS\Model\TransactionRepository;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Model\Context as ModelContext;
use Magento\Framework\Registry;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Payment;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[AllowMockObjectsWithoutExpectations]
class PaymentLinkManagerTest extends TestCase
{
    private const RETURN_URL = 'https://shop.test/payos/checkout/return?order=1&token=x';
    private const CANCEL_URL = 'https://shop.test/payos/checkout/return?order=1&token=x&cancel=1';

    private PayloadBuilder $payloadBuilder;
    private VndAmountResolver $vndAmountResolver;
    private Client $client;
    private TransactionRepository $repository;
    private TransactionFactory $transactionFactory;
    private LockManagerInterface $lockManager;
    private LoggerInterface $logger;

    private array $saved = [];
    private int $maxAttempt = 0;

    protected function setUp(): void
    {
        $this->payloadBuilder = $this->createMock(PayloadBuilder::class);
        $this->vndAmountResolver = $this->createMock(VndAmountResolver::class);
        $this->vndAmountResolver->method('resolve')->willReturn(new VndAmount(100000, 1.0));
        $this->client = $this->createMock(Client::class);
        $this->repository = $this->createMock(TransactionRepository::class);
        $this->transactionFactory = $this->createMock(TransactionFactory::class);
        $this->lockManager = $this->createMock(LockManagerInterface::class);
        $this->logger = $this->createMock(LoggerInterface::class);

        $this->lockManager->method('lock')->willReturn(true);
        $this->transactionFactory->method('create')->willReturnCallback(
            fn(): Transaction => $this->newTransaction()
        );
        $this->repository->method('save')->willReturnCallback(
            function (Transaction $transaction): Transaction {
                $this->saved[] = clone $transaction;
                return $transaction;
            }
        );
        $this->repository->method('getMaxAttemptForOrder')->willReturnCallback(
            fn(): int => $this->maxAttempt
        );

        $this->payloadBuilder->method('buildSigned')->willReturnCallback(
            static fn($order, int $orderCode, int $amount): array => [
                'orderCode' => $orderCode,
                'amount' => $amount,
                'description' => 'DH000000001',
                'cancelUrl' => self::CANCEL_URL,
                'returnUrl' => self::RETURN_URL,
                'signature' => 'sig',
            ]
        );
    }

    private function manager(): PaymentLinkManager
    {
        return new PaymentLinkManager(
            $this->payloadBuilder,
            $this->vndAmountResolver,
            $this->client,
            $this->repository,
            $this->transactionFactory,
            new OrderCodeResolver(),
            $this->lockManager,
            $this->logger
        );
    }

    private function order(string $state = Order::STATE_PENDING_PAYMENT, string $method = 'payos'): Order
    {
        $payment = $this->createMock(Payment::class);
        $payment->method('getMethod')->willReturn($method);
        $payment->method('getAmountPaid')->willReturn(0.0);

        $order = $this->createMock(Order::class);
        $order->method('getEntityId')->willReturn(1);
        $order->method('getId')->willReturn(1);
        $order->method('getPayment')->willReturn($payment);
        $order->method('getState')->willReturn($state);
        $order->method('getTotalInvoiced')->willReturn(0.0);
        $order->method('hasInvoices')->willReturn(false);
        $order->method('getOrderCurrencyCode')->willReturn('VND');
        $order->method('getGrandTotal')->willReturn(100000.0);
        $order->method('getIncrementId')->willReturn('000000001');

        return $order;
    }

    private function newTransaction(): Transaction
    {
        // Không gọi _init() để unit test không cần ObjectManager/resource.
        return new class(
            $this->createMock(ModelContext::class),
            $this->createMock(Registry::class)
        ) extends Transaction {
            protected function _construct()
            {
            }
        };
    }

    private function existingTransaction(array $data): Transaction
    {
        $transaction = $this->newTransaction();
        $transaction->setData($data);

        return $transaction;
    }

    public function testCreatesLinkAndPersistsResult(): void
    {
        $this->repository->method('getLatestByOrderId')->willReturn(null);
        $this->client->method('createPaymentLink')->willReturn([
            'code' => '00',
            'data' => [
                'checkoutUrl' => 'https://pay.payos.vn/web/abc',
                'paymentLinkId' => 'link-abc',
            ],
        ]);

        $result = $this->manager()->getOrCreate($this->order(), self::RETURN_URL, self::CANCEL_URL);

        $this->assertSame(PaymentLinkResult::CREATED, $result->getState());
        $this->assertTrue($result->isRedirect());
        $this->assertSame('https://pay.payos.vn/web/abc', $result->getCheckoutUrl());

        $this->assertCount(2, $this->saved);
        $this->assertSame('create_started', $this->saved[0]->getLastResult());
        $final = $this->saved[1];
        $this->assertSame('link-abc', $final->getPaymentLinkId());
        $this->assertSame('https://pay.payos.vn/web/abc', $final->getCheckoutUrl());
        $this->assertSame(PaymentLinkManager::LAST_LINK_CREATED, $final->getLastResult());
        $this->assertSame(Transaction::STATUS_PENDING, $final->getStatus());
    }

    public function testCredentialsRejectedIsFinalFailure(): void
    {
        $this->repository->method('getLatestByOrderId')->willReturn(null);
        $this->client->method('createPaymentLink')
            ->willThrowException(new ApiException('payOS rejected credentials (HTTP 401).', 401));

        $result = $this->manager()->getOrCreate($this->order(), self::RETURN_URL, self::CANCEL_URL);

        $this->assertSame(PaymentLinkResult::FAILED, $result->getState());
        $this->assertTrue($result->canRetry());
        $final = end($this->saved);
        $this->assertSame(Transaction::STATUS_FAILED, $final->getStatus());
        $this->assertSame(PaymentLinkManager::LAST_CREDENTIALS_REJECTED, $final->getLastResult());
    }

    public function testRateLimitedIsFinalFailure(): void
    {
        $this->repository->method('getLatestByOrderId')->willReturn(null);
        $this->client->method('createPaymentLink')
            ->willThrowException(new ApiException('rate limit', 429));

        $result = $this->manager()->getOrCreate($this->order(), self::RETURN_URL, self::CANCEL_URL);

        $this->assertSame(PaymentLinkResult::FAILED, $result->getState());
        $this->assertSame(PaymentLinkManager::LAST_RATE_LIMITED, end($this->saved)->getLastResult());
        $this->assertSame(Transaction::STATUS_FAILED, end($this->saved)->getStatus());
    }

    public function testServerErrorIsUnknownAndKeepsPending(): void
    {
        $this->repository->method('getLatestByOrderId')->willReturn(null);
        $this->client->method('createPaymentLink')
            ->willThrowException(new ApiException('server error', 503));

        $result = $this->manager()->getOrCreate($this->order(), self::RETURN_URL, self::CANCEL_URL);

        $this->assertSame(PaymentLinkResult::UNKNOWN, $result->getState());
        $this->assertFalse($result->canRetry());
        $final = end($this->saved);
        $this->assertSame(Transaction::STATUS_PENDING, $final->getStatus());
        $this->assertSame(PaymentLinkManager::LAST_SERVER_ERROR, $final->getLastResult());
    }

    public function testTimeoutIsUnknownAndNeverRetried(): void
    {
        $this->repository->method('getLatestByOrderId')->willReturn(null);
        $this->client->method('createPaymentLink')
            ->willThrowException(new TransportException('timeout'));

        $result = $this->manager()->getOrCreate($this->order(), self::RETURN_URL, self::CANCEL_URL);

        $this->assertSame(PaymentLinkResult::UNKNOWN, $result->getState());
        $this->assertSame(PaymentLinkManager::LAST_TIMEOUT, end($this->saved)->getLastResult());
        $this->assertSame(Transaction::STATUS_PENDING, end($this->saved)->getStatus());
    }

    public function testInvalidJsonIsUnknown(): void
    {
        $this->repository->method('getLatestByOrderId')->willReturn(null);
        $this->client->method('createPaymentLink')
            ->willThrowException(new ApiException('invalid json', 0));

        $result = $this->manager()->getOrCreate($this->order(), self::RETURN_URL, self::CANCEL_URL);

        $this->assertSame(PaymentLinkResult::UNKNOWN, $result->getState());
        $this->assertSame(PaymentLinkManager::LAST_INVALID_RESPONSE, end($this->saved)->getLastResult());
    }

    public function testMissingCheckoutUrlIsUnknown(): void
    {
        $this->repository->method('getLatestByOrderId')->willReturn(null);
        $this->client->method('createPaymentLink')->willReturn([
            'code' => '00',
            'data' => ['paymentLinkId' => 'link-abc'],
        ]);

        $result = $this->manager()->getOrCreate($this->order(), self::RETURN_URL, self::CANCEL_URL);

        $this->assertSame(PaymentLinkResult::UNKNOWN, $result->getState());
        $this->assertSame(PaymentLinkManager::LAST_MISSING_LINK, end($this->saved)->getLastResult());
        $this->assertSame(Transaction::STATUS_PENDING, end($this->saved)->getStatus());
    }

    public function testMissingPaymentLinkIdIsUnknown(): void
    {
        $this->repository->method('getLatestByOrderId')->willReturn(null);
        $this->client->method('createPaymentLink')->willReturn([
            'code' => '00',
            'data' => ['checkoutUrl' => 'https://pay.payos.vn/web/abc'],
        ]);

        $result = $this->manager()->getOrCreate($this->order(), self::RETURN_URL, self::CANCEL_URL);

        $this->assertSame(PaymentLinkResult::UNKNOWN, $result->getState());
        $this->assertSame(PaymentLinkManager::LAST_MISSING_LINK, end($this->saved)->getLastResult());
    }

    public function testLinkCreatedButPersistenceFailsIsReportedAsError(): void
    {
        $this->repository->method('getLatestByOrderId')->willReturn(null);
        $this->client->method('createPaymentLink')->willReturn([
            'code' => '00',
            'data' => [
                'checkoutUrl' => 'https://pay.payos.vn/web/abc',
                'paymentLinkId' => 'link-abc',
            ],
        ]);

        $calls = 0;
        $this->repository = $this->createMock(TransactionRepository::class);
        $this->repository->method('getLatestByOrderId')->willReturn(null);
        $this->repository->method('getMaxAttemptForOrder')->willReturnCallback(
            fn(): int => $this->maxAttempt
        );
        $this->repository->method('save')->willReturnCallback(
            function (Transaction $transaction) use (&$calls): Transaction {
                $calls++;
                if ($calls === 1) {
                    return $transaction;
                }
                throw new CouldNotSaveException(__('db down'));
            }
        );

        $result = $this->manager()->getOrCreate($this->order(), self::RETURN_URL, self::CANCEL_URL);

        $this->assertSame(PaymentLinkResult::ERROR, $result->getState());
        $this->assertFalse($result->isRedirect());
        $this->assertSame(3, $calls, 'pre-save + failed update + best-effort record');
    }

    public function testReusesExistingLinkWithoutCallingApi(): void
    {
        $this->repository->method('getLatestByOrderId')->willReturn($this->existingTransaction([
            'transaction_id' => 1,
            'order_id' => 1,
            'order_code' => 101,
            'amount' => 100000,
            'currency' => 'VND',
            'status' => Transaction::STATUS_PENDING,
            'checkout_url' => 'https://pay.payos.vn/web/existing',
            'payment_link_id' => 'link-existing',
            'attempt' => 1,
        ]));
        $this->client->expects($this->never())->method('createPaymentLink');
        $this->repository->expects($this->never())->method('save');

        $result = $this->manager()->getOrCreate($this->order(), self::RETURN_URL, self::CANCEL_URL);

        $this->assertSame(PaymentLinkResult::REUSED, $result->getState());
        $this->assertSame('https://pay.payos.vn/web/existing', $result->getCheckoutUrl());
    }

    public function testUnknownOutcomeIsNotRetried(): void
    {
        $this->repository->method('getLatestByOrderId')->willReturn($this->existingTransaction([
            'transaction_id' => 1,
            'order_id' => 1,
            'order_code' => 101,
            'amount' => 100000,
            'currency' => 'VND',
            'status' => Transaction::STATUS_PENDING,
            'attempt' => 1,
            'last_result' => PaymentLinkManager::LAST_TIMEOUT,
        ]));
        $this->client->expects($this->never())->method('createPaymentLink');
        $this->repository->expects($this->never())->method('save');

        $result = $this->manager()->getOrCreate($this->order(), self::RETURN_URL, self::CANCEL_URL);

        $this->assertSame(PaymentLinkResult::UNKNOWN, $result->getState());
    }

    public function testFinalFailureAllowsNextAttempt(): void
    {
        $this->repository->method('getLatestByOrderId')->willReturn($this->existingTransaction([
            'transaction_id' => 1,
            'order_id' => 1,
            'order_code' => 101,
            'amount' => 100000,
            'currency' => 'VND',
            'status' => Transaction::STATUS_FAILED,
            'attempt' => 1,
            'last_result' => PaymentLinkManager::LAST_RATE_LIMITED,
        ]));
        $this->maxAttempt = 1;
        $this->client->method('createPaymentLink')->willReturn([
            'code' => '00',
            'data' => [
                'checkoutUrl' => 'https://pay.payos.vn/web/new',
                'paymentLinkId' => 'link-new',
            ],
        ]);

        $pending = [];
        $this->payloadBuilder = $this->createMock(PayloadBuilder::class);
        $this->payloadBuilder->method('buildSigned')->willReturnCallback(
            static function ($order, int $orderCode, int $amount) use (&$pending): array {
                $pending[] = $orderCode;
                return ['orderCode' => $orderCode, 'amount' => $amount];
            }
        );

        $result = $this->manager()->getOrCreate($this->order(), self::RETURN_URL, self::CANCEL_URL);

        $this->assertSame(PaymentLinkResult::CREATED, $result->getState());
        $this->assertSame([102], $pending);
        $this->assertSame(2, $this->saved[0]->getAttempt());
        $this->assertSame(102, $this->saved[0]->getOrderCode());
    }

    public function testPaidTransactionShortCircuits(): void
    {
        $this->repository->method('getLatestByOrderId')->willReturn($this->existingTransaction([
            'transaction_id' => 1,
            'order_id' => 1,
            'order_code' => 101,
            'amount' => 100000,
            'currency' => 'VND',
            'status' => Transaction::STATUS_PAID,
            'attempt' => 1,
        ]));
        $this->client->expects($this->never())->method('createPaymentLink');

        $result = $this->manager()->getOrCreate($this->order(), self::RETURN_URL, self::CANCEL_URL);

        $this->assertSame(PaymentLinkResult::PAID, $result->getState());
        $this->assertTrue($result->isPaid());
    }

    public function testLockBusyDoesNotTouchRepositoryOrApi(): void
    {
        $this->lockManager = $this->createMock(LockManagerInterface::class);
        $this->lockManager->method('lock')->willReturn(false);
        $this->repository->expects($this->never())->method('getLatestByOrderId');
        $this->client->expects($this->never())->method('createPaymentLink');

        $result = $this->manager()->getOrCreate($this->order(), self::RETURN_URL, self::CANCEL_URL);

        $this->assertSame(PaymentLinkResult::BUSY, $result->getState());
    }

    public function testNonPayosOrderIsRejected(): void
    {
        $this->client->expects($this->never())->method('createPaymentLink');

        $result = $this->manager()->getOrCreate($this->order(Order::STATE_PENDING_PAYMENT, 'checkmo'), self::RETURN_URL, self::CANCEL_URL);

        $this->assertSame(PaymentLinkResult::NOT_PAYOS, $result->getState());
    }

    public function testOrderStateNotPayableIsRejected(): void
    {
        $this->client->expects($this->never())->method('createPaymentLink');

        $result = $this->manager()->getOrCreate($this->order(Order::STATE_PROCESSING), self::RETURN_URL, self::CANCEL_URL);

        $this->assertSame(PaymentLinkResult::INVALID_ORDER, $result->getState());
    }
}
