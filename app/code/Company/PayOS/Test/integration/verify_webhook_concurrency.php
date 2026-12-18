<?php
/**
 * Test concurrency THẬT: 2 process riêng (2 DB connection), cùng xử lý 1 orderCode.
 *
 * Worker A giữ row lock ~3s sau khi Magento native capture save xong; worker B được start
 * 0.5s sau đó nên phải chờ lock và xử lý theo trạng thái A đã commit.
 *
 * Chạy trong container (KHÔNG gọi API payOS):
 *   docker compose exec -T php php app/code/Company/PayOS/Test/integration/verify_webhook_concurrency.php
 */
declare(strict_types=1);

require_once __DIR__ . '/../../../../../../app/bootstrap.php';

use Company\PayOS\Model\Api\Signature;
use Company\PayOS\Model\Config;
use Company\PayOS\Model\OrderCode\OrderCodeResolver;
use Company\PayOS\Model\Transaction;
use Company\PayOS\Model\TransactionRepository;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\App\ResourceConnection;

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
$orderCode = 0;
$orderId = 0;

/**
 * @return array{out:string,err:string,code:int}
 */
$runWorker = static function (string $payloadBase64, int $sleepSeconds, int $timeoutSeconds = 90): array {
    $command = [PHP_BINARY, __DIR__ . '/webhook_concurrent_worker.php', $payloadBase64, (string)$sleepSeconds];
    $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) {
        return ['out' => '', 'err' => 'cannot start worker', 'code' => -1];
    }
    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);

    $out = '';
    $err = '';
    $deadline = time() + $timeoutSeconds;
    while (true) {
        $out .= (string)stream_get_contents($pipes[1]);
        $err .= (string)stream_get_contents($pipes[2]);
        $status = proc_get_status($process);
        if (!$status['running']) {
            $out .= (string)stream_get_contents($pipes[1]);
            $err .= (string)stream_get_contents($pipes[2]);
            break;
        }
        if (time() > $deadline) {
            proc_terminate($process, 9);
            $err .= ' worker timeout';
            break;
        }
        usleep(50000);
    }
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exit = proc_close($process);

    return ['out' => $out, 'err' => $err, 'code' => $exit];
};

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

    $orderRepository = $om->get(\Magento\Sales\Api\OrderRepositoryInterface::class);
    $order = $orderRepository->get($orderId);
    $amount = (int)$order->getBaseTotalDue();
    $orderCode = $om->get(OrderCodeResolver::class)->resolve($orderId, 3);
    $linkId = 'it-concurrent-' . bin2hex(random_bytes(6));

    $transaction = $om->get(\Company\PayOS\Model\TransactionFactory::class)->create();
    $transaction->setData([
        'order_id' => $orderId,
        'order_increment_id' => $order->getIncrementId(),
        'order_code' => $orderCode,
        'payment_link_id' => $linkId,
        'amount' => $amount,
        'currency' => 'VND',
        'status' => Transaction::STATUS_PENDING,
        'attempt' => 3,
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
            'currency' => 'VND',
            'paymentLinkId' => $linkId,
            'reference' => 'ITCONC' . $orderCode,
            'code' => '00',
            'desc' => 'Success',
        ],
    ];
    $payload['signature'] = hash_hmac(
        'sha256',
        $om->get(Signature::class)->buildWebhookDataString($payload['data']),
        $checksumKey
    );
    $payloadBase64 = base64_encode(json_encode($payload));

    // Start worker A (giữ lock ~3s), sau đó 0.5s start worker B.
    $commandA = [PHP_BINARY, __DIR__ . '/webhook_concurrent_worker.php', $payloadBase64, '3'];
    $procA = proc_open($commandA, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipesA);
    $pass(is_resource($procA), 'start worker A');
    usleep(500000);
    $commandB = [PHP_BINARY, __DIR__ . '/webhook_concurrent_worker.php', $payloadBase64, '0'];
    $procB = proc_open($commandB, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipesB);
    $pass(is_resource($procB), 'start worker B');

    $collect = static function ($proc, array $pipes, int $timeout = 90): array {
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $out = '';
        $err = '';
        $deadline = time() + $timeout;
        while (true) {
            $out .= (string)stream_get_contents($pipes[1]);
            $err .= (string)stream_get_contents($pipes[2]);
            $status = proc_get_status($proc);
            if (!$status['running']) {
                $out .= (string)stream_get_contents($pipes[1]);
                $err .= (string)stream_get_contents($pipes[2]);
                break;
            }
            if (time() > $deadline) {
                proc_terminate($proc, 9);
                $err .= ' worker timeout';
                break;
            }
            usleep(50000);
        }
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($proc);

        return ['out' => $out, 'err' => $err, 'code' => $exit];
    };

    $resultA = $collect($procA, $pipesA);
    $resultB = $collect($procB, $pipesB);

    $decode = static function (array $r): ?array {
        foreach (array_reverse(preg_split('/\R/', trim($r['out'])) ?: []) as $line) {
            $decoded = json_decode($line, true);
            if (is_array($decoded) && isset($decoded['code'])) {
                return $decoded;
            }
        }
        return null;
    };
    $codeA = $decode($resultA)['code'] ?? null;
    $codeB = $decode($resultB)['code'] ?? null;

    $pass($codeA !== null && $codeB !== null, 'both workers returned a result (' . $codeA . ' / ' . $codeB . ')');
    $codes = [$codeA, $codeB];
    sort($codes);
    $pass($codes === ['duplicate', 'paid'], 'exactly 1 PAID + 1 DUPLICATE (actual=' . implode(',', array_map('strval', $codes)) . ')');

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

    $pass($invoiceCount === 1, 'exactly one invoice exists (actual=' . $invoiceCount . ')');
    $pass($captureCount === 1, 'exactly one capture transaction exists (actual=' . $captureCount . ')');
    $pass($savedTxn !== null && $savedTxn->getStatus() === Transaction::STATUS_PAID, 'transaction = PAID (actual=' . ($savedTxn?->getStatus() ?? 'null') . ')');
    $pass($orderAfter->getState() === 'processing', 'order = processing (actual=' . $orderAfter->getState() . ')');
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
