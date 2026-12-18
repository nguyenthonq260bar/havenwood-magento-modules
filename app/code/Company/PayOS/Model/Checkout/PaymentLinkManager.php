<?php
/**
 * Tạo / tái sử dụng payOS payment link cho một Magento order.
 *
 * Nguyên tắc:
 *  - Amount/description/orderCode luôn lấy từ Magento order + resolver nội bộ;
 *    không nhận bất kỳ tham số tài chính nào từ request của khách.
 *  - Persist transaction (PENDING) TRƯỚC khi gọi API để giữ chỗ orderCode.
 *  - Không retry POST tạo link khi timeout/5xx/invalid response vì không biết
 *    payOS đã tạo link hay chưa; các lỗi dứt điểm (401/429/4xx) mới cho attempt mới.
 *  - Không tạo invoice, không đổi state order; xác nhận thanh toán vẫn do webhook.
 */
declare(strict_types=1);

namespace Company\PayOS\Model\Checkout;

use Company\PayOS\Model\Api\Client;
use Company\PayOS\Model\Api\Exception\ApiException;
use Company\PayOS\Model\Api\Exception\InvalidPayloadException;
use Company\PayOS\Model\Api\Exception\TransportException;
use Company\PayOS\Model\Api\PayloadBuilder;
use Company\PayOS\Model\OrderCode\InvalidOrderCodeException;
use Company\PayOS\Model\OrderCode\OrderCodeResolver;
use Company\PayOS\Model\Transaction;
use Company\PayOS\Model\TransactionFactory;
use Company\PayOS\Model\TransactionRepository;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Model\Order;
use Psr\Log\LoggerInterface;

class PaymentLinkManager
{
    public const PAYOS_METHOD_CODE = 'payos';

    /** last_result codes do bước create-link ghi lại. */
    public const LAST_CREATE_STARTED = 'create_started';
    public const LAST_LINK_CREATED = 'link_created';
    public const LAST_LINK_NOT_PERSISTED = 'link_not_persisted';
    public const LAST_CREDENTIALS_REJECTED = 'create_credentials_rejected';
    public const LAST_RATE_LIMITED = 'create_rate_limited';
    public const LAST_REJECTED = 'create_rejected';
    public const LAST_SERVER_ERROR = 'create_server_error';
    public const LAST_TIMEOUT = 'create_timeout';
    public const LAST_INVALID_RESPONSE = 'create_invalid_response';
    public const LAST_MISSING_LINK = 'create_missing_link';

    /** Không chắc payOS đã tạo link hay chưa → cấm tự retry. */
    public const UNKNOWN_RESULTS = [
        self::LAST_CREATE_STARTED,
        self::LAST_SERVER_ERROR,
        self::LAST_TIMEOUT,
        self::LAST_INVALID_RESPONSE,
        self::LAST_MISSING_LINK,
        self::LAST_LINK_NOT_PERSISTED,
    ];

    /** Lỗi dứt điểm, chắc chắn không có link → được tạo attempt mới. */
    public const RETRYABLE_RESULTS = [
        self::LAST_CREDENTIALS_REJECTED,
        self::LAST_RATE_LIMITED,
        self::LAST_REJECTED,
    ];

    private const LOCK_TIMEOUT_SECONDS = 10;

    private PayloadBuilder $payloadBuilder;

    private VndAmountResolver $vndAmountResolver;

    private Client $client;

    private TransactionRepository $transactionRepository;

    private TransactionFactory $transactionFactory;

    private OrderCodeResolver $orderCodeResolver;

    private LockManagerInterface $lockManager;

    private LoggerInterface $logger;

    public function __construct(
        PayloadBuilder $payloadBuilder,
        VndAmountResolver $vndAmountResolver,
        Client $client,
        TransactionRepository $transactionRepository,
        TransactionFactory $transactionFactory,
        OrderCodeResolver $orderCodeResolver,
        LockManagerInterface $lockManager,
        LoggerInterface $logger
    ) {
        $this->payloadBuilder = $payloadBuilder;
        $this->vndAmountResolver = $vndAmountResolver;
        $this->client = $client;
        $this->transactionRepository = $transactionRepository;
        $this->transactionFactory = $transactionFactory;
        $this->orderCodeResolver = $orderCodeResolver;
        $this->lockManager = $lockManager;
        $this->logger = $logger;
    }

