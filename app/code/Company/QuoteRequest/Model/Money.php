<?php
/**
 * Integer based money arithmetic (VND has no minor units).
 *
 * All calculations are done on whole VND amounts; the database stores
 * decimal(20,4) values so the data stays compatible with Magento.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Model;

class Money
{
    public const SCALE = 4;

    /**
     * Convert user input (or DB value) to an integer amount.
     *
     * @param mixed $value
     * @return int
     */
    public static function toInt($value): int
    {
        if ($value === null || $value === '') {
            return 0;
        }

        return (int)round((float)$value);
    }

    /**
     * Integer amount to DB decimal string.
     *
     * @param int $amount
     * @return string
     */
    public static function toDb(int $amount): string
    {
        return number_format($amount, self::SCALE, '.', '');
    }

    /**
     * DB decimal value to integer amount.
     *
     * @param mixed $value
     * @return int
     */
    public static function fromDb($value): int
    {
        return self::toInt($value);
    }

    /**
     * Percentage amount of a base value.
     *
     * @param int $base
     * @param float $rate
     * @return int
     */
    public static function percent(int $base, float $rate): int
    {
        return (int)round($base * $rate / 100);
    }

    /**
     * Multiply integer amount by a decimal quantity.
     *
     * @param int $unitPrice
     * @param float $qty
     * @return int
     */
    public static function multiply(int $unitPrice, float $qty): int
    {
        return (int)round($unitPrice * $qty);
    }
}
