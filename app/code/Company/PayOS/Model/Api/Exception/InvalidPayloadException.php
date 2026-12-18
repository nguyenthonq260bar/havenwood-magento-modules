<?php
/**
 * Payload không hợp lệ (sai currency, amount lẻ, amount <= 0, URL sai...).
 */
declare(strict_types=1);

namespace Company\PayOS\Model\Api\Exception;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Phrase;

class InvalidPayloadException extends LocalizedException
{
    public function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(new Phrase($message), $previous instanceof \Exception ? $previous : null);
    }
}
