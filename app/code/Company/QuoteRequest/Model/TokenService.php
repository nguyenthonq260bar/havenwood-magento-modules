<?php
/**
 * Guest access token issuing and validation.
 *
 * Only the SHA-256 hash of a token is persisted; the plain token is only
 * emailed to the customer. Tokens are rotated when a new sensitive email
 * (a quotation) is sent.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Model;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Psr\Log\LoggerInterface;

class TokenService
{
    private const CACHE_PREFIX = 'company_quote_request_access_';
    private const MAX_ATTEMPTS = 10;
    private const ATTEMPT_WINDOW = 900;

    /**
     * @param Config $config
     * @param CacheInterface $cache
     * @param EncryptorInterface $encryptor
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly Config $config,
        private readonly CacheInterface $cache,
        private readonly EncryptorInterface $encryptor,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Issue a new token for a request and store only its hash.
     *
     * @param QuoteRequest $request
     * @param int|null $storeId
     * @return string plain token
     */
    public function issue(QuoteRequest $request, ?int $storeId = null): string
    {
        $token = bin2hex(random_bytes(32));
        $days = $this->config->getAccessTokenDays($storeId);

        $request->setData('access_token_hash', $this->hash($token));
        $request->setData(
            'access_token_expires_at',
            date('Y-m-d H:i:s', strtotime('+' . $days . ' days'))
        );

        return $token;
    }

    /**
     * @param string $token
     * @return string
     */
    public function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * Token is valid when it matches a stored hash and has not expired.
     *
     * @param QuoteRequest $request
     * @return bool
     */
    public function isExpired(QuoteRequest $request): bool
    {
        $expires = (string)$request->getData('access_token_expires_at');

        if ($expires === '') {
            return true;
        }

        return strtotime($expires) < time();
    }

    /**
     * @param string $ip
     * @return bool
     */
    public function isRateLimited(string $ip): bool
    {
        return (int)$this->cache->load($this->attemptKey($ip)) >= self::MAX_ATTEMPTS;
    }

    /**
     * @param string $ip
     * @return void
     */
    public function registerFailure(string $ip): void
    {
        $key = $this->attemptKey($ip);
        $attempts = (int)$this->cache->load($key) + 1;
        $this->cache->save((string)$attempts, $key, [], self::ATTEMPT_WINDOW);
    }

    /**
     * @param string $ip
     * @return void
     */
    public function clearFailures(string $ip): void
    {
        $this->cache->remove($this->attemptKey($ip));
    }

    /**
     * Determine the client IP for rate limiting.
     *
     * @return string
     */
    public function getClientIp(): string
    {
        $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');

        return $ip !== '' ? $ip : 'unknown';
    }

    /**
     * @param string $ip
     * @return string
     */
    private function attemptKey(string $ip): string
    {
        return self::CACHE_PREFIX . 'attempts_' . md5($ip);
    }
}
