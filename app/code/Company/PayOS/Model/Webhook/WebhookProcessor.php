<?php
/**
 * Xử lý webhook payOS (không HTTP, không controller).
 *
 * Luồng tách biệt:
 *  1. PayloadValidator  — kiểm tra cấu trúc
 *  2. Signature         — xác minh chữ ký (không xử lý nếu sai)
 *  3. PaymentStatusEvaluator — quyết định "đã thanh toán" (giả định, xem class đó)
 *  4. TransactionRepository  — lookup transaction theo orderCode, có row lock
 *  5. Magento native     — Payment::registerCaptureNotification() + OrderRepository::save()
 *
 * Idempotency: DB transaction + SELECT ... FOR UPDATE trên dòng transaction,
 * guard status = paid, unique constraint order_code, và chính Magento chặn
 * invoice trùng qua transaction_id (getInvoiceForTransactionId()).
 */
declare(strict_types=1);

namespace Company\PayOS\Model\Webhook;

use Company\PayOS\Model\Api\Signature;
use Company\PayOS\Model\Checkout\VndAmountResolver;
use Company\PayOS\Model\Transaction;
use Company\PayOS\Model\TransactionRepository;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Sales\Api\OrderRepositoryInterface;
use Psr\Log\LoggerInterface;

class WebhookProcessor
{
    public const PAYOS_METHOD_CODE = 'payos';

    private const DOCUMENTS_NONE = 'none';
    private const DOCUMENTS_OWN = 'own';
    private const DOCUMENTS_CONFLICT = 'conflict';
    private const DOCUMENTS_UNKNOWN = 'unknown';

    private Signature $signature;

    private PayloadValidator $payloadValidator;

    private PaymentStatusEvaluator $statusEvaluator;

    private TransactionRepository $transactionRepository;

    private OrderRepositoryInterface $orderRepository;

    private ResourceConnection $resourceConnection;

    private LoggerInterface $logger;

    public function __construct(
        Signature $signature,
        PayloadValidator $payloadValidator,
        PaymentStatusEvaluator $statusEvaluator,
        TransactionRepository $transactionRepository,
        OrderRepositoryInterface $orderRepository,
        ResourceConnection $resourceConnection,
        LoggerInterface $logger
    ) {
        $this->signature = $signature;
        $this->payloadValidator = $payloadValidator;
        $this->statusEvaluator = $statusEvaluator;
        $this->transactionRepository = $transactionRepository;
        $this->orderRepository = $orderRepository;
        $this->resourceConnection = $resourceConnection;
        $this->logger = $logger;
    }

    public function process(array $payload): WebhookResult
    {
        /* ---------- 1. Payload validation ---------- */
        try {
            $normalized = $this->payloadValidator->validate($payload);
        } catch (InvalidWebhookPayloadException $e) {
            $this->logger->warning('payOS webhook: invalid payload - ' . $e->getMessage());

            return new WebhookResult(WebhookResult::INVALID_PAYLOAD, $e->getMessage());
        }

        $orderCode = $normalized['orderCode'];

        /* ---------- 2. Signature verification ---------- */
        if (!$this->signature->hasChecksumKey()) {
            $this->logger->error(
                'payOS webhook: checksum key is not configured (or cannot be decrypted); webhook rejected',
                ['order_code' => $orderCode]
            );

            return new WebhookResult(
                WebhookResult::INVALID_SIGNATURE,
                'Webhook signature verification is not configured.',
                $orderCode
            );
        }

        if (!$this->signature->verifyWebhook($payload, $normalized['signature'])) {
            $this->logger->warning('payOS webhook: invalid signature', ['order_code' => $orderCode]);

            return new WebhookResult(
                WebhookResult::INVALID_SIGNATURE,
                'Webhook signature verification failed.',
                $orderCode
            );
        }

        /* ---------- 3. Payment status evaluation ---------- */
        if ($this->statusEvaluator->evaluate($payload) !== PaymentStatusEvaluator::PAID) {
            $this->logger->warning('payOS webhook: unsupported payment status', [
                'order_code' => $orderCode,
                'code' => $normalized['code'],
                'data_code' => $normalized['dataCode'],
            ]);

            return new WebhookResult(
                WebhookResult::UNSUPPORTED_STATUS,
                'Webhook payment status is not supported (unverified payOS enum).',
                $orderCode
            );
        }

        /* ---------- 4. Transaction lookup + row lock ---------- */
        $connection = $this->resourceConnection->getConnection();
        $connection->beginTransaction();
        $transaction = null;

        try {
            $transaction = $this->transactionRepository->getByOrderCodeForUpdate($orderCode);
            if ($transaction === null) {
                $connection->commit();
                $this->logger->warning('payOS webhook: transaction not found', ['order_code' => $orderCode]);

                return new WebhookResult(
                    WebhookResult::TRANSACTION_NOT_FOUND,
                    'No local payOS transaction for this orderCode.',
                    $orderCode
                );
            }

            $result = $this->processLocked($transaction, $normalized);
            $connection->commit();

            return $result;
        } catch (\Throwable $e) {
            $connection->rollBack();
            $this->logger->error('payOS webhook: processing error - ' . $e->getMessage(), [
                'order_code' => $orderCode,
            ]);

            if ($transaction instanceof Transaction) {
                // Ghi nhận để Admin đối soát (sau rollback, ngoài transaction chính).
                $this->recordResult($transaction, WebhookResult::PROCESSING_ERROR);
            }

            return new WebhookResult(
                WebhookResult::PROCESSING_ERROR,
                'Failed to process webhook: ' . $e->getMessage(),
                $orderCode
            );
        }
    }

