<?php
/**
 * Xây dựng payload cho POST /v2/payment-requests.
 *
 * Chỉ các field amount/orderCode/description/cancelUrl/returnUrl được ký.
 * items (nếu có) KHÔNG đưa vào chuỗi ký.
 */
declare(strict_types=1);

namespace Company\PayOS\Model\Api;

use Company\PayOS\Model\Api\Exception\InvalidPayloadException;
use Magento\Sales\Api\Data\OrderInterface;

class PayloadBuilder
{
    private DescriptionPolicy $descriptionPolicy;

    private Signature $signature;

    public function __construct(DescriptionPolicy $descriptionPolicy, Signature $signature)
    {
        $this->descriptionPolicy = $descriptionPolicy;
        $this->signature = $signature;
    }

    /**
     * Payload chưa có signature.
     *
     * @param array<int, array{name:string, quantity:int, price:int, unit?:string}> $items
     * @return array<string, mixed>
     * @throws InvalidPayloadException
     */
    public function build(
        OrderInterface $order,
        int $orderCode,
        int $amount,
        string $cancelUrl,
        string $returnUrl,
        array $items = [],
        bool $bankLinked = false
    ): array {
        if ($orderCode < 1) {
            throw new InvalidPayloadException('payOS orderCode must be a positive integer.');
        }

        if ($amount < 1) {
            throw new InvalidPayloadException(
                sprintf('payOS amount for order %s must be a positive integer VND value.', (string)$order->getIncrementId())
            );
        }

        $cancelUrl = $this->normalizeUrl($cancelUrl, 'cancelUrl');
        $returnUrl = $this->normalizeUrl($returnUrl, 'returnUrl');

        $payload = [
            'orderCode' => $orderCode,
            'amount' => $amount,
            'description' => $this->descriptionPolicy->build((string)$order->getIncrementId(), $bankLinked),
            'cancelUrl' => $cancelUrl,
            'returnUrl' => $returnUrl,
        ];

        if ($items !== []) {
            $payload['items'] = $this->validateItems($items);
        }

        return $payload;
    }

    /**
     * Payload đầy đủ, có signature (KHÔNG ký items).
     *
     * @param array<int, array{name:string, quantity:int, price:int, unit?:string}> $items
     * @return array<string, mixed>
     */
    public function buildSigned(
        OrderInterface $order,
        int $orderCode,
        int $amount,
        string $cancelUrl,
        string $returnUrl,
        array $items = [],
        bool $bankLinked = false
    ): array {
        $payload = $this->build($order, $orderCode, $amount, $cancelUrl, $returnUrl, $items, $bankLinked);
        $payload['signature'] = $this->signature->createLinkSignature($payload);

        return $payload;
    }


    private function normalizeUrl(string $url, string $field): string
    {
        $url = trim($url);
        if ($url === '' || filter_var($url, FILTER_VALIDATE_URL) === false) {
            throw new InvalidPayloadException(sprintf('Field %s must be a valid absolute URL.', $field));
        }

        $scheme = strtolower((string)parse_url($url, PHP_URL_SCHEME));
        if (!in_array($scheme, ['http', 'https'], true)) {
            throw new InvalidPayloadException(sprintf('Field %s must use http or https scheme.', $field));
        }

        return $url;
    }

    /**
     * @param array<int, mixed> $items
     * @return array<int, array<string, mixed>>
     */
    private function validateItems(array $items): array
    {
        $result = [];
        foreach ($items as $index => $item) {
            if (!is_array($item)) {
                throw new InvalidPayloadException(sprintf('items[%s] must be an array.', (string)$index));
            }
            if (!isset($item['name']) || !is_string($item['name']) || trim($item['name']) === '') {
                throw new InvalidPayloadException(sprintf('items[%s].name is required.', (string)$index));
            }
            if (!isset($item['quantity']) || (int)$item['quantity'] < 1) {
                throw new InvalidPayloadException(sprintf('items[%s].quantity must be >= 1.', (string)$index));
            }
            if (!isset($item['price']) || (int)$item['price'] < 0) {
                throw new InvalidPayloadException(sprintf('items[%s].price must be >= 0.', (string)$index));
            }

            $result[] = [
                'name' => $item['name'],
                'quantity' => (int)$item['quantity'],
                'price' => (int)$item['price'],
            ];
        }

        return $result;
    }
}
