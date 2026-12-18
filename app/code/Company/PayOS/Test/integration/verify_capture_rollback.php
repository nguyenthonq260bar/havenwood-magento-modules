<?php
/**
 * Chứng minh rollback thống nhất khi Magento native capture đã ghi invoice/capture transaction
 * nhưng sau đó OrderRepository::save() throw exception:
 *  - invoice, capture transaction phải bị rollback
 *  - custom transaction KHÔNG được đánh dấu PAID
 *  - order giữ nguyên pending_payment
 *
 * Chạy trong container (KHÔNG gọi API payOS):
 *   docker compose exec -T php php app/code/Company/PayOS/Test/integration/verify_capture_rollback.php
 */
declare(strict_types=1);

require_once __DIR__ . '/../../../../../../app/bootstrap.php';

use Company\PayOS\Model\Api\Signature;
use Company\PayOS\Model\Config;
use Company\PayOS\Model\OrderCode\OrderCodeResolver;
use Company\PayOS\Model\Transaction;
use Company\PayOS\Model\TransactionRepository;
use Company\PayOS\Model\Webhook\PayloadValidator;
use Company\PayOS\Model\Webhook\PaymentStatusEvaluator;
use Company\PayOS\Model\Webhook\WebhookProcessor;
use Company\PayOS\Model\Webhook\WebhookResult;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\Data\OrderSearchResultInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Psr\Log\LoggerInterface;

/**
 * Ghi invoice/capture transaction thật rồi throw để test rollback.
 */
class ForcedFailureOrderRepository implements OrderRepositoryInterface
{
    private OrderRepositoryInterface $inner;

    public function __construct(OrderRepositoryInterface $inner)
    {
        $this->inner = $inner;
    }

    public function save(OrderInterface $entity): OrderInterface
    {
        $this->inner->save($entity);
        throw new \RuntimeException('Forced failure after native capture save (rollback test).');
    }

    public function get($id)
    {
        return $this->inner->get($id);
    }

    public function delete(OrderInterface $entity)
    {
        return $this->inner->delete($entity);
    }

    public function getList(?\Magento\Framework\Api\SearchCriteriaInterface $searchCriteria = null): OrderSearchResultInterface
    {
        return $this->inner->getList($searchCriteria);
    }
}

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
    $writer->save(Config::XML_PATH_CHECKSUM_KEY, $checksumKey, 'default', 0);
    $om->get(TypeListInterface::class)->cleanType('config');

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
    $orderCode = $om->get(OrderCodeResolver::class)->resolve($orderId, 2);
    $linkId = 'it-rollback-' . bin2hex(random_bytes(6));
    $reference = 'ITROLLBACK' . $orderCode;

    $transaction = $om->get(\Company\PayOS\Model\TransactionFactory::class)->create();
    $transaction->setData([
        'order_id' => $orderId,
        'order_increment_id' => $order->getIncrementId(),
        'order_code' => $orderCode,
        'payment_link_id' => $linkId,
        'amount' => $amount,
        'currency' => 'VND',
        'status' => Transaction::STATUS_PENDING,
        'attempt' => 2,
    ]);
    $transactionRepository = $om->get(TransactionRepository::class);
    $transactionRepository->save($transaction);

    $payload = [
        'code' => '00',
        'desc' => 'success',
        'success' => true,
        'data' => [
            'orderCode' => $orderCode,
            'amount' => $amount,
            'currency' => 'VND',
            'paymentLinkId' => $linkId,
            'reference' => $reference,
            'code' => '00',
            'desc' => 'Success',
        ],
    ];
    $payload['signature'] = hash_hmac(
        'sha256',
        $om->get(Signature::class)->buildWebhookDataString($payload['data']),
        $checksumKey
    );

    $processor = new WebhookProcessor(
        $om->get(Signature::class),
        new PayloadValidator(),
        $om->get(PaymentStatusEvaluator::class),
        $transactionRepository,
        new ForcedFailureOrderRepository($orderRepository),
        $om->get(ResourceConnection::class),
        $om->get(LoggerInterface::class)
    );

    $result = $processor->process($payload);
    $pass($result->getCode() === WebhookResult::PROCESSING_ERROR, 'result = ' . $result->getCode());

    $invoiceCount = (int)$conn->fetchOne(
        'SELECT COUNT(*) FROM ' . $conn->getTableName('sales_invoice') . ' WHERE order_id = ?',
        [$orderId]
    );
    $captureCount = (int)$conn->fetchOne(
        'SELECT COUNT(*) FROM ' . $conn->getTableName('sales_payment_transaction')
        . ' WHERE order_id = ? AND txn_type = ?',
        [$orderId, 'capture']
    );
    $savedTxn = $transactionRepository->getByOrderCode($orderCode);
    // Đọc lại từ DB (tránh object cache trong cùng process)
    $orderAfter = $om->get(\Magento\Sales\Model\OrderFactory::class)->create()->load($orderId);

    $pass($invoiceCount === 0, 'invoice was rolled back (actual=' . $invoiceCount . ')');
    $pass($captureCount === 0, 'capture transaction was rolled back (actual=' . $captureCount . ')');
    $pass($savedTxn !== null && $savedTxn->getStatus() === Transaction::STATUS_PENDING, 'custom transaction is still PENDING (actual=' . ($savedTxn?->getStatus() ?? 'null') . ')');
    $pass($orderAfter->getState() === 'pending_payment', 'order is still pending_payment (actual=' . $orderAfter->getState() . ')');
    $pass($orderAfter->getTotalPaid() === null || (float)$orderAfter->getTotalPaid() === 0.0, 'order total_paid is unchanged');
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
