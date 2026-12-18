<?php
/**
 * Integration test: order currency USD → payOS amount VND (theo payment/payos/vnd_rate),
 * webhook VND → invoice/capture bằng USD.
 *
 * Không gọi payOS thật: cần mock server nội bộ (mặc định http://127.0.0.1:8097)
 * trả {"code":"00","data":{"checkoutUrl":...,"paymentLinkId":...,"amount":...}}.
 *
 * Usage:
 *   php verify_usd_currency_flow.php <orderIdPaid> <orderIdMismatch> [rate]
 *
 * Hai order phải: payment method payos, state pending_payment, currency != VND.
 * Script tạo transaction + invoice thật trong DB dev (không cleanup).
 */
declare(strict_types=1);

require_once __DIR__ . '/../../../../../../app/bootstrap.php';

use Company\PayOS\Model\Api\Client;
use Company\PayOS\Model\Api\PayloadBuilder;
use Company\PayOS\Model\Api\Signature;
use Company\PayOS\Model\Checkout\PaymentLinkManager;
use Company\PayOS\Model\Checkout\VndAmountResolver;
use Company\PayOS\Model\Config;
use Company\PayOS\Model\OrderCode\OrderCodeResolver;
use Company\PayOS\Model\TransactionFactory;
use Company\PayOS\Model\TransactionRepository;
use Company\PayOS\Model\Webhook\WebhookProcessor;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\HTTP\Client\Curl;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Sales\Api\OrderRepositoryInterface;
use Psr\Log\LoggerInterface;

const MOCK_URL = 'http://127.0.0.1:8097';

$bootstrap = Bootstrap::create(BP, $_SERVER);
$om = $bootstrap->getObjectManager();
try {
    $om->get(\Magento\Framework\App\State::class)->setAreaCode('frontend');
} catch (\Throwable $e) {
}

$orderId = (int)($argv[1] ?? 0);
$orderIdMismatch = (int)($argv[2] ?? 0);
$rate = (float)($argv[3] ?? 0);

$conn = $om->get(ResourceConnection::class)->getConnection();
$orderRepository = $om->get(OrderRepositoryInterface::class);
$transactionRepository = $om->get(TransactionRepository::class);
$logger = $om->get(LoggerInterface::class);
$results = [];
$pass = static function (bool $ok, string $label) use (&$results): void {
    $results[] = ($ok ? 'PASS  ' : 'FAIL  ') . $label;
};

$localConfig = new class ($om->get(ScopeConfigInterface::class), $om->get(EncryptorInterface::class)) extends Config {
    public function getApiBaseUrl(?int $storeId = null): string
    {
        return MOCK_URL;
    }
};

$manager = new PaymentLinkManager(
    $om->get(PayloadBuilder::class),
    $om->get(VndAmountResolver::class),
    new Client($localConfig, $om->get(Curl::class), $om->get(Json::class), $logger),
    $transactionRepository,
    $om->get(TransactionFactory::class),
    $om->get(OrderCodeResolver::class),
    $om->get(LockManagerInterface::class),
    $logger
);

