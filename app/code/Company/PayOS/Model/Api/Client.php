<?php
/**
 * HTTP client cho payOS payment link API.
 *
 * Chỉ dùng cho:
 *  - POST /v2/payment-requests
 *  - GET  /v2/payment-requests/{id}
 *  - POST /v2/payment-requests/{id}/cancel
 *
 * Không tự retry POST tạo link (tránh tạo trùng giao dịch).
 */
declare(strict_types=1);

namespace Company\PayOS\Model\Api;

use Company\PayOS\Model\Api\Exception\ApiException;
use Company\PayOS\Model\Api\Exception\TransportException;
use Company\PayOS\Model\Config;
use Magento\Framework\HTTP\ClientInterface;
use Magento\Framework\Serialize\Serializer\Json;
use Psr\Log\LoggerInterface;

class Client
{
    public const PATH_PAYMENT_REQUESTS = '/v2/payment-requests';

    private Config $config;

    private ClientInterface $httpClient;

    private Json $json;

    private LoggerInterface $logger;

    public function __construct(
        Config $config,
        ClientInterface $httpClient,
        Json $json,
        LoggerInterface $logger
    ) {
        $this->config = $config;
        $this->httpClient = $httpClient;
        $this->json = $json;
        $this->logger = $logger;
    }

    /**
     * @return array<string, mixed>
     */
    public function createPaymentLink(array $payload): array
    {
        return $this->request('POST', self::PATH_PAYMENT_REQUESTS, $payload);
    }

    /**
     * @return array<string, mixed>
     */
    public function getPaymentLink(int|string $id): array
    {
        return $this->request('GET', self::PATH_PAYMENT_REQUESTS . '/' . rawurlencode((string)$id));
    }

    /**
     * @return array<string, mixed>
     */
    public function cancelPaymentLink(int|string $id, string $reason): array
    {
        return $this->request(
            'POST',
            self::PATH_PAYMENT_REQUESTS . '/' . rawurlencode((string)$id) . '/cancel',
            ['cancellationReason' => $reason]
        );
    }

    /**
     * @return array<string, mixed>
     * @throws ApiException
     */
    private function request(string $method, string $path, ?array $body = null): array
    {
        $url = $this->config->getApiBaseUrl() . $path;

        $this->httpClient->setHeaders([
            'Content-Type' => 'application/json',
            'x-client-id' => $this->config->getClientId(),
            'x-api-key' => $this->config->getApiKey(),
        ]);
        $this->httpClient->setOption(CURLOPT_CONNECTTIMEOUT, $this->config->getConnectTimeout());
        $this->httpClient->setOption(CURLOPT_TIMEOUT, $this->config->getTimeout());

        try {
            if ($method === 'POST') {
                $this->httpClient->post($url, $this->json->serialize($body ?? []));
            } else {
                $this->httpClient->get($url);
            }
            $status = (int)$this->httpClient->getStatus();
            $rawBody = (string)$this->httpClient->getBody();
        } catch (\Throwable $e) {
            // Không log message/raw payload: tránh vô tình ghi URL/credentials.
            $this->logger->warning('payOS API transport error', ['exception' => get_class($e)]);
            throw new TransportException('Cannot connect to payOS API (timeout or network error).', 0, '', $e);
        }

        $response = $this->decode($rawBody);

        if ($status === 401) {
            $this->logger->warning('payOS API returned 401 Unauthorized.');
            throw new ApiException('payOS rejected credentials (HTTP 401).', $status, $this->apiCode($response));
        }
        if ($status === 429) {
            $this->logger->warning('payOS API returned 429 Too Many Requests.');
            throw new ApiException('payOS rate limit reached (HTTP 429). Retry later.', $status, $this->apiCode($response));
        }
        if ($status >= 500) {
            $this->logger->warning(sprintf('payOS API returned HTTP %d.', $status));
            throw new ApiException(
                sprintf('payOS server error (HTTP %d).', $status),
                $status,
                $this->apiCode($response)
            );
        }
        if ($status < 200 || $status >= 300) {
            throw new ApiException(
                sprintf('payOS API error (HTTP %d): %s', $status, $this->apiDescription($response)),
                $status,
                $this->apiCode($response)
            );
        }

        $code = $this->apiCode($response);
        if ($code !== '' && $code !== '00') {
            throw new ApiException(
                sprintf('payOS API error (code %s): %s', $code, $this->apiDescription($response)),
                $status,
                $code
            );
        }

        return $response;
    }

    /**
     * @return array<string, mixed>
     * @throws ApiException
     */
    private function decode(string $rawBody): array
    {
        if (trim($rawBody) === '') {
            throw new ApiException('payOS API returned an empty response.');
        }

        try {
            $data = $this->json->unserialize($rawBody);
        } catch (\Throwable $e) {
            throw new ApiException('payOS API returned invalid JSON.', 0, '', $e);
        }

        if (!is_array($data)) {
            throw new ApiException('payOS API returned an unexpected JSON structure.');
        }

        return $data;
    }

    private function apiCode(array $response): string
    {
        return isset($response['code']) && is_scalar($response['code']) ? (string)$response['code'] : '';
    }

    private function apiDescription(array $response): string
    {
        return isset($response['desc']) && is_scalar($response['desc']) ? (string)$response['desc'] : 'unknown error';
    }
}
