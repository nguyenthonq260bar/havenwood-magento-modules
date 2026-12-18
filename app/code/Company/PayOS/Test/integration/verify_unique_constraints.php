<?php
/**
 * Kiểm tra ràng buộc DB của company_payos_transaction trên DB thật (local/dev).
 *
 * Không phải unit test (cần DB). Chạy trong container:
 *   docker compose exec -T php php app/code/Company/PayOS/Test/integration/verify_unique_constraints.php
 *
 * Script chỉ INSERT/DELETE các dòng test với order_code ngẫu nhiên và luôn cleanup.
 */
declare(strict_types=1);

require_once __DIR__ . '/../../../../../../app/bootstrap.php';

use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\ResourceConnection;

$bootstrap = Bootstrap::create(BP, $_SERVER);
$om = $bootstrap->getObjectManager();
$conn = $om->get(ResourceConnection::class)->getConnection();
$table = $conn->getTableName('company_payos_transaction');

$orderIds = $conn->fetchCol(
    $conn->select()->from($conn->getTableName('sales_order'), ['entity_id'])->limit(2)
);
if (count($orderIds) < 2) {
    fwrite(STDERR, "FAIL: at least 2 orders in sales_order are required for the test.\n");
    exit(1);
}
[$orderA, $orderB] = [(int)$orderIds[0], (int)$orderIds[1]];

$base = random_int(10000000, 20000000);
$codes = [
    'orderA' => $base * 100 + 1,
    'orderA2' => $base * 100 + 2,
    'orderA3' => $base * 100 + 3,
    'orderB' => $base * 100 + 4,
    'orderB2' => $base * 100 + 5,
    'nullOrder' => $base * 100 + 6,
];
$linkId = 'test-link-' . $base;

$results = [];
$cleanup = static function () use ($conn, $table, $codes): void {
    $conn->delete($table, ['order_code IN (?)' => array_values($codes)]);
};

$expectSuccess = static function (string $label, callable $fn) use (&$results): void {
    try {
        $fn();
        $results[] = "PASS  {$label}";
    } catch (\Throwable $e) {
        $results[] = "FAIL  {$label} => " . $e->getMessage();
    }
};

$expectConstraintViolation = static function (string $label, callable $fn) use (&$results): void {
    try {
        $fn();
        $results[] = "FAIL  {$label} => no error (the constraint should have been violated)";
    } catch (\Throwable $e) {
        $isIntegrity = $e instanceof \PDOException && in_array($e->getCode(), ['23000', 23000], true)
            || str_contains($e->getMessage(), 'Integrity constraint violation')
            || str_contains($e->getMessage(), 'Duplicate entry')
            || str_contains($e->getMessage(), 'foreign key constraint');
        $results[] = $isIntegrity
            ? "PASS  {$label} (blocked by the database)"
            : "FAIL  {$label} => unexpected error: " . $e->getMessage();
    }
};

$row = static fn(?int $orderId, int $code, ?string $link = null, string $status = 'PENDING'): array => [
    'order_id' => $orderId,
    'order_increment_id' => 'TEST-' . $orderId,
    'order_code' => $code,
    'payment_link_id' => $link,
    'amount' => 1000,
    'currency' => 'VND',
    'status' => $status,
];

try {
    $cleanup();

    $expectSuccess('insert a valid row (payment_link_id NULL)', static function () use ($conn, $table, $row, $orderA, $codes): void {
        $conn->insert($table, $row($orderA, $codes['orderA']));
    });

    $expectConstraintViolation('order_code must be unique', static function () use ($conn, $table, $row, $orderB, $codes): void {
        $conn->insert($table, $row($orderB, $codes['orderA']));
    });

    $expectSuccess('insert with payment_link_id', static function () use ($conn, $table, $row, $orderA, $codes, $linkId): void {
        $conn->insert($table, $row($orderA, $codes['orderA2'], $linkId));
    });

    $expectConstraintViolation('payment_link_id must be unique when it has a value', static function () use ($conn, $table, $row, $orderB, $codes, $linkId): void {
        $conn->insert($table, $row($orderB, $codes['orderB'], $linkId));
    });

    $expectSuccess('multiple rows with payment_link_id NULL are allowed', static function () use ($conn, $table, $row, $orderA, $codes): void {
        $conn->insert($table, $row($orderA, $codes['orderA3']));
    });

    $expectConstraintViolation('order_id must exist in sales_order (foreign key)', static function () use ($conn, $table, $row, $codes): void {
        $conn->insert($table, $row(999999999, $codes['orderB2']));
    });

    $expectSuccess('order_id NULL is allowed (keeps history when the order is deleted)', static function () use ($conn, $table, $row, $codes): void {
        $conn->insert($table, $row(null, $codes['nullOrder']));
    });
} finally {
    try {
        $cleanup();
    } catch (\Throwable $e) {
        $results[] = 'WARN  cleanup failed: ' . $e->getMessage();
    }
}

$fk = $conn->fetchAll(
    'SELECT rc.CONSTRAINT_NAME, rc.REFERENCED_TABLE_NAME, rc.DELETE_RULE
       FROM information_schema.REFERENTIAL_CONSTRAINTS rc
      WHERE rc.CONSTRAINT_SCHEMA = DATABASE() AND rc.TABLE_NAME = ?',
    [$table]
);
$results[] = count($fk) > 0
    ? 'PASS  foreign key exists: ' . $fk[0]['CONSTRAINT_NAME'] . ' -> ' . $fk[0]['REFERENCED_TABLE_NAME']
    : 'FAIL  foreign key not found';
$results[] = count($fk) > 0 && strtoupper((string)$fk[0]['DELETE_RULE']) === 'SET NULL'
    ? 'PASS  FK onDelete = SET NULL (keeps history when the order is deleted)'
    : 'FAIL  FK onDelete must be SET NULL, currently ' . ($fk[0]['DELETE_RULE'] ?? 'n/a');

$orderIdNullable = $conn->fetchOne(
    'SELECT IS_NULLABLE FROM information_schema.COLUMNS '
    . 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
    [$table, 'order_id']
);
$results[] = strtoupper((string)$orderIdNullable) === 'YES'
    ? 'PASS  order_id column is nullable'
    : 'FAIL  order_id column must be nullable (so SET NULL works)';

$indexes = $conn->fetchCol(
    'SELECT DISTINCT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
    [$table]
);
foreach (['COMPANY_PAYOS_TRANSACTION_ORDER_CODE', 'COMPANY_PAYOS_TRANSACTION_PAYMENT_LINK_ID', 'COMPANY_PAYOS_TRANSACTION_ORDER_ID', 'COMPANY_PAYOS_TRANSACTION_STATUS', 'COMPANY_PAYOS_TRANSACTION_ORDER_INCREMENT_ID'] as $expected) {
    $results[] = in_array($expected, $indexes, true)
        ? "PASS  index/unique {$expected} exists"
        : "FAIL  missing index/unique {$expected}";
}

echo implode(PHP_EOL, $results) . PHP_EOL;
$failed = count(array_filter($results, static fn(string $r): bool => str_starts_with($r, 'FAIL')));
echo PHP_EOL . ($failed === 0 ? 'ALL CHECKS PASSED' : "{$failed} CHECK(S) FAILED") . PHP_EOL;

exit($failed === 0 ? 0 : 1);