    public function getOrCreate(OrderInterface $order, string $returnUrl, string $cancelUrl): PaymentLinkResult
    {
        $validation = $this->validateOrder($order);
        if ($validation !== null) {
            return $validation;
        }

        $orderId = (int)$order->getEntityId();
        $lockName = 'payos_link_create_' . $orderId;

        if (!$this->lockManager->lock($lockName, self::LOCK_TIMEOUT_SECONDS)) {
            $this->logger->warning('payOS create link: another request is processing', ['order_id' => $orderId]);

            return new PaymentLinkResult(
                PaymentLinkResult::BUSY,
                (string)__('A payment link request is already being processed. Please wait a moment.')
            );
        }

        try {
            return $this->createOrReuse($order, $returnUrl, $cancelUrl);
        } finally {
            $this->lockManager->unlock($lockName);
        }
    }

    private function validateOrder(OrderInterface $order): ?PaymentLinkResult
    {
        if ((int)$order->getEntityId() < 1) {
            return new PaymentLinkResult(PaymentLinkResult::INVALID_ORDER, (string)__('The order is not valid.'));
        }

        $payment = $order->getPayment();
        if ($payment === null || (string)$payment->getMethod() !== self::PAYOS_METHOD_CODE) {
            return new PaymentLinkResult(
                PaymentLinkResult::NOT_PAYOS,
                (string)__('The order does not use the payOS payment method.')
            );
        }

        $allowedStates = [Order::STATE_NEW, Order::STATE_PENDING_PAYMENT];
        if (!in_array((string)$order->getState(), $allowedStates, true)) {
            return new PaymentLinkResult(
                PaymentLinkResult::INVALID_ORDER,
                (string)__('The order is not in a payable state.')
            );
        }

        if ((float)$payment->getAmountPaid() > 0 || (float)$order->getTotalInvoiced() > 0) {
            return new PaymentLinkResult(
                PaymentLinkResult::INVALID_ORDER,
                (string)__('The order is already marked as paid or already has an invoice.')
            );
        }

        if ($order instanceof Order && $order->hasInvoices()) {
            return new PaymentLinkResult(
                PaymentLinkResult::INVALID_ORDER,
                (string)__('The order already has an invoice, so a new payment link cannot be created.')
            );
        }

        return null;
    }

