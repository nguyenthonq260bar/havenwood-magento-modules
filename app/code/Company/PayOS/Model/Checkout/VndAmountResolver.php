<?php
/**
 * Quy đổi grand total của order sang VND để gửi payOS.
 *
 * - Order currency VND: dùng nguyên grand total (phải là số nguyên).
 * - Currency khác (USD...): dùng tỷ giá cấu hình payment/payos/vnd_rate.
 * Magento vẫn giữ nguyên currency của order; chỉ amount gửi payOS là VND.
 */
declare(strict_types=1);

namespace Company\PayOS\Model\Checkout;

use Company\PayOS\Model\Api\Exception\InvalidPayloadException;
use Company\PayOS\Model\Config;
use Magento\Sales\Api\Data\OrderInterface;

class VndAmountResolver
{
    public const VND = 'VND';

    private Config $config;

    public function __construct(Config $config)
    {
        $this->config = $config;
    }

    /**
     * @throws InvalidPayloadException
     */
    public function resolve(OrderInterface $order): VndAmount
    {
        $total = (float)$order->getGrandTotal();
        $currency = strtoupper((string)$order->getOrderCurrencyCode());
        $incrementId = (string)$order->getIncrementId();

        if ($total <= 0) {
            throw new InvalidPayloadException(
                sprintf('Order %s has non-positive grand total (%.4f).', $incrementId, $total)
            );
        }

        if ($currency === self::VND) {
            if (floor($total) !== $total) {
                throw new InvalidPayloadException(
                    sprintf('Order %s grand total (%.4f) has a fractional part.', $incrementId, $total)
                );
            }

            return new VndAmount((int)$total, 1.0);
        }

        $rate = $this->config->getVndRate();
        if ($rate <= 0) {
            throw new InvalidPayloadException(
                sprintf(
                    'Order %s uses %s but payment/payos/vnd_rate is not configured.',
                    $incrementId,
                    $currency !== '' ? $currency : '(unknown)'
                )
            );
        }

        $amount = (int)round($total * $rate);
        if ($amount <= 0) {
            throw new InvalidPayloadException(
                sprintf('Order %s converts to a non-positive VND amount.', $incrementId)
            );
        }

        return new VndAmount($amount, $rate);
    }
}
