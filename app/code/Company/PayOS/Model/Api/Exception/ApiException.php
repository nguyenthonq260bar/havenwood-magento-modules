<?php
/**
 * Lỗi trả về từ payOS API (HTTP 4xx/5xx, JSON không hợp lệ, code != 00).
 */
declare(strict_types=1);

namespace Company\PayOS\Model\Api\Exception;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Phrase;

class ApiException extends LocalizedException
{
    private int $httpStatus;

    private string $apiCode;

    /**
     * @param string $message
     * @param int $httpStatus
     * @param string $apiCode
     * @param \Throwable|null $previous
     */
    public function __construct(string $message, int $httpStatus = 0, string $apiCode = '', ?\Throwable $previous = null)
    {
        $this->httpStatus = $httpStatus;
        $this->apiCode = $apiCode;

        parent::__construct(new Phrase($message), $previous instanceof \Exception ? $previous : null, $httpStatus);
    }

    public function getHttpStatus(): int
    {
        return $this->httpStatus;
    }

    public function getApiCode(): string
    {
        return $this->apiCode;
    }
}
