<?php
/**
 * Integration test Step 7: tạo payment link + redirect + return URL.
 *
 * KHÔNG gọi payOS thật. API được thay bằng mock server nội bộ (127.0.0.1:8097,
 * chạy bằng `php -S`, xem hướng dẫn trong docs hoặc lệnh trong output).
 * Không đổi credentials, không đổi config DB.
 *
 * Usage:
 *   php verify_payment_link_flow.php <orderIdA> <orderIdB> <orderIdC>
 */
declare(strict_types=1);

require_once __DIR__ . '/../../../../../../app/bootstrap.php';

use Company\PayOS\Model\Api\Client;
use Company\PayOS\Model\Api\PayloadBuilder;
use Company\PayOS\Model\Api\Signature;
use Company\PayOS\Model\Checkout\PaymentLinkManager;
use Company\PayOS\Model\Checkout\PaymentLinkResult;
use Company\PayOS\Model\Checkout\Token;
use Company\PayOS\Model\Config;
use Company\PayOS\Model\OrderCode\OrderCodeResolver;
use Company\PayOS\Model\Transaction;
use Company\PayOS\Model\TransactionFactory;
use Company\PayOS\Model\TransactionRepository;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\HTTP\Client\Curl;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Sales\Api\OrderRepositoryInterface;
use Psr\Log\LoggerInterface;

const IT_BASE_URL = 'http://nginx';
const IT_HOST = 'localhost:8080';
const MOCK_URL = 'http://127.0.0.1:8097';
const MOCK_MODE_FILE = '/tmp/payos_mock_mode';
const MOCK_CALLS_FILE = '/tmp/payos_mock_calls';

$bootstrap = Bootstrap::create(BP, $_SERVER);
$om = $bootstrap->getObjectManager();
try {
    $om->get(\Magento\Framework\App\State::class)->setAreaCode('frontend');
} catch (\Throwable $e) {
}

$orderA = (int)($argv[1] ?? 0);
$orderB = (int)($argv[2] ?? 0);
$orderC = (int)($argv[3] ?? 0);

$conn = $om->get(ResourceConnection::class)->getConnection();
$txnTable = $conn->getTableName('company_payos_transaction');
$invoiceTable = $conn->getTableName('sales_invoice');
$orderRepository = $om->get(OrderRepositoryInterface::class);
$transactionRepository = $om->get(TransactionRepository::class);
$logger = $om->get(LoggerInterface::class);

$results = [];
$pass = static function (bool $ok, string $label) use (&$results): void {
    $results[] = ($ok ? 'PASS  ' : 'FAIL  ') . $label;
};

$countCalls = static fn(): int => is_file(MOCK_CALLS_FILE)
    ? count(file(MOCK_CALLS_FILE, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES))
    : 0;

$resetCalls = static function (): void {
    @unlink(MOCK_CALLS_FILE);
};

$setMode = static function (string $mode): void {
    file_put_contents(MOCK_MODE_FILE, $mode);
};

/**
 * @return array{status:int, location:string, body:string, headers:string}
 */
$http = static function (string $url, ?array $post = null) use ($om): array {
    /** @var \Magento\Framework\HTTP\Client\Curl $client */
    $client = $om->get(\Magento\Framework\HTTP\Client\CurlFactory::class)->create();
    $client->setHeaders(['Host' => IT_HOST, 'Accept' => 'text/html,application/json']);
    $client->setOption(CURLOPT_CONNECTTIMEOUT, 5);
    $client->setOption(CURLOPT_TIMEOUT, 30);
    $client->setOption(CURLOPT_FOLLOWLOCATION, false);
    $client->setOption(CURLOPT_HEADER, true);
    if ($post !== null) {
        $client->setHeaders(['Host' => IT_HOST, 'Content-Type' => 'application/json', 'Accept' => 'application/json']);
        $client->post($url, json_encode($post));
    } else {
        $client->get($url);
    }
    $raw = (string)$client->getBody();
    $split = preg_split("/\r\n\r\n/", $raw, 2);
    $headers = (string)($split[0] ?? '');
    $body = (string)($split[1] ?? '');
    $location = '';
    if (preg_match('/^Location:\s*(.+)$/mi', $headers, $m) === 1) {
        $location = trim($m[1]);
    }

    return ['status' => (int)$client->getStatus(), 'location' => $location, 'body' => $body, 'headers' => $headers];
};

