<?php
/**
 * Kiểm tra cấu trúc webhook payOS trước khi xử lý nghiệp vụ.
 *
 * Không quyết định "đã thanh toán" — việc đó thuộc PaymentStatusEvaluator.
 */
declare(strict_types=1);

namespace Company\PayOS\Model\Webhook;

class PayloadValidator
{
    /**
     * @param array<string, mixed> $payload
     * @return array{
     *     code:string,
     *     desc:string,
     *     success:bool,
     *     signature:string,
     *     orderCode:int,
     *     amount:int,
     *     currency:string,
     *     paymentLinkId:string,
     *     reference:string,
     *     dataCode:string
     * }
     * @throws InvalidWebhookPayloadException
     */
    public function validate(array $payload): array
    {
        foreach (['code', 'desc', 'data', 'signature'] as $key) {
            if (!array_key_exists($key, $payload)) {
                throw new InvalidWebhookPayloadException(sprintf('Webhook payload is missing "%s".', $key));
            }
        }

        if (!is_array($payload['data'])) {
            throw new InvalidWebhookPayloadException('Webhook "data" must be an object/array.');
        }
        if (!is_string($payload['signature']) || trim($payload['signature']) === '') {
            throw new InvalidWebhookPayloadException('Webhook "signature" must be a non-empty string.');
        }
        /* payOS dashboard "test webhook" không gửi field success (payload mẫu cũ);
           coi như true để vẫn xác minh chữ ký và trả 200 khi đăng ký webhook. */
        if (array_key_exists('success', $payload) && !is_bool($payload['success'])) {
            throw new InvalidWebhookPayloadException('Webhook "success" must be a boolean.');
        }

        $data = $payload['data'];

        $orderCode = $this->toInteger($data['orderCode'] ?? null, 'data.orderCode', 1);
        $amount = $this->toInteger($data['amount'] ?? null, 'data.amount', 0);

        $currency = $data['currency'] ?? null;
        if (!is_string($currency) || trim($currency) === '') {
            throw new InvalidWebhookPayloadException('Webhook "data.currency" must be a non-empty string.');
        }

        $paymentLinkId = $data['paymentLinkId'] ?? null;
        if (!is_string($paymentLinkId) || trim($paymentLinkId) === '') {
            throw new InvalidWebhookPayloadException('Webhook "data.paymentLinkId" must be a non-empty string.');
        }

        $reference = $data['reference'] ?? '';
        if (!is_scalar($reference)) {
            throw new InvalidWebhookPayloadException('Webhook "data.reference" must be scalar.');
        }

        return [
            'code' => (string)$payload['code'],
            'desc' => (string)$payload['desc'],
            'success' => array_key_exists('success', $payload) ? $payload['success'] : true,
            'signature' => (string)$payload['signature'],
            'orderCode' => $orderCode,
            'amount' => $amount,
            'currency' => strtoupper(trim($currency)),
            'paymentLinkId' => trim($paymentLinkId),
            'reference' => trim((string)$reference),
            'dataCode' => isset($data['code']) && is_scalar($data['code']) ? (string)$data['code'] : '',
        ];
    }

    private function toInteger(mixed $value, string $field, int $min): int
    {
        if (is_int($value)) {
            $int = $value;
        } elseif (is_string($value) && preg_match('/^-?\d+$/', $value) === 1) {
            $int = (int)$value;
        } else {
            throw new InvalidWebhookPayloadException(sprintf('Webhook "%s" must be an integer.', $field));
        }

        if ($int < $min) {
            throw new InvalidWebhookPayloadException(
                sprintf('Webhook "%s" must be >= %d.', $field, $min)
            );
        }

        return $int;
    }
}
