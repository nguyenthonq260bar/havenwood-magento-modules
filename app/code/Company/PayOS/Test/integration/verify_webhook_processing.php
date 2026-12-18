<?php
/**
 * Integration test cho WebhookProcessor trên DB/dev thật (KHÔNG gọi API payOS):
 *  - tạo transaction row cho 1 order payos đang pending_payment
 *  - ký webhook payload bằng checksum key tạm thời
 *  - chạy WebhookProcessor lần 1 -> PAID + invoice + order processing
 *  - chạy lần 2 (duplicate) -> DUPLICATE + vẫn chỉ 1 invoice
 *
 * Chạy trong container:
 *   docker compose exec -T php php app/code/Company/PayOS/Test/integration/verify_webhook_processing.php
 *
 * Lưu ý: script tạo invoice thật trong DB dev cho order test; checksum key tạm được xoá sau khi chạy.
 */
declare(strict_types=1);

require_once __DIR__ . '/../../../../../../app/bootstrap.php';

use Company\PayOS\Model\Api\Signature;
use Company\PayOS\Model\Config;
use Company\PayOS\Model\OrderCode\OrderCodeResolver;
use Company\PayOS\Model\Transaction;
use Company\PayOS\Model\TransactionRepository;
use Company\PayOS\Model\Webhook\WebhookProcessor;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Sales\Api\OrderRepositoryInterface;

$bootstrap = Bootstrap::create(BP, $_SERVER);
$om = $bootstrap->getObjectManager();
try {
    $om->get(\Magento\Framework\App\State::class)->setAreaCode('adminhtml');
} catch (\Throwable $e) {
}

$conn = $om->get(ResourceConnection::class)->getConnection();
$table = $conn->getTableName('company_payos_transaction');
$checksumKey = 'it-checksum-key-' . bin2hex(random_bytes(8));

$results = [];
$pass = static function (bool $ok, string $label) use (&$results): void {
    $results[] = ($ok ? 'PASS  ' : 'FAIL  ') . $label;
};

$writer = $om->get(WriterInterface::class);
$orderId = 0;
$orderCode = 0;

