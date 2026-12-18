<?php
declare(strict_types=1);

namespace Company\PayOS\Model\Webhook;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Phrase;

class InvalidWebhookPayloadException extends LocalizedException
{
    public function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(new Phrase($message), $previous instanceof \Exception ? $previous : null);
    }
}
