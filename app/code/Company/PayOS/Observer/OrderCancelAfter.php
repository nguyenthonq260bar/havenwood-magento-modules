<?php
/**
 * Observer: order bị cancel → huỷ payOS payment link (nếu có và còn PENDING).
 * Không ảnh hưởng order không dùng payOS hoặc giao dịch đã PAID.
 */
declare(strict_types=1);

namespace Company\PayOS\Observer;

use Company\PayOS\Model\Cancellation\CancelPaymentLink;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Psr\Log\LoggerInterface;

class OrderCancelAfter implements ObserverInterface
{
    /**
     * @param CancelPaymentLink $cancelPaymentLink
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly CancelPaymentLink $cancelPaymentLink,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        $order = $observer->getEvent()->getOrder();
        if (!$order instanceof OrderInterface) {
            return;
        }

        try {
            $this->cancelPaymentLink->execute($order);
        } catch (\Throwable $exception) {
            $this->logger->error(
                'payOS cancel link observer failed: ' . $exception->getMessage(),
                ['order_id' => (int)$order->getEntityId()]
            );
        }
    }
}