try {
    if ($orderId < 1 || $orderIdMismatch < 1 || $rate <= 0) {
        throw new RuntimeException('Usage: verify_usd_currency_flow.php <orderIdPaid> <orderIdMismatch> <rate>');
    }

    $order = $orderRepository->get($orderId);
    $pass(strtoupper((string)$order->getOrderCurrencyCode()) !== 'VND', 'order ' . $orderId . ' không dùng VND');
    $pass((string)$order->getState() === 'pending_payment', 'order ' . $orderId . ' pending_payment');

    $result = $manager->getOrCreate($order, 'https://shop.test/payos/return', 'https://shop.test/payos/cancel');
    $pass($result->getState() === 'created', 'tạo link VND từ order ' . $order->getOrderCurrencyCode() . ' => ' . $result->getState());

    $transaction = $transactionRepository->getLatestByOrderId($orderId);
    $expected = (int)round((float)$order->getGrandTotal() * $rate);
    $pass($transaction !== null && (int)$transaction->getAmount() === $expected, 'amount VND = total x rate (' . $expected . ')');
    $pass($transaction !== null && (string)$transaction->getCurrency() === 'VND', 'transaction currency VND');
    $pass($transaction !== null && (float)$transaction->getVndRate() === $rate, 'transaction lưu vnd_rate');
    $pass(
        strtoupper((string)$orderRepository->get($orderId)->getOrderCurrencyCode()) !== 'VND',
        'order vẫn giữ currency gốc sau khi tạo link'
    );

    $checksum = $om->get(Config::class)->getChecksumKey();
    $signature = $om->get(Signature::class);

    $webhookData = [
        'orderCode' => (int)$transaction->getOrderCode(),
        'amount' => (int)$transaction->getAmount(),
        'description' => 'DH' . substr((string)$order->getIncrementId(), -7),
        'accountNumber' => '12345678',
        'reference' => 'USDREF' . $transaction->getOrderCode(),
        'transactionDateTime' => date('Y-m-d H:i:s'),
        'currency' => 'VND',
        'paymentLinkId' => (string)$transaction->getPaymentLinkId(),
        'code' => '00',
        'desc' => 'ok',
        'counterAccountBankId' => '',
        'counterAccountName' => '',
        'counterAccountNumber' => '',
        'virtualAccountName' => '',
        'virtualAccountNumber' => '',
    ];
    $webhook = $om->get(WebhookProcessor::class)->process([
        'code' => '00',
        'desc' => 'success',
        'success' => true,
        'data' => $webhookData,
        'signature' => hash_hmac('sha256', $signature->buildWebhookDataString($webhookData), $checksum),
    ]);
    $pass($webhook->getCode() === 'paid', 'webhook VND => ' . $webhook->getCode());

    $order = $orderRepository->get($orderId);
    $pass((string)$order->getState() === 'processing', 'order ' . $orderId . ' => processing');
    $invoice = $conn->fetchRow(
        'SELECT grand_total FROM ' . $conn->getTableName('sales_invoice') . ' WHERE order_id = ?',
        [$orderId]
    );
    $pass($invoice !== false && abs((float)$invoice['grand_total'] - (float)$order->getGrandTotal()) < 0.01, 'invoice total theo currency order');
    $capture = (int)$conn->fetchOne(
        'SELECT COUNT(*) FROM ' . $conn->getTableName('sales_payment_transaction')
        . ' WHERE order_id = ? AND txn_type = ?',
        [$orderId, 'capture']
    );
    $pass($capture === 1, '1 capture transaction');

    /* ---- amount gửi sai (USD thay vì VND) => không invoice ---- */
    $orderMismatch = $orderRepository->get($orderIdMismatch);
    $manager->getOrCreate($orderMismatch, 'https://shop.test/payos/return', 'https://shop.test/payos/cancel');
    $transaction2 = $transactionRepository->getLatestByOrderId($orderIdMismatch);
    $badData = $webhookData;
    $badData['orderCode'] = (int)$transaction2->getOrderCode();
    $badData['paymentLinkId'] = (string)$transaction2->getPaymentLinkId();
    $badData['amount'] = (int)$orderMismatch->getGrandTotal();
    $badData['reference'] = 'USDBAD' . $transaction2->getOrderCode();
    $bad = $om->get(WebhookProcessor::class)->process([
        'code' => '00',
        'desc' => 'success',
        'success' => true,
        'data' => $badData,
        'signature' => hash_hmac('sha256', $signature->buildWebhookDataString($badData), $checksum),
    ]);
    $pass(
        in_array($bad->getCode(), ['transaction_amount_mismatch', 'order_amount_mismatch'], true),
        'amount sai => ' . $bad->getCode()
    );
    $invoices = (int)$conn->fetchOne(
        'SELECT COUNT(*) FROM ' . $conn->getTableName('sales_invoice') . ' WHERE order_id = ?',
        [$orderIdMismatch]
    );
    $pass($invoices === 0, 'không tạo invoice khi amount sai');
    $pass(
        (string)$orderRepository->get($orderIdMismatch)->getState() === 'pending_payment',
        'order ' . $orderIdMismatch . ' vẫn pending_payment'
    );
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
