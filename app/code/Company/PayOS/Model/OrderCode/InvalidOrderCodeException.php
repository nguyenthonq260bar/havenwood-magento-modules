<?php
declare(strict_types=1);

namespace Company\PayOS\Model\OrderCode;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Phrase;

class InvalidOrderCodeException extends LocalizedException
{
    public function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(new Phrase($message), $previous instanceof \Exception ? $previous : null);
    }
}
