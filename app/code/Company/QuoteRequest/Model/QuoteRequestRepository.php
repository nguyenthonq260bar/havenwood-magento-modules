<?php
/**
 * Quote request repository.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Model;

use Company\QuoteRequest\Api\QuoteRequestRepositoryInterface;
use Company\QuoteRequest\Model\ResourceModel\QuoteRequest as QuoteRequestResource;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\NoSuchEntityException;

class QuoteRequestRepository implements QuoteRequestRepositoryInterface
{
    /**
     * @param QuoteRequestFactory $requestFactory
     * @param QuoteRequestResource $resource
     */
    public function __construct(
        private readonly QuoteRequestFactory $requestFactory,
        private readonly QuoteRequestResource $resource
    ) {
    }

    /**
     * @inheritdoc
     */
    public function getById(int $requestId): QuoteRequest
    {
        $request = $this->requestFactory->create();
        $this->resource->load($request, $requestId);

        if (!$request->getId()) {
            throw new NoSuchEntityException(__('Quote request "%1" does not exist.', $requestId));
        }

        return $request;
    }

    /**
     * @inheritdoc
     */
    public function getByNumber(string $requestNumber): QuoteRequest
    {
        $request = $this->requestFactory->create();
        $this->resource->load($request, $requestNumber, 'request_number');

        if (!$request->getId()) {
            throw new NoSuchEntityException(__('Quote request "%1" does not exist.', $requestNumber));
        }

        return $request;
    }

    /**
     * @inheritdoc
     */
    public function getByTokenHash(string $tokenHash): ?QuoteRequest
    {
        if ($tokenHash === '') {
            return null;
        }

        $request = $this->requestFactory->create();
        $this->resource->load($request, $tokenHash, 'access_token_hash');

        return $request->getId() ? $request : null;
    }

    /**
     * @inheritdoc
     */
    public function save(QuoteRequest $request): QuoteRequest
    {
        try {
            $this->resource->save($request);
        } catch (\Throwable $exception) {
            throw new CouldNotSaveException(
                __('Could not save the quote request: %1', $exception->getMessage()),
                $exception
            );
        }

        return $request;
    }

    /**
     * @inheritdoc
     */
    public function delete(QuoteRequest $request): void
    {
        $this->resource->delete($request);
    }
}
