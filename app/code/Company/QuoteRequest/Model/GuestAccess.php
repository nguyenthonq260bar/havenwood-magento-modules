<?php
/**
 * Resolves and validates secure guest access tokens.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Model;

use Company\QuoteRequest\Api\QuoteRequestRepositoryInterface;
use Magento\Framework\Exception\LocalizedException;

class GuestAccess
{
    /**
     * @param QuoteRequestRepositoryInterface $requestRepository
     * @param TokenService $tokenService
     * @param Config $config
     */
    public function __construct(
        private readonly QuoteRequestRepositoryInterface $requestRepository,
        private readonly TokenService $tokenService,
        private readonly Config $config
    ) {
    }

    /**
     * @param string $token
     * @param int|null $storeId
     * @return QuoteRequest
     * @throws LocalizedException
     */
    public function resolve(string $token, ?int $storeId = null): QuoteRequest
    {
        if (!$this->config->isEnabled($storeId)) {
            throw new LocalizedException(__('Request a Quote is currently unavailable.'));
        }

        $ip = $this->tokenService->getClientIp();
        if ($this->tokenService->isRateLimited($ip)) {
            throw new LocalizedException(__('Too many attempts. Please try again later.'));
        }

        $token = trim($token);
        if (strlen($token) < 32) {
            $this->tokenService->registerFailure($ip);
            throw new LocalizedException(__('This access link is invalid or has expired.'));
        }

        $request = $this->requestRepository->getByTokenHash($this->tokenService->hash($token));
        if ($request === null || $this->tokenService->isExpired($request)) {
            $this->tokenService->registerFailure($ip);
            throw new LocalizedException(__('This access link is invalid or has expired.'));
        }

        $this->tokenService->clearFailures($ip);

        return $request;
    }
}
