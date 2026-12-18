<?php
/**
 * Integration test cho route thật POST /payos/webhook (gọi HTTP nội bộ qua service nginx).
 *
 * Chứng minh:
 *  - route được Magento nhận diện, không cần customer login
 *  - CSRF bypass hoạt động cho endpoint này
 *  - JSON hợp lệ -> 200, invoice được tạo
 *  - gửi lại -> 200 duplicate, không thêm invoice
 *  - GET -> 404 (Magento HttpMethodValidator chặn non-POST)
 *  - JSON sai -> 400, Content-Type sai -> 415, signature sai -> 400
 *  - response không lộ thông tin nội bộ
 *
 * Không gọi API payOS. Chạy trong container:
 *   docker compose exec -T php php app/code/Company/PayOS/Test/integration/verify_webhook_route.php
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
use Magento\Framework\HTTP\Client\CurlFactory;

const IT_BASE_URL = 'http://nginx';
const IT_HOST = 'localhost:8080';
const IT_WEBHOOK_PATH = '/payos/webhook';

$bootstrap = Bootstrap::create(BP, $_SERVER);
$om = $bootstrap->getObjectManager();
try {
    $om->get(\Magento\Framework\App\State::class)->setAreaCode('adminhtml');
} catch (\Throwable $e) {
}

$conn = $om->get(ResourceConnection::class)->getConnection();
$table = $conn->getTableName('company_payos_transaction');
$checksumKey = 'it-route-key-' . bin2hex(random_bytes(8));
$results = [];
$pass = static function (bool $ok, string $label) use (&$results): void {
    $results[] = ($ok ? 'PASS  ' : 'FAIL  ') . $label;
};

/**
 * @return array{status:int, body:string}
 */
$http = static function (string $method, string $body, string $contentType = 'application/json') use ($om): array {
    /** @var \Magento\Framework\HTTP\Client\Curl $client */
    $client = $om->get(CurlFactory::class)->create();
    $client->setHeaders([
        'Host' => IT_HOST,
        'Content-Type' => $contentType,
        'Accept' => 'application/json',
    ]);
    $client->setOption(CURLOPT_CONNECTTIMEOUT, 5);
    $client->setOption(CURLOPT_TIMEOUT, 30);
    if ($method === 'POST') {
        $client->post(IT_BASE_URL . IT_WEBHOOK_PATH, $body);
    } else {
        $client->get(IT_BASE_URL . IT_WEBHOOK_PATH);
    }

    return ['status' => (int)$client->getStatus(), 'body' => (string)$client->getBody()];
};