$rowsFor = static fn(int $orderId): array => $conn->fetchAll(
    'SELECT * FROM ' . $txnTable . ' WHERE order_id = ? ORDER BY transaction_id ASC',
    [$orderId]
);
$invoiceCount = static fn(int $orderId): int => (int)$conn->fetchOne(
    'SELECT COUNT(*) FROM ' . $invoiceTable . ' WHERE order_id = ?',
    [$orderId]
);

$localConfig = static function (int $timeout = 10, int $connectTimeout = 5) use ($om): Config {
    return new class (
        $om->get(ScopeConfigInterface::class),
        $om->get(EncryptorInterface::class),
        $timeout,
        $connectTimeout
    ) extends Config {
        private int $localTimeout;
        private int $localConnectTimeout;

        public function __construct(
            ScopeConfigInterface $scopeConfig,
            EncryptorInterface $encryptor,
            int $timeout,
            int $connectTimeout
        ) {
            parent::__construct($scopeConfig, $encryptor);
            $this->localTimeout = $timeout;
            $this->localConnectTimeout = $connectTimeout;
        }

        public function getApiBaseUrl(?int $storeId = null): string
        {
            return MOCK_URL;
        }

        public function getTimeout(?int $storeId = null): int
        {
            return $this->localTimeout;
        }

        public function getConnectTimeout(?int $storeId = null): int
        {
            return $this->localConnectTimeout;
        }
    };
};

$manager = static function (int $timeout = 10) use ($om, $localConfig, $logger): PaymentLinkManager {
    $config = $localConfig($timeout);

    return new PaymentLinkManager(
        $om->get(PayloadBuilder::class),
        new Client($config, $om->get(Curl::class), $om->get(Json::class), $logger),
        $om->get(TransactionRepository::class),
        $om->get(TransactionFactory::class),
        $om->get(OrderCodeResolver::class),
        $om->get(LockManagerInterface::class),
        $logger
    );
};

$run = static function (int $orderId, int $timeout = 10) use ($manager, $orderRepository): PaymentLinkResult {
    $order = $orderRepository->get($orderId);

    return $manager($timeout)->getOrCreate(
        $order,
        'https://shop.test/payos/checkout/return',
        'https://shop.test/payos/checkout/return?cancel=1'
    );
};

$token = $om->get(Token::class);

