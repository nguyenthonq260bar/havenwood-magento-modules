<?php
/**
 * Số tiền VND gửi payOS + tỷ giá đã dùng (lưu vào transaction để đối soát).
 */
declare(strict_types=1);

namespace Company\PayOS\Model\Checkout;

class VndAmount
{
    private int $amount;

    private float $rate;

    public function __construct(int $amount, float $rate)
    {
        $this->amount = $amount;
        $this->rate = $rate;
    }

    public function getAmount(): int
    {
        return $this->amount;
    }

    /**
     * VND per 1 unit of the order currency (1.0 khi order đã là VND).
     */
    public function getRate(): float
    {
        return $this->rate;
    }
}
