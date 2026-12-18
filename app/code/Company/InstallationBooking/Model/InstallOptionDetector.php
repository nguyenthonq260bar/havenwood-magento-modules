<?php
/**
 * Detects whether a quote/order contains the installation service option.
 */
declare(strict_types=1);

namespace Company\InstallationBooking\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Quote\Model\Quote;
use Magento\Sales\Api\Data\OrderInterface;

class InstallOptionDetector
{
    /**
     * @var int[]|null
     */
    private ?array $installOptionIds = null;

    /**
     * @param Config $config
     * @param ResourceConnection $resourceConnection
     */
    public function __construct(
        private readonly Config $config,
        private readonly ResourceConnection $resourceConnection
    ) {
    }

    /**
     * @param Quote $quote
     * @return bool
     */
    public function quoteHasInstallItem(Quote $quote): bool
    {
        $installIds = $this->getInstallOptionIds();
        if (!$installIds) {
            return false;
        }

        foreach ($quote->getAllVisibleItems() as $item) {
            $optionIds = $item->getOptionByCode('option_ids');
            if (!$optionIds || !$optionIds->getValue()) {
                continue;
            }

            $ids = array_map('intval', explode(',', (string)$optionIds->getValue()));
            if (array_intersect($ids, $installIds)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param OrderInterface $order
     * @return bool
     */
    public function orderHasInstallItem(OrderInterface $order): bool
    {
        $installIds = $this->getInstallOptionIds();
        if (!$installIds) {
            return false;
        }

        foreach ($order->getAllVisibleItems() ?: [] as $item) {
            $buyRequest = $item->getProductOptionByCode('info_buyRequest');
            if (!is_array($buyRequest) || empty($buyRequest['options'])) {
                continue;
            }

            $ids = array_map('intval', array_keys($buyRequest['options']));
            if (array_intersect($ids, $installIds)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return int[]
     */
    private function getInstallOptionIds(): array
    {
        if ($this->installOptionIds !== null) {
            return $this->installOptionIds;
        }

        $connection = $this->resourceConnection->getConnection();
        $select = $connection->select()
            ->from($this->resourceConnection->getTableName('catalog_product_option'), ['option_id'])
            ->where('sku = ?', $this->config->getInstallOptionSku());

        $this->installOptionIds = array_map('intval', $connection->fetchCol($select));

        return $this->installOptionIds;
    }
}
