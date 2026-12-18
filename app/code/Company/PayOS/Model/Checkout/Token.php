<?php
/**
 * Token truy cập trang redirect/return của payOS.
 *
 * Mục đích: khách không thể tự truyền order_id tuỳ ý để tạo payment link
 * hoặc xem trạng thái đơn của người khác. Token = HMAC-SHA256 trên
 * (entity_id|increment_id|store_id) với protect_code của chính order — là
 * secret Magento đã sinh cho order (dùng cho guest order view).
 */
declare(strict_types=1);

namespace Company\PayOS\Model\Checkout;

use Magento\Sales\Api\Data\OrderInterface;

class Token
{
    public function generate(OrderInterface $order): string
    {
        $secret = (string)$order->getProtectCode();
        if ($secret === '') {
            return '';
        }

        return hash_hmac('sha256', $this->message($order), $secret);
    }

    public function isValid(OrderInterface $order, string $token): bool
    {
        $expected = $this->generate($order);

        return $expected !== '' && $token !== '' && hash_equals($expected, $token);
    }

    private function message(OrderInterface $order): string
    {
        return (int)$order->getEntityId() . '|' . (string)$order->getIncrementId() . '|' . (int)$order->getStoreId();
    }
}
