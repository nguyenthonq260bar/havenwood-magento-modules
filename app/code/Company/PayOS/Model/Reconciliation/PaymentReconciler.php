<?php
/**
 * Đối soát payOS cho các transaction còn PENDING khi webhook không tới.
 *
 * Nguyên tắc an toàn:
 *  - Chỉ đọc: gọi GET /v2/payment-requests/{orderCode} qua Client hiện có.
 *  - Bắt buộc xác minh chữ ký của response bằng checksum key trước khi dùng dữ liệu.
 *  - Đối chiếu orderCode / paymentLinkId / amount với transaction trong Magento.
 *  - Chỉ khi PAID + dữ liệu khớp mới dựng payload webhook (đã ký lại) và đưa qua
 *    WebhookProcessor hiện tại → invoice/capture vẫn do đúng pipeline đó xử lý
 *    (idempotent, không tạo invoice trùng).
 *  - Lỗi API/chữ ký/số tiền: KHÔNG đổi status, chỉ ghi last_result + tăng attempts.
 *  - Backoff luỹ thừa theo reconcile_attempts, tối đa reconcile_max_attempts lần.
 */
declare(strict_types=1);

namespace Company\PayOS\Model\Reconciliation;

use Company\PayOS\Model\Api\Client;
use Company\PayOS\Model\Api\Exception\ApiException;
use Company\PayOS\Model\Api\Exception\InvalidSignatureDataException;
use Company\PayOS\Model\Api\Exception\TransportException;
use Company\PayOS\Model\Api\ResponseVerifier;
use Company\PayOS\Model\Api\Signature;
use Company\PayOS\Model\Config;
use Company\PayOS\Model\Transaction;
use Company\PayOS\Model\TransactionRepository;
use Company\PayOS\Model\Webhook\WebhookProcessor;
use Magento\Framework\Lock\LockManagerInterface;
use Psr\Log\LoggerInterface;

class PaymentReconciler
{
    /** Kết quả đối soát (ghi vào last_result). */
    public const RESULT_PAID = 'reconcile_paid';
    public const RESULT_API_ERROR = 'reconcile_api_error';
    public const RESULT_TIMEOUT = 'reconcile_timeout';
    public const RESULT_INVALID_RESPONSE = 'reconcile_invalid_response';
    public const RESULT_INVALID_SIGNATURE = 'reconcile_invalid_signature';
    public const RESULT_ORDER_CODE_MISMATCH = 'reconcile_order_code_mismatch';
    public const RESULT_LINK_MISMATCH = 'reconcile_payment_link_mismatch';
    public const RESULT_AMOUNT_MISMATCH = 'reconcile_amount_mismatch';
    public const RESULT_NOT_PAID = 'reconcile_not_paid';
    public const RESULT_PROCESSOR_REJECTED = 'reconcile_processor_rejected';
    public const RESULT_GAVE_UP = 'reconcile_gave_up';
    public const RESULT_LOCKED = 'reconcile_locked';
    public const RESULT_EXCEPTION = 'reconcile_exception';

    private const LOCK_TIMEOUT_SECONDS = 5;
    private const BASE_BACKOFF_SECONDS = 300;
    private const MAX_BACKOFF_SECONDS = 21600;

    /**
     * @param Client $client
     * @param Signature $signature
     * @param ResponseVerifier $responseVerifier
     * @param Config $config
     * @param TransactionRepository $transactionRepository
     * @param WebhookProcessor $webhookProcessor
     * @param LockManagerInterface $lockManager
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly Client $client,
        private readonly Signature $signature,
        private readonly ResponseVerifier $responseVerifier,
        private readonly Config $config,
        private readonly TransactionRepository $transactionRepository,
        private readonly WebhookProcessor $webhookProcessor,
        private readonly LockManagerInterface $lockManager,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Chạy một lượt đối soát.
     *
     * @param int|null $limit
     * @return array{checked:int, paid:int, pending:int, errors:int, skipped:int, disabled:bool}
     */
    public function run(?int $limit = null): array
    {
        $summary = [
            'checked' => 0,
            'paid' => 0,
            'pending' => 0,
            'errors' => 0,
            'skipped' => 0,
            'disabled' => false,
        ];

        if (!$this->config->isReconcileEnabled()) {
            $summary['disabled'] = true;

            return $summary;
        }

        $limit = $limit !== null && $limit > 0 ? $limit : $this->config->getReconcileBatchSize();
        $candidates = $this->transactionRepository->getPendingForReconciliation(
            $limit,
            $this->config->getReconcileMinAgeMinutes()
        );

        foreach ($candidates as $transaction) {
            if ($this->mustSkip($transaction, $summary)) {
                continue;
            }

            $summary['checked']++;

            try {
                $result = $this->reconcileOne($transaction);
            } catch (\Throwable $exception) {
                /* Một transaction lỗi không được làm dừng cả batch. */
                $this->logger->error('payOS reconciliation: unexpected error for transaction', [
                    'order_code' => (int)$transaction->getOrderCode(),
                    'exception' => get_class($exception),
                ]);
                $this->record($transaction, self::RESULT_EXCEPTION);
                $summary['errors']++;

                continue;
            }

            match (true) {
                in_array($result, [self::RESULT_PAID, 'paid', 'duplicate', 'order_already_invoiced'], true)
                    => $summary['paid']++,
                $result === self::RESULT_NOT_PAID => $summary['pending']++,
                $result === self::RESULT_LOCKED => $summary['skipped']++,
                default => $summary['errors']++,
            };
        }

        $this->logger->info('payOS reconciliation run', $summary);

        return $summary;
    }