    /**
     * Chạy trong DB transaction, transaction row đã bị lock (FOR UPDATE).
     *
     * @param array<string, mixed> $normalized
     */
    private function processLocked(Transaction $transaction, array $normalized): WebhookResult
    {
        $orderCode = (int)$transaction->getOrderCode();
        $orderId = $transaction->getOrderId() !== null ? (int)$transaction->getOrderId() : null;

        /* ---------- 5a. Idempotency: đã xử lý ---------- */
        if ($transaction->getStatus() === Transaction::STATUS_PAID) {
            $this->logger->info('payOS webhook: duplicate (transaction already paid)', ['order_code' => $orderCode]);

            return $this->withResult($transaction, WebhookResult::DUPLICATE, 'Transaction already marked as paid.');
        }

        /* ---------- 5b. Đối chiếu dữ liệu đã lưu ---------- */
        $storedLinkId = strtoupper(trim((string)$transaction->getPaymentLinkId()));
        if ($storedLinkId !== '' && !hash_equals($storedLinkId, strtoupper($normalized['paymentLinkId']))) {
            $this->logger->warning('payOS webhook: paymentLinkId mismatch', ['order_code' => $orderCode]);

            return $this->withResult(
                $transaction,
                WebhookResult::PAYMENT_LINK_MISMATCH,
                'paymentLinkId does not match the stored transaction.'
            );
        }

        if ((int)$transaction->getAmount() !== $normalized['amount']) {
            $this->logger->warning('payOS webhook: amount differs from transaction amount', [
                'order_code' => $orderCode,
                'expected' => (int)$transaction->getAmount(),
                'received' => $normalized['amount'],
            ]);

            return $this->withResult(
                $transaction,
                WebhookResult::TRANSACTION_AMOUNT_MISMATCH,
                sprintf(
                    'Webhook amount (%d) differs from transaction amount (%d).',
                    $normalized['amount'],
                    (int)$transaction->getAmount()
                )
            );
        }

        if (strtoupper(trim((string)$transaction->getCurrency())) !== $normalized['currency']) {
            return $this->withResult(
                $transaction,
                WebhookResult::CURRENCY_MISMATCH,
                sprintf(
                    'Webhook currency (%s) differs from transaction currency (%s).',
                    $normalized['currency'],
                    (string)$transaction->getCurrency()
                )
            );
        }

        if (!in_array($transaction->getStatus(), [Transaction::STATUS_PENDING, Transaction::STATUS_PROCESSING], true)) {
            $this->logger->warning('payOS webhook: transaction state not allowed', [
                'order_code' => $orderCode,
                'status' => (string)$transaction->getStatus(),
            ]);

            return $this->withResult(
                $transaction,
                WebhookResult::TRANSACTION_STATE_NOT_ALLOWED,
                sprintf('Transaction status "%s" does not allow payment processing.', (string)$transaction->getStatus())
            );
        }

        /* ---------- 5c. Order link ---------- */
        if ($orderId === null) {
            // FK ON DELETE SET NULL: order gốc đã bị xoá. Không tự ghép, không tự invoice.
            $this->logger->error(
                'payOS webhook: transaction has no order_id (order deleted?) — manual admin action required',
                ['order_code' => $orderCode, 'payment_link_id' => $normalized['paymentLinkId']]
            );

            return $this->withResult(
                $transaction,
                WebhookResult::ORDER_ID_MISSING,
                'Transaction is not linked to a Magento order (order_id is NULL). Manual review required.'
            );
        }

        try {
            $order = $this->orderRepository->get($orderId);
        } catch (NoSuchEntityException $e) {
            $this->logger->error('payOS webhook: order not found', ['order_code' => $orderCode, 'order_id' => $orderId]);

            return $this->withResult(
                $transaction,
                WebhookResult::ORDER_NOT_FOUND,
                sprintf('Magento order %d not found.', $orderId)
            );
        }

        $payment = $order->getPayment();
        if ($payment === null || $payment->getMethod() !== self::PAYOS_METHOD_CODE) {
            return $this->withResult(
                $transaction,
                WebhookResult::ORDER_METHOD_MISMATCH,
                'Order payment method is not payos.'
            );
        }

        /* ---------- 5d. Invoice/capture đã tồn tại ----------
         * KHÔNG dùng hasInvoices() để kết luận thành công: phải xác định invoice đó
         * có thuộc chính giao dịch payOS này hay không (qua transaction_id/capture txn).
         */
        $transactionId = $this->buildTransactionId($normalized['reference'], $orderCode);
        $documentsDecision = $this->evaluateExistingDocuments($order, $orderId, $transactionId);

        if ($documentsDecision === self::DOCUMENTS_OWN) {
            $transaction->setStatus(Transaction::STATUS_PAID);
            $transaction->setPaymentLinkId($normalized['paymentLinkId']);
            $transaction->setLastResult(WebhookResult::ORDER_ALREADY_INVOICED);
            $transaction->setLastResultAt($this->nowUtc());
            $this->transactionRepository->save($transaction);

            $this->logger->info('payOS webhook: invoice/capture already created by this payOS transaction', [
                'order_code' => $orderCode,
                'order_id' => $orderId,
                'transaction_id' => $transactionId,
            ]);

            return new WebhookResult(
                WebhookResult::ORDER_ALREADY_INVOICED,
                'Order already has invoice/capture created by this payOS transaction.',
                $orderCode,
                $orderId
            );
        }

        if ($documentsDecision !== self::DOCUMENTS_NONE) {
            $code = $documentsDecision === self::DOCUMENTS_CONFLICT
                ? WebhookResult::INVOICE_CONFLICT
                : WebhookResult::NEEDS_REVIEW;

            $this->logger->error('payOS webhook: existing invoice/capture cannot be attributed to this payOS transaction — reconciliation required', [
                'order_code' => $orderCode,
                'order_id' => $orderId,
                'transaction_id' => $transactionId,
                'decision' => $documentsDecision,
            ]);

            return $this->withResult(
                $transaction,
                $code,
                'Order has existing invoice/capture that does not belong to this payOS transaction; manual review required.'
            );
        }

        /* ---------- 5e. Currency + amount phải khớp số tiền còn phải trả ---------- */
        // payOS luôn thanh toán bằng VND; transaction lưu amount VND + vnd_rate đã dùng
        // để quy đổi từ currency của order (có thể là USD).
        $transactionCurrency = strtoupper((string)$transaction->getCurrency());
        if ($transactionCurrency !== $normalized['currency']) {
            return new WebhookResult(
                WebhookResult::CURRENCY_MISMATCH,
                sprintf(
                    'Transaction currency (%s) does not match webhook currency (%s).',
                    $transactionCurrency,
                    $normalized['currency']
                ),
                $orderCode,
                $orderId
            );
        }

        $orderCurrency = strtoupper((string)$order->getOrderCurrencyCode());
        $vndRate = (float)$transaction->getVndRate();
        if ($orderCurrency === VndAmountResolver::VND) {
            $expectedVnd = (int)$order->getBaseTotalDue();
        } elseif ($vndRate > 0) {
            $expectedVnd = (int)round((float)$order->getBaseTotalDue() * $vndRate);
        } else {
            $this->logger->error('payOS webhook: transaction has no vnd_rate for non-VND order', [
                'order_code' => $orderCode,
                'order_id' => $orderId,
                'order_currency' => $orderCurrency,
            ]);

            return $this->withResult(
                $transaction,
                WebhookResult::NEEDS_REVIEW,
                'Transaction has no vnd_rate for a non-VND order; manual review required.'
            );
        }

        if ($normalized['amount'] !== $expectedVnd) {
            // Missing hoặc thừa tiền: KHÔNG invoice, để Admin xử lý.
            $this->logger->error('payOS webhook: paid amount does not match expected VND amount', [
                'order_code' => $orderCode,
                'order_id' => $orderId,
                'paid' => $normalized['amount'],
                'expected_vnd' => $expectedVnd,
                'order_currency' => $orderCurrency,
                'vnd_rate' => $vndRate,
            ]);

            return $this->withResult(
                $transaction,
                WebhookResult::ORDER_AMOUNT_MISMATCH,
                sprintf(
                    'Paid amount (%d VND) does not match expected amount (%d VND); invoice was NOT created.',
                    $normalized['amount'],
                    $expectedVnd
                )
            );
        }

        /* ---------- 5f. Magento native capture ---------- */
        // Transaction id ổn định giữa các lần webhook gửi lại, để Magento chặn invoice trùng
        // (getInvoiceForTransactionId() trong Payment\Operations\RegisterCaptureNotificationOperation).
        $payment->setTransactionId($transactionId);
        // Capture theo base currency của order (VD USD), KHÔNG phải VND đã trả cho payOS.
        $payment->registerCaptureNotification((float)$order->getBaseTotalDue(), true);
        $this->orderRepository->save($order);

        $transaction->setStatus(Transaction::STATUS_PAID);
        $transaction->setPaymentLinkId($normalized['paymentLinkId']);
        $transaction->setLastResult(WebhookResult::PAID);
        $transaction->setLastResultAt($this->nowUtc());
        $this->transactionRepository->save($transaction);

        $this->logger->info('payOS webhook: payment captured', [
            'order_code' => $orderCode,
            'order_id' => $orderId,
        ]);

        return new WebhookResult(
            WebhookResult::PAID,
            'Payment captured and order updated.',
            $orderCode,
            $orderId
        );
    }

