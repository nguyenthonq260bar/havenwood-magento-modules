<?php
/**
 * Xác minh cơ chế chống webhook đồng thời: SELECT ... FOR UPDATE thực sự block
 * một connection thứ hai trên cùng dòng transaction.
 *
 * Chạy trong container:
 *   docker compose exec -T php php app/code/Company/PayOS/Test/integration/verify_row_lock.php
 */
declare(strict_types=1);

require_once __DIR__ . '/../../../../../../app/bootstrap.php';

use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\ResourceConnection;

$bootstrap = Bootstrap::create(BP, $_SERVER);
$om = $bootstrap->getObjectManager();

/** @var ResourceConnection $resource */
$resource = $om->get(ResourceConnection::class);
$conn = $resource->getConnection();
$table = $conn->getTableName('company_payos_transaction');

$orderId = (int)$conn->fetchOne(
    $conn->select()->from($conn->getTableName('sales_order'), ['entity_id'])->limit(1)
);
$code = random_int(10000000, 20000000) * 100 + 1;

$results = [];

try {
    $conn->insert($table, [
        'order_id' => $orderId,
        'order_increment_id' => 'LOCK-TEST',
        'order_code' => $code,
        'amount' => 1000,
        'currency' => 'VND',
        'status' => 'PENDING',
    ]);
    $rowId = (int)$conn->fetchOne('SELECT transaction_id FROM ' . $table . ' WHERE order_code = ?', [$code]);
    $results[] = $rowId > 0 ? 'PASS  test row created' : 'FAIL  could not create the test row';

    $db = $om->get(DeploymentConfig::class)->get('db/connection/default');
    $pdo = new \PDO(
        sprintf('mysql:host=%s;port=%s;dbname=%s', $db['host'], ($db['port'] ?? 3306), $db['dbname']),
        $db['username'],
        $db['password'],
        [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]
    );

    $conn->beginTransaction();
    $conn->fetchOne('SELECT transaction_id FROM ' . $table . ' WHERE transaction_id = ? FOR UPDATE', [$rowId]);

    $pdo->exec('SET SESSION innodb_lock_wait_timeout = 1');
    $blocked = false;
    try {
        $pdo->query('SELECT transaction_id FROM ' . $table . ' WHERE transaction_id = ' . $rowId . ' FOR UPDATE')->fetchAll();
    } catch (\PDOException $e) {
        $mysqlCode = (int)($e->errorInfo[1] ?? 0);
        $blocked = $mysqlCode === 1205 || stripos($e->getMessage(), 'lock wait timeout') !== false;
    }
    $results[] = $blocked
        ? 'PASS  second connection is blocked by FOR UPDATE (concurrency protected)'
        : 'FAIL  second connection was NOT blocked — row lock is not working';

    $conn->rollBack();

    $afterRollback = true;
    try {
        $pdo->query('SELECT transaction_id FROM ' . $table . ' WHERE transaction_id = ' . $rowId . ' FOR UPDATE')->fetchAll();
    } catch (\PDOException $e) {
        $afterRollback = false;
    }
    $results[] = $afterRollback
        ? 'PASS  after rollback the second connection can lock (lock released)'
        : 'FAIL  still blocked after rollback';
} catch (\Throwable $e) {
    $results[] = 'FAIL  ' . $e->getMessage();
} finally {
    try {
        $conn->delete($table, ['order_code = ?' => $code]);
    } catch (\Throwable $e) {
        $results[] = 'WARN  cleanup failed: ' . $e->getMessage();
    }
}

echo implode(PHP_EOL, $results) . PHP_EOL;
$failed = count(array_filter($results, static fn(string $r): bool => str_starts_with($r, 'FAIL')));
echo PHP_EOL . ($failed === 0 ? 'ALL CHECKS PASSED' : "{$failed} CHECK(S) FAILED") . PHP_EOL;

exit($failed === 0 ? 0 : 1);
