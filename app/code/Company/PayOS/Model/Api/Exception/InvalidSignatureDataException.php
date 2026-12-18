<?php
/**
 * Missing field bắt buộc khi dựng chuỗi chữ ký (amount/cancelUrl/description/orderCode/returnUrl).
 */
declare(strict_types=1);

namespace Company\PayOS\Model\Api\Exception;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Phrase;

class InvalidSignatureDataException extends LocalizedException
{
    public function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(new Phrase($message), $previous instanceof \Exception ? $previous : null);
    }
}
