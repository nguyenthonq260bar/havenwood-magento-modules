<?php
/**
 * Xác minh chữ ký của response payOS (GET payment-request, cancel payment-request).
 *
 * Dùng cùng quy tắc với webhook: HMAC-SHA256 trên object "data" (key sort alphabet,
 * array -> JSON_UNESCAPED_UNICODE) với checksum key của kênh thanh toán.
 * Không có checksum key => luôn false (fail-closed).
 */
declare(strict_types=1);

namespace Company\PayOS\Model\Api;

use Company\PayOS\Model\Api\Exception\InvalidSignatureDataException;
use Company\PayOS\Model\Config;

class ResponseVerifier
{
    /**
     * @param Signature $signature
     * @param Config $config
     */
    public function __construct(
        private readonly Signature $signature,
        private readonly Config $config
    ) {
    }

    /**
     * @param array<string, mixed> $response
     * @return bool
     */
    public function verify(array $response): bool
    {
        if (!$this->signature->hasChecksumKey()) {
            return false;
        }

        $data = $response['data'] ?? null;
        if (!is_array($data)) {
            return false;
        }

        $provided = strtolower(trim((string)($response['signature'] ?? '')));
        if ($provided === '') {
            return false;
        }

        try {
            $expected = hash_hmac(
                'sha256',
                $this->signature->buildWebhookDataString($data),
                $this->config->getChecksumKey()
            );
        } catch (InvalidSignatureDataException $exception) {
            return false;
        }

        return hash_equals($expected, $provided);
    }
}
