<?php
/**
 * Quote request service contract.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Api;

use Company\QuoteRequest\Model\QuoteRequest;
use Magento\Framework\Exception\NoSuchEntityException;

interface QuoteRequestRepositoryInterface
{
    /**
     * @param int $requestId
     * @return QuoteRequest
     * @throws NoSuchEntityException
     */
    public function getById(int $requestId): QuoteRequest;

    /**
     * @param string $requestNumber
     * @return QuoteRequest
     * @throws NoSuchEntityException
     */
    public function getByNumber(string $requestNumber): QuoteRequest;

    /**
     * @param string $tokenHash
     * @return QuoteRequest|null
     */
    public function getByTokenHash(string $tokenHash): ?QuoteRequest;

    /**
     * @param QuoteRequest $request
     * @return QuoteRequest
     */
    public function save(QuoteRequest $request): QuoteRequest;

    /**
     * @param QuoteRequest $request
     * @return void
     */
    public function delete(QuoteRequest $request): void;
}