    private function createOrReuse(OrderInterface $order, string $returnUrl, string $cancelUrl): PaymentLinkResult
    {
        $orderId = (int)$order->getEntityId();
        $latest = $this->transactionRepository->getLatestByOrderId($orderId);

        if ($latest !== null) {
            $status = strtoupper((string)$latest->getStatus());

            if ($status === Transaction::STATUS_PAID) {
                return new PaymentLinkResult(
                    PaymentLinkResult::PAID,
                    (string)__('The order has already been paid.'),
                    null,
                    $latest
                );
            }

            $checkoutUrl = trim((string)$latest->getCheckoutUrl());
            if (in_array($status, [Transaction::STATUS_PENDING, Transaction::STATUS_PROCESSING], true)
                && $checkoutUrl !== ''
            ) {
                return new PaymentLinkResult(
                    PaymentLinkResult::REUSED,
                    (string)__('A payment link was already created earlier.'),
                    $checkoutUrl,
                    $latest
                );
            }

            if ($status === Transaction::STATUS_CANCELLED) {
                // Link đã bị huỷ: được phép tạo attempt mới.
            } elseif ($checkoutUrl === '' && $this->isUnknownResult((string)$latest->getLastResult())) {
                $this->logger->warning('payOS create link: previous attempt has unknown outcome, not retrying', [
                    'order_id' => $orderId,
                    'order_code' => (int)$latest->getOrderCode(),
                    'last_result' => (string)$latest->getLastResult(),
                ]);

                return new PaymentLinkResult(
                    PaymentLinkResult::UNKNOWN,
                    (string)__(
                        'We could not determine the result of the payment link creation. '
                        . 'Please do not pay again immediately; the store will check and contact you.'
                    ),
                    null,
                    $latest
                );
            }
        }

        try {
            $attempt = $this->orderCodeResolver->nextAttempt(
                $this->transactionRepository->getMaxAttemptForOrder($orderId)
            );
            $orderCode = $this->orderCodeResolver->resolve($orderId, $attempt);
        } catch (InvalidOrderCodeException $e) {
            $this->logger->error('payOS create link: cannot allocate orderCode - ' . $e->getMessage(), [
                'order_id' => $orderId,
            ]);

            return new PaymentLinkResult(
                PaymentLinkResult::ERROR,
                (string)__('Unable to create a transaction code for this order.')
            );
        }

        try {
            $vndAmount = $this->vndAmountResolver->resolve($order);
            $payload = $this->payloadBuilder->buildSigned(
                $order,
                $orderCode,
                $vndAmount->getAmount(),
                $cancelUrl,
                $returnUrl
            );
        } catch (InvalidPayloadException $e) {
            $this->logger->warning('payOS create link: invalid payload - ' . $e->getMessage(), [
                'order_id' => $orderId,
                'order_code' => $orderCode,
            ]);

            return new PaymentLinkResult(
                PaymentLinkResult::INVALID_ORDER,
                (string)__('The order is not eligible for payment through payOS.')
            );
        }

        $transaction = $this->transactionFactory->create();
        $transaction->setData([
            'order_id' => $orderId,
            'order_increment_id' => (string)$order->getIncrementId(),
            'order_code' => $orderCode,
            'amount' => (int)$payload['amount'],
            'currency' => VndAmountResolver::VND,
            'vnd_rate' => $vndAmount->getRate(),
            'status' => Transaction::STATUS_PENDING,
            'attempt' => $attempt,
            'last_result' => self::LAST_CREATE_STARTED,
            'last_result_at' => $this->nowUtc(),
        ]);

        try {
            $this->transactionRepository->save($transaction);
        } catch (CouldNotSaveException $e) {
            $this->logger->error('payOS create link: cannot persist transaction before API call', [
                'order_id' => $orderId,
                'order_code' => $orderCode,
            ]);

            return new PaymentLinkResult(
                PaymentLinkResult::ERROR,
                (string)__('Unable to start the payment transaction. Please try again later.')
            );
        }

        try {
            $response = $this->client->createPaymentLink($payload);
        } catch (TransportException $e) {
            return $this->recordFailure(
                $transaction,
                Transaction::STATUS_PENDING,
                self::LAST_TIMEOUT,
                PaymentLinkResult::UNKNOWN,
                __('No response from payOS. Please wait for confirmation and do not pay again immediately.')
            );
        } catch (ApiException $e) {
            return $this->recordApiException($transaction, $e);
        }

        $link = $this->extractLink($response);
        if ($link === null) {
            return $this->recordFailure(
                $transaction,
                Transaction::STATUS_PENDING,
                self::LAST_MISSING_LINK,
                PaymentLinkResult::UNKNOWN,
                __('The payOS response is incomplete. Please wait for confirmation from the store.')
            );
        }

        $transaction->setPaymentLinkId($link['payment_link_id']);
        $transaction->setCheckoutUrl($link['checkout_url']);
        $transaction->setLastResult(self::LAST_LINK_CREATED);
        $transaction->setLastResultAt($this->nowUtc());

        try {
            $this->transactionRepository->save($transaction);
        } catch (CouldNotSaveException $e) {
            // API đã tạo link nhưng DB không lưu được: tuyệt đối không retry tự động.
            $this->logger->error('payOS create link: link created but transaction could not be persisted', [
                'order_id' => (int)$transaction->getOrderId(),
                'order_code' => (int)$transaction->getOrderCode(),
            ]);
            $this->recordResultBestEffort($transaction, self::LAST_LINK_NOT_PERSISTED);

            return new PaymentLinkResult(
                PaymentLinkResult::ERROR,
                (string)__(
                    'Unable to save the payment information. Please do not pay again; '
                    . 'the store will check the transaction and contact you.'
                ),
                null,
                $transaction
            );
        }

        return new PaymentLinkResult(
            PaymentLinkResult::CREATED,
            (string)__('Payment link created.'),
            $link['checkout_url'],
            $transaction
        );
    }

