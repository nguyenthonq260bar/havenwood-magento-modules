<?php
/**
 * Huỷ payOS payment link khi Magento order bị cancel.
 *
 * Chỉ đánh dấu transaction CANCELLED khi:
 *  - API trả về code "00" và data.status = "CANCELLED";
 *  - chữ ký response hợp lệ (checksum key đã cấu hình);
 *  - orderCode trong response khớp transaction.
 * Mọi lỗi/không chắc chắn: giữ nguyên PENDING (reconciler/webhook tiếp tục xử lý),
 * tuyệt đối không giả định API đã huỷ thành công.
 */
declare(strict_types=1);

namespace Company\PayOS\Model\Cancellation;

use Company\PayOS\Model\Api\Client;
use Company\PayOS\Model\Api\Exception\ApiException;
use Company\PayOS\Model\Api\Exception\TransportException;
use Company\PayOS\Model\Api\ResponseVerifier;
use Company\PayOS\Model\Transaction;
use Company\PayOS\Model\TransactionRepository;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Psr\Log\LoggerInterface;

class CancelPaymentLink
{
    public const PAYOS_METHOD_CODE = 'payos';
    public const RESULT_CANCELLED = 'cancelled';

    private const LOCK_TIMEOUT_SECONDS = 5;

    /**
     * @param TransactionRepository $transactionRepository
     * @param Client $client
     * @param ResponseVerifier $responseVerifier
     * @param LockManagerInterface $lockManager
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly TransactionRepository $transactionRepository,
        private readonly Client $client,
        private readonly ResponseVerifier $responseVerifier,
        private readonly LockManagerInterface $lockManager,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @param OrderInterface $order
     * @param string $reason
     * @return void
     */
    public function execute(OrderInterface $order, string $reason = 'Magento order cancelled'): void
    {
        $payment = $order->getPayment();
        if ($payment === null || (string)$payment->getMethod() !== self::PAYOS_METHOD_CODE) {
            return;
        }

        $transaction = $this->transactionRepository->getLatestByOrderId((int)$order->getEntityId());
        if ($transaction === null) {
            return;
        }

        if (!in_array($transaction->getStatus(), [Transaction::STATUS_PENDING, Transaction::STATUS_PROCESSING], true)) {
            return;
        }

        $paymentLinkId = trim((string)$transaction->getPaymentLinkId());
        if ($paymentLinkId === '') {
            /* Link chưa được tạo hoặc không xác định: không có gì để huỷ. */
            return;
        }

        $lockName = 'payos_cancel_' . (int)$transaction->getId();
        if (!$this->lockManager->lock($lockName, self::LOCK_TIMEOUT_SECONDS)) {
            $this->logger->warning('payOS cancel link: another process is handling this transaction', [
                'order_id' => (int)$order->getEntityId(),
            ]);

            return;
        }

        try {
            $this->cancel($transaction, $paymentLinkId, $reason);
        } finally {
            $this->lockManager->unlock($lockName);
        }
    }

    /**
     * @param Transaction $transaction
     * @param string $paymentLinkId
     * @param string $reason
     * @return void
     */
    private function cancel(Transaction $transaction, string $paymentLinkId, string $reason): void
    {
        $orderCode = (int)$transaction->getOrderCode();

        try {
            $response = $this->client->cancelPaymentLink($paymentLinkId, $reason);
        } catch (TransportException $exception) {
            $this->logger->warning('payOS cancel link: transport error, transaction kept PENDING', [
                'order_code' => $orderCode,
            ]);

            return;
        } catch (ApiException $exception) {
            $this->logger->warning('payOS cancel link: API rejected the cancellation, transaction kept PENDING', [
                'order_code' => $orderCode,
                'http_status' => $exception->getHttpStatus(),
                'api_code' => $exception->getApiCode(),
            ]);

            return;
        }

        if (!$this->responseVerifier->verify($response)) {
            $this->logger->warning('payOS cancel link: invalid response signature, transaction kept PENDING', [
                'order_code' => $orderCode,
            ]);

            return;
        }

        $data = $response['data'] ?? [];
        if (!is_array($data) || (int)($data['orderCode'] ?? 0) !== $orderCode) {
            $this->logger->warning('payOS cancel link: response orderCode mismatch, transaction kept PENDING', [
                'order_code' => $orderCode,
            ]);

            return;
        }

        if (strtoupper((string)($data['status'] ?? '')) !== Transaction::STATUS_CANCELLED) {
            $this->logger->warning('payOS cancel link: response status is not CANCELLED, transaction kept PENDING', [
                'order_code' => $orderCode,
                'status' => (string)($data['status'] ?? ''),
            ]);

            return;
        }

        $transaction->setStatus(Transaction::STATUS_CANCELLED);
        $transaction->setLastResult(self::RESULT_CANCELLED);
        $transaction->setLastResultAt(gmdate('Y-m-d H:i:s'));

        try {
            $this->transactionRepository->save($transaction);
            $this->logger->info('payOS payment link cancelled', ['order_code' => $orderCode]);
        } catch (\Throwable $exception) {
            $this->logger->error('payOS cancel link: cannot persist CANCELLED status', [
                'order_code' => $orderCode,
            ]);
        }
    }
}
