<?php
/**
 * Decides whether an order/quote is allowed to request installation service.
 *
 * Two modes (Stores > Configuration > Installation Booking):
 *  - "require install option" = No (default): the customer opts in at checkout,
 *    the widget is available for every order. This is the only mode that works
 *    for configurable/bundle products, because Magento does not carry parent
 *    custom options down to the child item.
 *  - "require install option" = Yes: only carts containing a product custom
 *    option with the configured SKU (INSTALL) can request installation.
 */
declare(strict_types=1);

namespace Company\InstallationBooking\Model;

use Magento\Quote\Model\Quote;
use Magento\Sales\Api\Data\OrderInterface;

class Eligibility
{
    /**
     * @param Config $config
     * @param InstallOptionDetector $detector
     */
    public function __construct(
        private readonly Config $config,
        private readonly InstallOptionDetector $detector
    ) {
    }

    /**
     * @param Quote $quote
     * @return bool
     */
    public function isAvailableForQuote(Quote $quote): bool
    {
        if (!$this->config->isEnabled((int)$quote->getStoreId())) {
            return false;
        }

        if ($this->config->isInstallOptionRequired()) {
            return $this->detector->quoteHasInstallItem($quote);
        }

        return $quote->getAllVisibleItems() !== [];
    }

    /**
     * @param OrderInterface $order
     * @return bool
     */
    public function isAvailableForOrder(OrderInterface $order): bool
    {
        if (!$this->config->isEnabled((int)$order->getStoreId())) {
            return false;
        }

        if (!$this->config->isInstallOptionRequired()) {
            // Không thể suy ra khách có muốn lắp đặt hay không nếu không có product option.
            return false;
        }

        return $this->detector->orderHasInstallItem($order);
    }
}