    /**
     * @param Transaction $transaction
     * @param array<string, int|bool> $summary
     * @return bool true khi bỏ qua transaction này
     */
    private function mustSkip(Transaction $transaction, array &$summary): bool
    {
        $attempts = (int)$transaction->getData('reconcile_attempts');
        $maxAttempts = $this->config->getReconcileMaxAttempts();

        if ($attempts >= $maxAttempts) {
            if ((string)$transaction->getLastResult() !== self::RESULT_GAVE_UP) {
                $this->record($transaction, self::RESULT_GAVE_UP, false);
                $this->logger->warning('payOS reconciliation: giving up, manual review required', [
                    'order_code' => (int)$transaction->getOrderCode(),
                    'attempts' => $attempts,
                ]);
            }
            $summary['skipped']++;

            return true;
        }

        $lastAttempt = (string)$transaction->getData('last_result_at');
        if ($lastAttempt !== '') {
            $delay = $this->backoffSeconds($attempts);
            $nextAllowed = strtotime($lastAttempt . ' UTC') + $delay;
            if ($nextAllowed > time()) {
                $summary['skipped']++;

                return true;
            }
        }

        return false;
    }

    /**
     * Backoff luỹ thừa: 5m, 10m, 20m, 40m, ... tối đa 6h.
     *
     * @param int $attempts
     * @return int
     */
    private function backoffSeconds(int $attempts): int
    {
        $delay = self::BASE_BACKOFF_SECONDS * (2 ** min($attempts, 6));

        return (int)min($delay, self::MAX_BACKOFF_SECONDS);
    }

    /**
     * Đối soát một transaction. Trả về result code (hoặc webhook result code).
     *
     * @param Transaction $transaction
     * @return string
     */
    public function reconcileOne(Transaction $transaction): string
    {
        $transactionId = (int)$transaction->getId();
        $lockName = 'payos_reconcile_' . $transactionId;
        if (!$this->lockManager->lock($lockName, self::LOCK_TIMEOUT_SECONDS)) {
            $this->logger->info('payOS reconciliation: transaction is locked, skipping', [
                'order_code' => (int)$transaction->getOrderCode(),
            ]);

            return self::RESULT_LOCKED;
        }

        try {
            return $this->doReconcile($transaction);
        } finally {
            $this->lockManager->unlock($lockName);
        }
    }