$writer = $om->get(WriterInterface::class);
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

    $orderRepository = $om->get(\Magento\Sales\Api\OrderRepositoryInterface::class);
    $order = $orderRepository->get($orderId);
    $amount = (int)$order->getBaseTotalDue();
    $orderCode = $om->get(OrderCodeResolver::class)->resolve($orderId, 4);
    $linkId = 'it-route-' . bin2hex(random_bytes(6));

    $transaction = $om->get(\Company\PayOS\Model\TransactionFactory::class)->create();
    $transaction->setData([
        'order_id' => $orderId,
        'order_increment_id' => $order->getIncrementId(),
        'order_code' => $orderCode,
        'payment_link_id' => $linkId,
        'amount' => $amount,
        'currency' => 'VND',
        'status' => Transaction::STATUS_PENDING,
        'attempt' => 4,
    ]);
    $om->get(TransactionRepository::class)->save($transaction);

    $payload = [
        'code' => '00',
        'desc' => 'success',
        'success' => true,
        'data' => [
            'orderCode' => $orderCode,
            'amount' => $amount,
            'currency' => 'VND',
            'paymentLinkId' => $linkId,
            'reference' => 'ITROUTE' . $orderCode,
            'code' => '00',
            'desc' => 'Success',
        ],
    ];
    $payload['signature'] = hash_hmac(
        'sha256',
        $om->get(Signature::class)->buildWebhookDataString($payload['data']),
        $checksumKey
    );

    /* ---------- 1. POST hợp lệ ---------- */
    $response = $http('POST', json_encode($payload));
    $decoded = json_decode($response['body'], true);
    $pass($response['status'] === 200, 'valid POST -> HTTP 200 (actual=' . $response['status'] . ')');
    $pass(($decoded['result'] ?? '') === 'paid', 'response result=paid (actual=' . ($decoded['result'] ?? 'n/a') . ')');

    $invoiceCount = (int)$conn->fetchOne(
        'SELECT COUNT(*) FROM ' . $conn->getTableName('sales_invoice') . ' WHERE order_id = ?',
        [$orderId]
    );
    $orderAfter = $om->get(\Magento\Sales\Model\OrderFactory::class)->create()->load($orderId);
    $pass($invoiceCount === 1, 'invoice created over HTTP (actual=' . $invoiceCount . ')');
    $pass($orderAfter->getState() === 'processing', 'order = processing (actual=' . $orderAfter->getState() . ')');

    $lastResult = (string)$conn->fetchOne(
        'SELECT last_result FROM ' . $table . ' WHERE order_code = ?',
        [$orderCode]
    );
    $pass($lastResult === 'paid', 'last_result=paid is stored for reconciliation (actual=' . $lastResult . ')');

    /* ---------- 2. POST lại (duplicate) ---------- */
    $response = $http('POST', json_encode($payload));
    $decoded = json_decode($response['body'], true);
    $invoiceCount2 = (int)$conn->fetchOne(
        'SELECT COUNT(*) FROM ' . $conn->getTableName('sales_invoice') . ' WHERE order_id = ?',
        [$orderId]
    );
    $pass($response['status'] === 200, 'repeated POST -> HTTP 200 (actual=' . $response['status'] . ')');
    $pass(($decoded['result'] ?? '') === 'duplicate', 'response result=duplicate (actual=' . ($decoded['result'] ?? 'n/a') . ')');
    $pass($invoiceCount2 === 1, 'no second invoice created (actual=' . $invoiceCount2 . ')');

    $lastResultDup = (string)$conn->fetchOne(
        'SELECT last_result FROM ' . $table . ' WHERE order_code = ?',
        [$orderCode]
    );
    $pass($lastResultDup === 'duplicate', 'last_result=duplicate after a repeated webhook (actual=' . $lastResultDup . ')');

    /* ---------- 3. GET ---------- */
    $response = $http('GET', '');
    $pass($response['status'] === 404, 'GET -> 404 do HttpMethodValidator (actual=' . $response['status'] . ')');
    $pass(!str_contains($response['body'], 'payOS webhook'), 'GET does not return the webhook JSON body');

    /* ---------- 4. JSON sai ---------- */
    $response = $http('POST', '{invalid-json');
    $pass($response['status'] === 400, 'JSON sai -> 400 (actual=' . $response['status'] . ')');

    /* ---------- 5. Content-Type sai ---------- */
    $response = $http('POST', json_encode($payload), 'text/plain');
    $pass($response['status'] === 415, 'Content-Type sai -> 415 (actual=' . $response['status'] . ')');

    /* ---------- 6. Signature sai ---------- */
    $badPayload = $payload;
    $badPayload['signature'] = str_repeat('a', 64);
    $response = $http('POST', json_encode($badPayload));
    $decoded = json_decode($response['body'], true);
    $invoiceCount3 = (int)$conn->fetchOne(
        'SELECT COUNT(*) FROM ' . $conn->getTableName('sales_invoice') . ' WHERE order_id = ?',
        [$orderId]
    );
    $pass($response['status'] === 400, 'signature sai -> 400 (actual=' . $response['status'] . ')');
    $pass(($decoded['result'] ?? '') === 'invalid_signature', 'response result=invalid_signature (actual=' . ($decoded['result'] ?? 'n/a') . ')');
    $pass(($decoded['success'] ?? null) === false, 'signature sai -> success=false');
    $pass($invoiceCount3 === 1, 'invalid signature creates no extra invoice (actual=' . $invoiceCount3 . ')');

    /* ---------- 7. Không lộ thông tin nội bộ ---------- */
    $leaked = false;
    foreach ([$response['body'], (string)json_encode($decoded)] as $bodyText) {
        foreach (['checksum', 'api_key', 'client_id', 'SQLSTATE', 'Exception'] as $needle) {
            if (stripos($bodyText, $needle) !== false) {
                $leaked = true;
            }
        }
    }
    $pass(!$leaked, 'response does not leak credentials or internal exceptions');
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
