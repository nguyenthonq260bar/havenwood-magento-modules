<?php
/**
 * Keeps installation data when a guest quote is merged into a customer quote.
 */
declare(strict_types=1);

namespace Company\InstallationBooking\Observer;

use Company\InstallationBooking\Model\QuoteDataRepository;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Quote\Model\Quote;

class MergeQuoteData implements ObserverInterface
{
    /**
     * @param QuoteDataRepository $quoteDataRepository
     */
    public function __construct(
        private readonly QuoteDataRepository $quoteDataRepository
    ) {
    }

    /**
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        $quote = $observer->getEvent()->getQuote();
        $source = $observer->getEvent()->getSource();

        if (!$quote instanceof Quote || !$source instanceof Quote) {
            return;
        }

        $sourceId = (int)$source->getId();
        $targetId = (int)$quote->getId();
        if ($sourceId <= 0 || $targetId <= 0) {
            return;
        }

        $sourceData = $this->quoteDataRepository->getByQuoteId($sourceId);
        if (!$sourceData) {
            return;
        }

        // Dữ liệu của quote đích được ưu tiên nếu đã có.
        if (!$this->quoteDataRepository->getByQuoteId($targetId)) {
            $this->quoteDataRepository->saveForQuote(
                $targetId,
                $sourceData->getData('installation_date'),
                $sourceData->getData('time_slot'),
                $sourceData->getData('contact_phone'),
                $sourceData->getData('note')
            );
        }

        $this->quoteDataRepository->deleteForQuote($sourceId);
    }
}
