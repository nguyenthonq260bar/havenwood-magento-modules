<?php
/**
 * Worker cho test concurrency: chạy 1 process riêng (DB connection riêng),
 * giữ row lock bằng cách sleep sau khi Magento native capture save xong.
 *
 * argv[1] = base64(json payload)
 * argv[2] = số giây sleep trong OrderRepository::save (sau khi save thật)
 *
 * In ra 1 dòng JSON: {"code":"paid|duplicate|..."}
 */
declare(strict_types=1);

require_once __DIR__ . '/../../../../../../app/bootstrap.php';

use Company\PayOS\Model\Api\Signature;
use Company\PayOS\Model\TransactionRepository;
use Company\PayOS\Model\Webhook\PayloadValidator;
use Company\PayOS\Model\Webhook\PaymentStatusEvaluator;
use Company\PayOS\Model\Webhook\WebhookProcessor;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\ResourceConnection;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\Data\OrderSearchResultInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Psr\Log\LoggerInterface;

class SleepingOrderRepository implements OrderRepositoryInterface
{
    private OrderRepositoryInterface $inner;

    private int $sleepSeconds;

    public function __construct(OrderRepositoryInterface $inner, int $sleepSeconds)
    {
        $this->inner = $inner;
        $this->sleepSeconds = $sleepSeconds;
    }

    public function save(OrderInterface $entity): OrderInterface
    {
        $result = $this->inner->save($entity);
        if ($this->sleepSeconds > 0) {
            sleep($this->sleepSeconds);
        }

        return $result;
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

$payload = json_decode(base64_decode((string)($argv[1] ?? ''), true), true);
$sleepSeconds = (int)($argv[2] ?? 0);

$bootstrap = Bootstrap::create(BP, $_SERVER);
$om = $bootstrap->getObjectManager();
try {
    $om->get(\Magento\Framework\App\State::class)->setAreaCode('adminhtml');
} catch (\Throwable $e) {
}

$processor = new WebhookProcessor(
    $om->get(Signature::class),
    new PayloadValidator(),
    $om->get(PaymentStatusEvaluator::class),
    $om->get(TransactionRepository::class),
    new SleepingOrderRepository($om->get(OrderRepositoryInterface::class), $sleepSeconds),
    $om->get(ResourceConnection::class),
    $om->get(LoggerInterface::class)
);

$result = $processor->process(is_array($payload) ? $payload : []);

echo json_encode(['code' => $result->getCode(), 'message' => $result->getMessage()]) . PHP_EOL;
