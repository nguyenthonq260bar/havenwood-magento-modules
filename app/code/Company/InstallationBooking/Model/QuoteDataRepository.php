<?php
/**
 * Reads/writes the temporary installation data of a quote.
 */
declare(strict_types=1);

namespace Company\InstallationBooking\Model;

use Company\InstallationBooking\Model\ResourceModel\QuoteData as QuoteDataResource;

class QuoteDataRepository
{
    /**
     * @param QuoteDataFactory $quoteDataFactory
     * @param QuoteDataResource $resource
     */
    public function __construct(
        private readonly QuoteDataFactory $quoteDataFactory,
        private readonly QuoteDataResource $resource
    ) {
    }

    /**
     * @param int $quoteId
     * @return QuoteData|null
     */
    public function getByQuoteId(int $quoteId): ?QuoteData
    {
        $quoteData = $this->quoteDataFactory->create();
        $this->resource->load($quoteData, $quoteId, 'quote_id');

        return $quoteData->getId() ? $quoteData : null;
    }

    /**
     * @param int $quoteId
     * @param string|null $date
     * @param string|null $slot
     * @param string|null $phone
     * @param string|null $note
     * @return QuoteData
     */
    public function saveForQuote(
        int $quoteId,
        ?string $date,
        ?string $slot,
        ?string $phone,
        ?string $note
    ): QuoteData {
        $quoteData = $this->getByQuoteId($quoteId) ?? $this->quoteDataFactory->create();
        $quoteData->setData('quote_id', $quoteId);
        $quoteData->setData('installation_date', $date ?: null);
        $quoteData->setData('time_slot', $slot ?: null);
        $quoteData->setData('contact_phone', $phone ?: null);
        $quoteData->setData('note', $note ?: null);
        $this->resource->save($quoteData);

        return $quoteData;
    }

    /**
     * @param int $quoteId
     * @return void
     */
    public function deleteForQuote(int $quoteId): void
    {
        if ($quoteId <= 0) {
            return;
        }

        $this->resource->getConnection()->delete(
            $this->resource->getMainTable(),
            ['quote_id = ?' => $quoteId]
        );
    }
}