try {
    if ($orderA < 1 || $orderB < 1 || $orderC < 1) {
        throw new RuntimeException('Usage: verify_payment_link_flow.php <orderIdA> <orderIdB> <orderIdC>');
    }

    /* ---------- 1. Tạo link thành công ---------- */
    $resetCalls();
    $setMode('success');
    $r = $run($orderA);
    $rows = $rowsFor($orderA);
    $pass($r->getState() === PaymentLinkResult::CREATED, '1. link created successfully => ' . $r->getState());
    $pass($countCalls() === 1, '1. mock API called exactly once (actual=' . $countCalls() . ')');
    $pass(count($rows) === 1, '1. exactly one transaction exists (actual=' . count($rows) . ')');
    $pass(
        count($rows) === 1
            && (string)$rows[0]['status'] === Transaction::STATUS_PENDING
            && (string)$rows[0]['last_result'] === PaymentLinkManager::LAST_LINK_CREATED
            && ((string)$rows[0]['checkout_url']) !== ''
            && ((string)$rows[0]['payment_link_id']) !== '',
        '1. transaction PENDING + checkout_url + payment_link_id + last_result=link_created'
    );
    $orderAObj = $orderRepository->get($orderA);
    $pass(
        count($rows) === 1 && (int)$rows[0]['amount'] === (int)$orderAObj->getGrandTotal(),
        '1. amount comes from the order (' . ($rows[0]['amount'] ?? '?') . ')'
    );
    $pass((string)$orderAObj->getState() === 'pending_payment', '1. order remains pending_payment (no auto paid)');
    $pass($invoiceCount($orderA) === 0, '1. no invoice created');

    /* ---------- 2. Refresh / gọi lại: tái sử dụng link ---------- */
    $callsBefore = $countCalls();
    $r = $run($orderA);
    $pass($r->getState() === PaymentLinkResult::REUSED, '2. refresh => ' . $r->getState());
    $pass($countCalls() === $callsBefore, '2. API is not called again');
    $pass(count($rowsFor($orderA)) === 1, '2. no duplicate transaction created');

    /* ---------- Redirect controller: dùng lại link, không gọi API ---------- */
    $tokenA = $token->generate($orderAObj);
    $redirectUrl = IT_BASE_URL . '/payos/checkout/redirect?order=' . $orderA . '&token=' . urlencode($tokenA);
    $res = $http($redirectUrl);
    $storedUrl = (string)$rows[0]['checkout_url'];
    $pass($res['status'] === 302, 'redirect controller => 302 (actual=' . $res['status'] . ')');
    $pass($res['location'] === $storedUrl, 'redirect controller => stored checkoutUrl is used');
    $pass($countCalls() === $callsBefore, 'redirect controller does not call the API (reuses the existing link)');

    $badTokenUrl = IT_BASE_URL . '/payos/checkout/redirect?order=' . $orderA . '&token=deadbeef';
    $res = $http($badTokenUrl);
    $pass($res['status'] === 302 && preg_match('#/payos/checkout/redirect#', $res['location']) !== 1, 'redirect controller: invalid token => home page, no link created');

    /* ---------- 3. Return URL: truy cập nhiều lần + tham số giả ---------- */
    $returnUrl = IT_BASE_URL . '/payos/checkout/return?order=' . $orderA . '&token=' . urlencode($tokenA);
    $before = $rowsFor($orderA);
    $okRepeats = true;
    for ($i = 0; $i < 3; $i++) {
        $res = $http($returnUrl);
        $okRepeats = $okRepeats && $res['status'] === 200;
    }
    $pass($okRepeats, '3. return URL can be opened repeatedly (3x HTTP 200)');
    $pass($rowsFor($orderA) == $before, '3. return URL does not change the transaction');
    $pass($invoiceCount($orderA) === 0, '3. return URL does not create an invoice');
    $stateOf = static fn(int $orderId): string => (string)$conn->fetchOne(
        'SELECT state FROM ' . $conn->getTableName('sales_order') . ' WHERE entity_id = ?',
        [$orderId]
    );
    $pass($stateOf($orderA) === 'pending_payment', '3. return URL does not change the order state');

    $forged = $returnUrl . '&status=PAID&code=00&success=true&signature=fake';
    $res = $http($forged);
    $pass($res['status'] === 200, '3. return URL with a fake success parameter => still 200');
    $pass($invoiceCount($orderA) === 0, '3. fake success parameter does NOT create an invoice');
    $pass($stateOf($orderA) === 'pending_payment', '3. fake success parameter does NOT mark the order as paid');
    $pass(
        stripos($res['body'], 'Payment confirmed') === false,
        '3. return page does not show "paid" before the webhook arrives'
    );

    /* ---------- 4. Concurrency: 2 process cùng order ---------- */
    $conn->delete($txnTable, ['order_id = ?' => $orderC]);
    $resetCalls();
    $setMode('delay');
    $worker = __DIR__ . '/payment_link_worker.php';
    $cmd = 'php ' . escapeshellarg($worker) . ' ' . $orderC . ' ' . escapeshellarg(MOCK_URL) . ' 10';
    $descriptors = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $p1 = proc_open($cmd, $descriptors, $pipes1);
    $p2 = proc_open($cmd, $descriptors, $pipes2);
    $out1 = stream_get_contents($pipes1[1]);
    $out2 = stream_get_contents($pipes2[1]);
    fclose($pipes1[1]);
    fclose($pipes1[2]);
    fclose($pipes2[1]);
    fclose($pipes2[2]);
    proc_close($p1);
    proc_close($p2);

    $states = [];
    foreach ([$out1, $out2] as $out) {
        $decoded = json_decode(trim((string)$out), true);
        $states[] = is_array($decoded) ? (string)($decoded['state'] ?? '') : '';
    }
    sort($states);
    $rowCountC = count($rowsFor($orderC));
    $pass($countCalls() === 1, '4. two concurrent requests => mock API called only once (actual=' . $countCalls() . ')');
    $pass($rowCountC === 1, '4. only one transaction created (actual=' . $rowCountC . ')');
    $pass(
        !in_array('', $states, true) && !in_array(PaymentLinkResult::ERROR, $states, true),
        '4. both requests return a valid result (' . implode(',', $states) . ')'
    );

    /* ---------- 5. Các lỗi API (dùng order B) ---------- */
    $failureCases = [
        ['401', PaymentLinkResult::FAILED, Transaction::STATUS_FAILED, PaymentLinkManager::LAST_CREDENTIALS_REJECTED],
        ['429', PaymentLinkResult::FAILED, Transaction::STATUS_FAILED, PaymentLinkManager::LAST_RATE_LIMITED],
        ['500', PaymentLinkResult::UNKNOWN, Transaction::STATUS_PENDING, PaymentLinkManager::LAST_SERVER_ERROR],
        ['invalid_json', PaymentLinkResult::UNKNOWN, Transaction::STATUS_PENDING, PaymentLinkManager::LAST_INVALID_RESPONSE],
        ['missing_checkout', PaymentLinkResult::UNKNOWN, Transaction::STATUS_PENDING, PaymentLinkManager::LAST_MISSING_LINK],
        ['missing_link', PaymentLinkResult::UNKNOWN, Transaction::STATUS_PENDING, PaymentLinkManager::LAST_MISSING_LINK],
    ];
    $caseNo = 5;
    foreach ($failureCases as [$mode, $expectedState, $expectedStatus, $expectedResult]) {
        $conn->delete($txnTable, ['order_id = ?' => $orderB]);
        $resetCalls();
        $setMode($mode);
        $result = $run($orderB);
        $rows = $rowsFor($orderB);
        $pass(
            $result->getState() === $expectedState
                && count($rows) === 1
                && (string)$rows[0]['status'] === $expectedStatus
                && (string)$rows[0]['last_result'] === $expectedResult
                && ((string)$rows[0]['checkout_url']) === '',
            $caseNo . '. mode=' . $mode . ' => ' . $result->getState()
                . ' / ' . ($rows[0]['status'] ?? '?') . ' / ' . ($rows[0]['last_result'] ?? '?')
        );
        $caseNo++;
    }

    /* ---------- 6. Timeout (không retry) ---------- */
    $conn->delete($txnTable, ['order_id = ?' => $orderB]);
    $resetCalls();
    $setMode('delay');
    $result = $run($orderB, 1);
    $rows = $rowsFor($orderB);
    $pass(
        $result->getState() === PaymentLinkResult::UNKNOWN
            && (string)$rows[0]['last_result'] === PaymentLinkManager::LAST_TIMEOUT,
        '6. timeout => ' . $result->getState() . ' / ' . ($rows[0]['last_result'] ?? '?')
    );

    $callsAfterTimeout = $countCalls();
    $result = $run($orderB, 1);
    $pass(
        $result->getState() === PaymentLinkResult::UNKNOWN && $countCalls() === $callsAfterTimeout,
        '6. retry after timeout does NOT call the API again'
    );

    /* ---------- 7. Lỗi dứt điểm được phép attempt mới ---------- */
    $conn->delete($txnTable, ['order_id = ?' => $orderB]);
    $setMode('401');
    $resetCalls();
    $run($orderB);
    $setMode('success');
    $result = $run($orderB);
    $rows = $rowsFor($orderB);
    $pass(
        $result->getState() === PaymentLinkResult::CREATED && count($rows) === 2
            && (int)$rows[1]['attempt'] === 2,
        '7. after 401, the customer retries => attempt 2 is created (' . $result->getState() . ')'
    );
    $conn->delete($txnTable, ['order_id = ?' => $orderB]);

    /* ---------- 8. Webhook đến trước Return URL ---------- */
    $setMode('success');
    $r = $run($orderA);
    $rowA = $rowsFor($orderA)[0] ?? null;
    $pass($rowA !== null && $r->getState() === PaymentLinkResult::REUSED, '8. order A already has a link to receive the webhook');

    $orderAObj = $orderRepository->get($orderA);
    $checksumKey = $om->get(Config::class)->getChecksumKey();
    $data = [
        'orderCode' => (int)$rowA['order_code'],
        'amount' => (int)$rowA['amount'],
        'description' => 'DH' . substr((string)$orderAObj->getIncrementId(), -7),
        'accountNumber' => '12345678',
        'reference' => 'S7REF' . $rowA['order_code'],
        'transactionDateTime' => date('Y-m-d H:i:s'),
        'currency' => 'VND',
        'paymentLinkId' => (string)$rowA['payment_link_id'],
        'code' => '00',
        'desc' => 'Success',
        'counterAccountBankId' => '',
        'counterAccountName' => '',
        'counterAccountNumber' => '',
        'virtualAccountName' => '',
        'virtualAccountNumber' => '',
    ];
    $payload = [
        'code' => '00',
        'desc' => 'success',
        'success' => true,
        'data' => $data,
        'signature' => hash_hmac(
            'sha256',
            $om->get(Signature::class)->buildWebhookDataString($data),
            $checksumKey
        ),
    ];
    $res = $http(IT_BASE_URL . '/payos/webhook', $payload);
    $decoded = json_decode($res['body'], true);
    $pass($res['status'] === 200 && ($decoded['result'] ?? '') === 'paid', '8. webhook => paid (http=' . $res['status'] . ')');
    $pass($invoiceCount($orderA) === 1, '8. webhook creates exactly one invoice');
    $pass($stateOf($orderA) === 'processing', '8. order state => processing');

    $res = $http($returnUrl);
    $pass($res['status'] === 200 && stripos($res['body'], 'Payment confirmed') !== false, '8. return URL after the webhook shows paid');
    $pass($invoiceCount($orderA) === 1, '8. reopening the return URL creates no additional invoice');

    /* ---------- 9. Bank transfer vẫn tắt, COD không bị ảnh hưởng ---------- */
    $bankActive = (string)$conn->fetchOne(
        'SELECT value FROM ' . $conn->getTableName('core_config_data') . ' WHERE path = ? AND scope = ?',
        ['payment/banktransfer/active', 'default']
    );
    $pass($bankActive === '0', '9. banktransfer remains inactive (actual=' . var_export($bankActive, true) . ')');
} catch (\Throwable $e) {
    $pass(false, 'EXCEPTION: ' . get_class($e) . ': ' . $e->getMessage());
}

echo PHP_EOL;
foreach ($results as $line) {
    echo $line . PHP_EOL;
}
$failed = count(array_filter($results, static fn(string $l): bool => str_starts_with($l, 'FAIL')));
echo PHP_EOL . ($failed === 0 ? 'ALL CHECKS PASSED' : $failed . ' CHECK(S) FAILED') . PHP_EOL;
exit($failed === 0 ? 0 : 1);