    private function recordApiException(Transaction $transaction, ApiException $e): PaymentLinkResult
    {
        $httpStatus = $e->getHttpStatus();

        if ($httpStatus === 401) {
            return $this->recordFailure(
                $transaction,
                Transaction::STATUS_FAILED,
                self::LAST_CREDENTIALS_REJECTED,
                PaymentLinkResult::FAILED,
                __('The payOS payment configuration is incomplete. Please contact the store.')
            );
        }

        if ($httpStatus === 429) {
            return $this->recordFailure(
                $transaction,
                Transaction::STATUS_FAILED,
                self::LAST_RATE_LIMITED,
                PaymentLinkResult::FAILED,
                __('The store is receiving too many payment requests. Please try again in a few minutes.')
            );
        }

        if ($httpStatus >= 500) {
            return $this->recordFailure(
                $transaction,
                Transaction::STATUS_PENDING,
                self::LAST_SERVER_ERROR,
                PaymentLinkResult::UNKNOWN,
                __('payOS is experiencing an issue. Please wait for confirmation and do not pay again immediately.')
            );
        }

        if ($httpStatus === 0) {
            return $this->recordFailure(
                $transaction,
                Transaction::STATUS_PENDING,
                self::LAST_INVALID_RESPONSE,
                PaymentLinkResult::UNKNOWN,
                __('The payOS response is invalid. Please wait for confirmation from the store.')
            );
        }

        return $this->recordFailure(
            $transaction,
            Transaction::STATUS_FAILED,
            self::LAST_REJECTED,
            PaymentLinkResult::FAILED,
            __('payOS rejected the payment link request. Please try again or choose another method.')
        );
    }

    private function recordFailure(
        Transaction $transaction,
        string $status,
        string $resultCode,
        string $state,
        \Magento\Framework\Phrase $message
    ): PaymentLinkResult {
        $this->logger->warning('payOS create link failed', [
            'order_id' => (int)$transaction->getOrderId(),
            'order_code' => (int)$transaction->getOrderCode(),
            'result' => $resultCode,
        ]);

        $transaction->setStatus($status);
        $transaction->setLastResult($resultCode);
        $transaction->setLastResultAt($this->nowUtc());
        $this->recordResultBestEffort($transaction, $resultCode);

        return new PaymentLinkResult($state, (string)$message, null, $transaction);
    }

    private function recordResultBestEffort(Transaction $transaction, string $resultCode): void
    {
        try {
            $transaction->setLastResult($resultCode);
            $transaction->setLastResultAt($this->nowUtc());
            $this->transactionRepository->save($transaction);
        } catch (\Throwable $e) {
            $this->logger->error('payOS create link: cannot persist result', [
                'order_id' => (int)$transaction->getOrderId(),
                'order_code' => (int)$transaction->getOrderCode(),
                'result' => $resultCode,
            ]);
        }
    }

    /**
     * @param array<string, mixed> $response
     * @return array{checkout_url:string, payment_link_id:string}|null
     */
    private function extractLink(array $response): ?array
    {
        $data = $response['data'] ?? null;
        if (!is_array($data)) {
            return null;
        }

        $checkoutUrl = $data['checkoutUrl'] ?? null;
        $paymentLinkId = $data['paymentLinkId'] ?? null;

        if (!is_string($checkoutUrl) || !is_string($paymentLinkId)) {
            return null;
        }

        $checkoutUrl = trim($checkoutUrl);
        $paymentLinkId = trim($paymentLinkId);
        if ($checkoutUrl === '' || $paymentLinkId === '') {
            return null;
        }

        if (filter_var($checkoutUrl, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        $scheme = strtolower((string)parse_url($checkoutUrl, PHP_URL_SCHEME));
        if (!in_array($scheme, ['http', 'https'], true)) {
            return null;
        }

        return ['checkout_url' => $checkoutUrl, 'payment_link_id' => $paymentLinkId];
    }

    private function isUnknownResult(string $lastResult): bool
    {
        return in_array($lastResult, self::UNKNOWN_RESULTS, true)
            || ($lastResult !== '' && !in_array($lastResult, self::RETRYABLE_RESULTS, true));
    }

    private function nowUtc(): string
    {
        return gmdate('Y-m-d H:i:s');
    }
}