try {
    // checksum key tạm cho việc ký webhook
    $writer->save(Config::XML_PATH_CHECKSUM_KEY, $checksumKey, 'default', 0);
    $om->get(TypeListInterface::class)->cleanType('config');

    // tìm order payos đang pending_payment và chưa có invoice
    $orderId = (int)$conn->fetchOne(
        'SELECT o.entity_id FROM ' . $conn->getTableName('sales_order') . ' o'
        . ' JOIN ' . $conn->getTableName('sales_order_payment') . ' p ON p.parent_id = o.entity_id'
        . ' WHERE p.method = ? AND o.state = ?'
        . ' AND NOT EXISTS (SELECT 1 FROM ' . $conn->getTableName('sales_invoice') . ' i WHERE i.order_id = o.entity_id)'
        . ' ORDER BY o.entity_id DESC LIMIT 1',
        ['payos', 'pending_payment']
    );
    $pass($orderId > 0, 'found a payOS order in pending_payment (order_id=' . $orderId . ')');
    if ($orderId === 0) {
        throw new \RuntimeException('No payOS order in pending_payment is available for the test.');
    }

    $orderRepository = $om->get(OrderRepositoryInterface::class);
    $order = $orderRepository->get($orderId);
    $amount = (int)$order->getBaseTotalDue();
    $orderCode = $om->get(OrderCodeResolver::class)->resolve($orderId, 1);
    $linkId = 'it-link-' . bin2hex(random_bytes(6));

    $transaction = $om->get(\Company\PayOS\Model\TransactionFactory::class)->create();
    $transaction->setData([
        'order_id' => $orderId,
        'order_increment_id' => $order->getIncrementId(),
        'order_code' => $orderCode,
        'payment_link_id' => $linkId,
        'amount' => $amount,
        'currency' => 'VND',
        'status' => Transaction::STATUS_PENDING,
        'attempt' => 1,
    ]);
    $transactionRepository = $om->get(TransactionRepository::class);
    $transactionRepository->save($transaction);
    $pass($transaction->getId() > 0, 'created transaction row (id=' . $transaction->getId() . ', orderCode=' . $orderCode . ')');

    $payload = [
        'code' => '00',
        'desc' => 'success',
        'success' => true,
        'data' => [
            'orderCode' => $orderCode,
            'amount' => $amount,
            'description' => 'DH' . substr((string)$order->getIncrementId(), -7),
            'accountNumber' => '12345678',
            'reference' => 'ITREF' . $orderCode,
            'transactionDateTime' => date('Y-m-d H:i:s'),
            'currency' => 'VND',
            'paymentLinkId' => $linkId,
            'code' => '00',
            'desc' => 'Success',
            'counterAccountBankId' => '',
            'counterAccountName' => '',
            'counterAccountNumber' => '',
            'virtualAccountName' => '',
            'virtualAccountNumber' => '',
        ],
    ];
    // Webhook signature: ký trên object data (không dùng create-link signature)
    $payload['signature'] = hash_hmac(
        'sha256',
        $om->get(Signature::class)->buildWebhookDataString($payload['data']),
        $checksumKey
    );

    /** @var WebhookProcessor $processor */
    $processor = $om->get(WebhookProcessor::class);

    $first = $processor->process($payload);
    $pass($first->getCode() === 'paid', 'webhook attempt 1 => ' . $first->getCode() . ' (' . $first->getMessage() . ')');

    $order = $orderRepository->get($orderId);
    $invoiceCount = (int)$conn->fetchOne(
        'SELECT COUNT(*) FROM ' . $conn->getTableName('sales_invoice') . ' WHERE order_id = ?',
        [$orderId]
    );
    $savedTxn = $transactionRepository->getByOrderCode($orderCode);

    $pass($invoiceCount === 1, 'exactly one invoice exists (actual=' . $invoiceCount . ')');
    $pass($order->getState() === 'processing', 'order state = processing (actual=' . $order->getState() . ')');
    $pass($savedTxn !== null && $savedTxn->getStatus() === Transaction::STATUS_PAID, 'transaction status = PAID');

    $second = $processor->process($payload);
    $pass($second->getCode() === 'duplicate', 'webhook attempt 2 => ' . $second->getCode());
    $invoiceCount2 = (int)$conn->fetchOne(
        'SELECT COUNT(*) FROM ' . $conn->getTableName('sales_invoice') . ' WHERE order_id = ?',
        [$orderId]
    );
    $pass($invoiceCount2 === 1, 'no second invoice created (actual=' . $invoiceCount2 . ')');

    $captureTxn = (int)$conn->fetchOne(
        'SELECT COUNT(*) FROM ' . $conn->getTableName('sales_payment_transaction')
        . ' WHERE order_id = ? AND txn_type = ?',
        [$orderId, 'capture']
    );
    $pass($captureTxn === 1, 'one capture transaction exists (actual=' . $captureTxn . ')');

    $invoiceTxnId = (string)$conn->fetchOne(
        'SELECT transaction_id FROM ' . $conn->getTableName('sales_invoice') . ' WHERE order_id = ?',
        [$orderId]
    );
    $pass($invoiceTxnId === 'ITREF' . $orderCode, 'invoice.transaction_id = capture txn id (actual=' . $invoiceTxnId . ')');

    $captureTxnId = (string)$conn->fetchOne(
        'SELECT txn_id FROM ' . $conn->getTableName('sales_payment_transaction')
        . ' WHERE order_id = ? AND txn_type = ?',
        [$orderId, 'capture']
    );
    $pass($captureTxnId === 'ITREF' . $orderCode, 'capture txn_id is stable per reference (actual=' . $captureTxnId . ')');
} catch (\Throwable $e) {
    $results[] = 'FAIL  ' . get_class($e) . ': ' . $e->getMessage();
} finally {
    try {
        $writer->delete(Config::XML_PATH_CHECKSUM_KEY);
        $om->get(TypeListInterface::class)->cleanType('config');
        if ($orderCode > 0) {
            $conn->delete($table, ['order_code = ?' => $orderCode]);
        }
    } catch (\Throwable $e) {
        $results[] = 'WARN  cleanup failed: ' . $e->getMessage();
    }
}

echo implode(PHP_EOL, $results) . PHP_EOL;
$failed = count(array_filter($results, static fn(string $r): bool => str_starts_with($r, 'FAIL')));
echo PHP_EOL . ($failed === 0 ? 'ALL CHECKS PASSED' : "{$failed} CHECK(S) FAILED") . PHP_EOL;

exit($failed === 0 ? 0 : 1);
