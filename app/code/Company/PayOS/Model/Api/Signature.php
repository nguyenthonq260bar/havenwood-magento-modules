<?php
/**
 * Chữ ký payOS:
 *  - Create payment link: HMAC-SHA256 trên đúng 5 field amount, cancelUrl, description, orderCode, returnUrl
 *    (đã xác minh tại https://payos.vn/docs/api/ và https://payos.vn/docs/cau-hoi-thuong-gap câu 2).
 *  - Webhook: HMAC-SHA256 trên object "data", key sort alphabet, null -> "", array -> JSON_UNESCAPED_UNICODE
 *    (đã xác minh tại https://payos.vn/docs/tich-hop-webhook/kiem-tra-du-lieu-voi-signature/).
 *
 * Không áp dụng quy tắc của payouts cho payment link và ngược lại.
 */
declare(strict_types=1);

namespace Company\PayOS\Model\Api;

use Company\PayOS\Model\Api\Exception\InvalidSignatureDataException;
use Company\PayOS\Model\Config;

class Signature
{
    /**
     * Đúng 5 field theo tài liệu create payment link, đã sắp xếp alphabet.
     */
    public const CREATE_LINK_FIELDS = [
        'amount',
        'cancelUrl',
        'description',
        'orderCode',
        'returnUrl',
    ];

    private Config $config;

    public function __construct(Config $config)
    {
        $this->config = $config;
    }

    /**
     * Chuỗi dữ liệu dùng để ký create-link: key=value nối bằng & theo alphabet.
     * Không bao gồm items / buyer fields / invoice / expiredAt.
     */
    public function buildCreateLinkDataString(array $payload): string
    {
        $parts = [];
        foreach (self::CREATE_LINK_FIELDS as $field) {
            if (!array_key_exists($field, $payload)) {
                throw new InvalidSignatureDataException(
                    sprintf('Missing field "%s" required to build payOS create-link signature.', $field)
                );
            }
            if (is_array($payload[$field]) || is_object($payload[$field])) {
                throw new InvalidSignatureDataException(
                    sprintf('Field "%s" must be scalar to build payOS create-link signature.', $field)
                );
            }
            $parts[] = $field . '=' . (string)$payload[$field];
        }

        return implode('&', $parts);
    }

    public function createLinkSignature(array $payload): string
    {
        return $this->hash($this->buildCreateLinkDataString($payload));
    }

    /**
     * Checksum key phải được cấu hình (decrypt thành công) trước khi ký/xác minh.
     */
    public function hasChecksumKey(): bool
    {
        return trim($this->config->getChecksumKey()) !== '';
    }

    /**
     * Chuỗi dữ liệu webhook: ksort top-level, null/"null"/"undefined" -> "",
     * array -> sort key từng phần tử + json_encode(JSON_UNESCAPED_UNICODE).
     */
    public function buildWebhookDataString(array $data): string
    {
        ksort($data);

        $parts = [];
        foreach ($data as $key => $value) {
            $value = $this->normalizeScalar($value);

            if (is_array($value)) {
                $sorted = [];
                foreach ($value as $item) {
                    $sorted[] = is_array($item) ? $this->sortRecursive($item) : $item;
                }
                $value = json_encode($sorted, JSON_UNESCAPED_UNICODE);
                if ($value === false) {
                    throw new InvalidSignatureDataException('Cannot JSON-encode webhook array value.');
                }
            }

            $parts[] = $key . '=' . $value;
        }

        return implode('&', $parts);
    }

    /**
     * Xác minh webhook: chỉ ký trên object "data", so sánh bằng hash_equals.
     */
    public function verifyWebhook(array $payload, string $signature): bool
    {
        if (!isset($payload['data']) || !is_array($payload['data']) || $signature === '') {
            return false;
        }

        /* Không có checksum key thì không thể xác minh — luôn từ chối,
           tránh trường hợp HMAC với key rỗng bị giả mạo. */
        if (!$this->hasChecksumKey()) {
            return false;
        }

        $expected = $this->hash($this->buildWebhookDataString($payload['data']));

        return hash_equals($expected, strtolower($signature));
    }

    private function hash(string $data): string
    {
        $key = $this->config->getChecksumKey();
        if (trim($key) === '') {
            throw new InvalidSignatureDataException('payOS checksum key is not configured.');
        }

        return hash_hmac('sha256', $data, $key);
    }

    private function normalizeScalar(mixed $value): string|array
    {
        if ($value === null) {
            return '';
        }
        if (is_string($value) && in_array($value, ['null', 'undefined'], true)) {
            return '';
        }
        if (is_scalar($value)) {
            return (string)$value;
        }

        return is_array($value) ? $value : '';
    }

    private function sortRecursive(array $data): array
    {
        ksort($data);
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = $this->sortRecursive($value);
            }
        }

        return $data;
    }
}
