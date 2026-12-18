<?php
/**
 * Integration test cho dữ liệu admin grid (không qua HTTP admin session):
 *  - lọc theo order_code / status / khoảng thời gian
 *  - đọc chi tiết transaction qua repository
 *
 * Chạy trong container:
 *   docker compose exec -T php php app/code/Company/PayOS/Test/integration/verify_admin_listing_data.php
 */
declare(strict_types=1);

require_once __DIR__ . '/../../../../../../app/bootstrap.php';

use Company\PayOS\Model\ResourceModel\Transaction\Grid\CollectionFactory;
use Company\PayOS\Model\Transaction;
use Company\PayOS\Model\TransactionRepository;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\ResourceConnection;

$bootstrap = Bootstrap::create(BP, $_SERVER);
$om = $bootstrap->getObjectManager();

$conn = $om->get(ResourceConnection::class)->getConnection();
$table = $conn->getTableName('company_payos_transaction');
$results = [];
$pass = static function (bool $ok, string $label) use (&$results): void {
    $results[] = ($ok ? 'PASS  ' : 'FAIL  ') . $label;
};

$orderId = (int)$conn->fetchOne(
    $conn->select()->from($conn->getTableName('sales_order'), ['entity_id'])->limit(1)
);
$base = random_int(10000000, 20000000);
$codes = [$base * 100 + 1, $base * 100 + 2];
$linkA = 'grid-test-' . bin2hex(random_bytes(4));
$linkB = 'grid-test-' . bin2hex(random_bytes(4));

try {
    $factory = $om->get(\Company\PayOS\Model\TransactionFactory::class);

    $pending = $factory->create();
    $pending->setData([
        'order_id' => $orderId,
        'order_increment_id' => 'GRID-TEST-A',
        'order_code' => $codes[0],
        'payment_link_id' => $linkA,
        'amount' => 1000,
        'currency' => 'VND',
        'status' => Transaction::STATUS_PENDING,
        'attempt' => 1,
        'last_result' => 'needs_review',
        'last_result_at' => gmdate('Y-m-d H:i:s'),
    ]);
    $om->get(TransactionRepository::class)->save($pending);

    $paid = $factory->create();
    $paid->setData([
        'order_id' => $orderId,
        'order_increment_id' => 'GRID-TEST-B',
        'order_code' => $codes[1],
        'payment_link_id' => $linkB,
        'amount' => 2000,
        'currency' => 'VND',
        'status' => Transaction::STATUS_PAID,
        'attempt' => 1,
        'last_result' => 'paid',
        'last_result_at' => gmdate('Y-m-d H:i:s'),
    ]);
    $om->get(TransactionRepository::class)->save($paid);

    $collectionFactory = $om->get(CollectionFactory::class);

    $byCode = $collectionFactory->create();
    $byCode->addFieldToFilter('order_code', $codes[0]);
    $pass($byCode->getSize() === 1, 'filter theo order_code (actual=' . $byCode->getSize() . ')');

    $byIncrement = $collectionFactory->create();
    $byIncrement->addFieldToFilter('order_increment_id', 'GRID-TEST-B');
    $pass($byIncrement->getSize() === 1, 'filter theo order_increment_id (actual=' . $byIncrement->getSize() . ')');

    $byLink = $collectionFactory->create();
    $byLink->addFieldToFilter('payment_link_id', $linkA);
    $pass($byLink->getSize() === 1, 'filter theo payment_link_id (actual=' . $byLink->getSize() . ')');

    $byStatus = $collectionFactory->create();
    $byStatus->addFieldToFilter('status', Transaction::STATUS_PENDING);
    $pass($byStatus->getSize() === 1, 'filter theo status (actual=' . $byStatus->getSize() . ')');

    $byResult = $collectionFactory->create();
    $byResult->addFieldToFilter('last_result', 'needs_review');
    $pass($byResult->getSize() === 1, 'filter theo last_result (actual=' . $byResult->getSize() . ')');

    $byDate = $collectionFactory->create();
    $byDate->addFieldToFilter('created_at', [
        'from' => gmdate('Y-m-d 00:00:00'),
        'to' => gmdate('Y-m-d 23:59:59'),
    ]);
    $pass($byDate->getSize() >= 2, 'time range filter (actual=' . $byDate->getSize() . ')');

    $repository = $om->get(TransactionRepository::class);
    $loaded = $repository->getById((int)$pending->getId());
    $pass($loaded !== null && (int)$loaded->getOrderCode() === $codes[0], 'read transaction detail by id');
    $pass($loaded !== null && $loaded->getLastResult() === 'needs_review' && $loaded->getStatus() === Transaction::STATUS_PENDING, 'detail keeps status/last_result');
} catch (\Throwable $e) {
    $results[] = 'FAIL  ' . get_class($e) . ': ' . $e->getMessage();
} finally {
    try {
        $conn->delete($table, ['order_code IN (?)' => $codes]);
    } catch (\Throwable $e) {
        $results[] = 'WARN  cleanup failed: ' . $e->getMessage();
    }
}

echo implode(PHP_EOL, $results) . PHP_EOL;
$failed = count(array_filter($results, static fn(string $r): bool => str_starts_with($r, 'FAIL')));
echo PHP_EOL . ($failed === 0 ? 'ALL CHECKS PASSED' : "{$failed} CHECK(S) FAILED") . PHP_EOL;
exit($failed === 0 ? 0 : 1);
