<?php
/**
 * Quotation service contract.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Api;

use Company\QuoteRequest\Model\Quotation;
use Magento\Framework\Exception\NoSuchEntityException;

interface QuotationRepositoryInterface
{
    /**
     * @param int $quotationId
     * @return Quotation
     * @throws NoSuchEntityException
     */
    public function getById(int $quotationId): Quotation;

    /**
     * @param Quotation $quotation
     * @return Quotation
     */
    public function save(Quotation $quotation): Quotation;

    /**
     * @param int $requestId
     * @return Quotation[]
     */
    public function getListByRequestId(int $requestId): array;

    /**
     * @param int $requestId
     * @return Quotation|null
     */
    public function getCurrentForRequest(int $requestId): ?Quotation;

    /**
     * @param int $requestId
     * @return int
     */
    public function getNextVersion(int $requestId): int;
}
