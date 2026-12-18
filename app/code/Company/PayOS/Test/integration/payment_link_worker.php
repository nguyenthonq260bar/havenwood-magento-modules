<?php
/**
 * Worker cho test đồng thời tạo payment link (mock server nội bộ).
 *
 * Usage: php payment_link_worker.php <orderId> [baseUrl] [timeout]
 */
declare(strict_types=1);

require_once __DIR__ . '/../../../../../../app/bootstrap.php';

use Company\PayOS\Model\Api\Client;
use Company\PayOS\Model\Api\PayloadBuilder;
use Company\PayOS\Model\Checkout\PaymentLinkManager;
use Company\PayOS\Model\Config;
use Company\PayOS\Model\OrderCode\OrderCodeResolver;
use Company\PayOS\Model\TransactionFactory;
use Company\PayOS\Model\TransactionRepository;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\HTTP\Client\Curl;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Sales\Api\OrderRepositoryInterface;
use Psr\Log\LoggerInterface;

$orderId = (int)($argv[1] ?? 0);
$baseUrl = (string)($argv[2] ?? 'http://127.0.0.1:8097');
$timeout = (int)($argv[3] ?? 10);

$bootstrap = Bootstrap::create(BP, $_SERVER);
$om = $bootstrap->getObjectManager();
try {
    $om->get(\Magento\Framework\App\State::class)->setAreaCode('frontend');
} catch (\Throwable $e) {
}

$config = new class ($om->get(ScopeConfigInterface::class), $om->get(EncryptorInterface::class), $baseUrl, $timeout) extends Config {
    private string $localBaseUrl;
    private int $localTimeout;

    public function __construct(
        ScopeConfigInterface $scopeConfig,
        EncryptorInterface $encryptor,
        string $localBaseUrl,
        int $localTimeout
    ) {
        parent::__construct($scopeConfig, $encryptor);
        $this->localBaseUrl = $localBaseUrl;
        $this->localTimeout = $localTimeout;
    }

    public function getApiBaseUrl(?int $storeId = null): string
    {
        return $this->localBaseUrl;
    }

    public function getTimeout(?int $storeId = null): int
    {
        return $this->localTimeout;
    }

    public function getConnectTimeout(?int $storeId = null): int
    {
        return $this->localTimeout;
    }
};

$logger = $om->get(LoggerInterface::class);

$manager = new PaymentLinkManager(
    $om->get(PayloadBuilder::class),
    new Client($config, $om->get(Curl::class), $om->get(Json::class), $logger),
    $om->get(TransactionRepository::class),
    $om->get(TransactionFactory::class),
    $om->get(OrderCodeResolver::class),
    $om->get(LockManagerInterface::class),
    $logger
);

$order = $om->get(OrderRepositoryInterface::class)->get($orderId);
$result = $manager->getOrCreate(
    $order,
    'https://shop.test/payos/checkout/return',
    'https://shop.test/payos/checkout/return?cancel=1'
);

echo json_encode(['state' => $result->getState(), 'message' => $result->getMessage()]);