    /**
     * @param Transaction $transaction
     * @return string
     */
    private function doReconcile(Transaction $transaction): string
    {
        $orderCode = (int)$transaction->getOrderCode();

        try {
            $response = $this->client->getPaymentLink($orderCode);
        } catch (TransportException $exception) {
            $this->logger->warning('payOS reconciliation: transport error', [
                'order_code' => $orderCode,
                'error' => $exception->getMessage(),
            ]);

            return $this->fail($transaction, self::RESULT_TIMEOUT);
        } catch (ApiException $exception) {
            $this->logger->warning('payOS reconciliation: API error', [
                'order_code' => $orderCode,
                'http_status' => $exception->getHttpStatus(),
            ]);

            return $this->fail($transaction, self::RESULT_API_ERROR);
        }

        $data = $response['data'] ?? null;
        if (!is_array($data)) {
            return $this->fail($transaction, self::RESULT_INVALID_RESPONSE);
        }

        if (!$this->responseVerifier->verify($response)) {
            $this->logger->warning('payOS reconciliation: invalid response signature', ['order_code' => $orderCode]);

            return $this->fail($transaction, self::RESULT_INVALID_SIGNATURE);
        }

        if ((int)($data['orderCode'] ?? 0) !== $orderCode) {
            return $this->fail($transaction, self::RESULT_ORDER_CODE_MISMATCH);
        }

        $storedLinkId = strtoupper(trim((string)$transaction->getPaymentLinkId()));
        $apiLinkId = strtoupper(trim((string)($data['id'] ?? '')));
        if ($storedLinkId !== '' && !hash_equals($storedLinkId, $apiLinkId)) {
            $this->logger->warning('payOS reconciliation: paymentLinkId mismatch', [
                'order_code' => $orderCode,
                'stored' => $storedLinkId,
                'api' => $apiLinkId,
            ]);

            return $this->fail($transaction, self::RESULT_LINK_MISMATCH);
        }

        if (strtoupper((string)($data['status'] ?? '')) !== 'PAID') {
            return $this->record($transaction, self::RESULT_NOT_PAID);
        }

        if ((int)($data['amountPaid'] ?? 0) !== (int)$transaction->getAmount()) {
            $this->logger->warning('payOS reconciliation: amount mismatch', [
                'order_code' => $orderCode,
                'expected' => (int)$transaction->getAmount(),
                'paid' => (int)($data['amountPaid'] ?? 0),
            ]);

            return $this->fail($transaction, self::RESULT_AMOUNT_MISMATCH);
        }

        $payload = $this->buildWebhookPayload($transaction, $data);
        $result = $this->webhookProcessor->process($payload);
        $code = $result->getCode();

        if (!in_array($code, ['paid', 'duplicate', 'order_already_invoiced'], true)) {
            $this->logger->warning('payOS reconciliation: processor rejected the payment', [
                'order_code' => $orderCode,
                'result' => $code,
            ]);

            return $this->fail($transaction, self::RESULT_PROCESSOR_REJECTED);
        }

        /* WebhookProcessor đã tự lưu transaction (status PAID + last_result).
           Không save lại model cũ để tránh ghi đè trạng thái. */

        return $code;
    }

    /**
     * Dựng payload đúng định dạng webhook payOS từ response đã xác minh.
     *
     * @param Transaction $transaction
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function buildWebhookPayload(Transaction $transaction, array $data): array
    {
        $trx = is_array($data['transactions'][0] ?? null) ? $data['transactions'][0] : [];
        $whData = [
            'orderCode' => (int)$data['orderCode'],
            'amount' => (int)$data['amountPaid'],
            'description' => (string)($trx['description'] ?? $data['description'] ?? ''),
            'accountNumber' => (string)($trx['accountNumber'] ?? ''),
            'reference' => (string)($trx['reference'] ?? ''),
            'transactionDateTime' => (string)($trx['transactionDateTime'] ?? gmdate('c')),
            'currency' => (string)$transaction->getCurrency(),
            'paymentLinkId' => (string)$data['id'],
            'code' => '00',
            'desc' => 'success',
            'counterAccountBankId' => (string)($trx['counterAccountBankId'] ?? ''),
            'counterAccountName' => (string)($trx['counterAccountName'] ?? ''),
            'counterAccountNumber' => (string)($trx['counterAccountNumber'] ?? ''),
            'virtualAccountName' => '',
            'virtualAccountNumber' => '',
        ];

        return [
            'code' => '00',
            'desc' => 'success',
            'success' => true,
            'data' => $whData,
            'signature' => hash_hmac(
                'sha256',
                $this->signature->buildWebhookDataString($whData),
                $this->config->getChecksumKey()
            ),
        ];
    }

    /**
     * @param Transaction $transaction
     * @param string $code
     * @return string
     */
    private function fail(Transaction $transaction, string $code): string
    {
        $this->record($transaction, $code);

        return $code;
    }

    /**
     * Ghi last_result/last_result_at (+1 attempt). Không đổi status.
     *
     * @param Transaction $transaction
     * @param string $code
     * @param bool $incrementAttempt
     * @return string
     */
    private function record(Transaction $transaction, string $code, bool $incrementAttempt = true): string
    {
        try {
            /* Chỉ UPDATE last_result/last_result_at/reconcile_attempts, có guard
               status IN (PENDING, PROCESSING) — không thể ghi đè PAID/CANCELLED
               do webhook hoặc process khác vừa lưu. */
            $this->transactionRepository->updateReconciliationFields(
                (int)$transaction->getId(),
                $code,
                $incrementAttempt
            );
        } catch (\Throwable $exception) {
            $this->logger->error('payOS reconciliation: cannot persist result', [
                'order_code' => (int)$transaction->getOrderCode(),
                'result' => $code,
            ]);
        }

        return $code;
    }
}