    /**
     * Trả WebhookResult + ghi nhận kết quả đối soát lên transaction (không đổi status).
     */
    private function withResult(Transaction $transaction, string $code, string $message): WebhookResult
    {
        $this->recordResult($transaction, $code);

        return new WebhookResult(
            $code,
            $message,
            (int)$transaction->getOrderCode(),
            $transaction->getOrderId() !== null ? (int)$transaction->getOrderId() : null
        );
    }

    /**
     * Lưu last_result/last_result_at để Admin đối soát. Không thay đổi status.
     */
    private function recordResult(Transaction $transaction, string $code): void
    {
        try {
            $transaction->setLastResult($code);
            $transaction->setLastResultAt($this->nowUtc());
            $this->transactionRepository->save($transaction);
        } catch (\Throwable $e) {
            $this->logger->error('payOS webhook: cannot persist reconciliation result - ' . $e->getMessage(), [
                'order_code' => (int)$transaction->getOrderCode(),
            ]);
        }
    }

    private function nowUtc(): string
    {
        return gmdate('Y-m-d H:i:s');
    }

    private function buildTransactionId(string $reference, int $orderCode): string
    {
        $reference = trim($reference);

        return $reference !== '' && strlen($reference) <= 100
            ? $reference
            : 'PAYOS-' . $orderCode;
    }

    /**
     * Phân loại invoice/capture đã tồn tại của order:
     *  - NONE     : chưa có gì
     *  - OWN      : có invoice/capture thuộc chính transaction id của payOS này
     *  - CONFLICT : có invoice mang transaction_id khác (không phải của payOS này)
     *  - UNKNOWN  : có invoice/capture nhưng không đủ dữ liệu để kết luận
     */
    private function evaluateExistingDocuments(object $order, int $orderId, string $transactionId): string
    {
        $invoices = [];
        $collection = $order->getInvoiceCollection();
        if ($collection !== null) {
            $invoices = (array)$collection->getItems();
        }

        $captureTransactionIds = $this->getCaptureTransactionIds($orderId);

        if ($invoices === [] && $captureTransactionIds === []) {
            return self::DOCUMENTS_NONE;
        }

        if ($invoices === []) {
            // có capture transaction nhưng không có invoice -> bất thường, cần đối soát
            return self::DOCUMENTS_UNKNOWN;
        }

        $invoiceTransactionIds = [];
        $invoicesWithoutTransactionId = 0;
        foreach ($invoices as $invoice) {
            $invoiceTransactionId = trim((string)$invoice->getTransactionId());
            if ($invoiceTransactionId === '') {
                $invoicesWithoutTransactionId++;
                continue;
            }
            $invoiceTransactionIds[] = $invoiceTransactionId;
        }

        $hasOwnCapture = in_array($transactionId, $captureTransactionIds, true);

        // Có invoice không rõ transaction_id: chỉ kết luận OWN khi order chỉ có 1 invoice
        // và capture transaction đúng là của mình; còn lại phải đối soát.
        if ($invoicesWithoutTransactionId > 0) {
            if (count($invoices) === 1 && $hasOwnCapture) {
                return self::DOCUMENTS_OWN;
            }

            return self::DOCUMENTS_UNKNOWN;
        }

        $matching = array_filter(
            $invoiceTransactionIds,
            static fn(string $id): bool => hash_equals($transactionId, $id)
        );

        if (count($matching) === count($invoiceTransactionIds)) {
            return self::DOCUMENTS_OWN;
        }

        return self::DOCUMENTS_CONFLICT;
    }

    /**
     * @return string[]
     */
    private function getCaptureTransactionIds(int $orderId): array
    {
        $connection = $this->resourceConnection->getConnection();
        $ids = $connection->fetchCol(
            'SELECT txn_id FROM ' . $connection->getTableName('sales_payment_transaction')
            . ' WHERE order_id = ? AND txn_type = ?',
            [$orderId, 'capture']
        );

        if (!is_array($ids)) {
            return [];
        }

        return array_values(array_map(static fn($id): string => trim((string)$id), $ids));
    }
}
