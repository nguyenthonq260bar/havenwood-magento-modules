<?php
/**
 * Final guard before a quote becomes an order.
 */
declare(strict_types=1);

namespace Company\InstallationBooking\Observer;

use Company\InstallationBooking\Model\Config;
use Company\InstallationBooking\Model\Eligibility;
use Company\InstallationBooking\Model\QuoteDataRepository;
use Company\InstallationBooking\Model\Validator;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Model\Quote;

class ValidateBeforeSubmit implements ObserverInterface
{
    /**
     * @param Config $config
     * @param Eligibility $eligibility
     * @param QuoteDataRepository $quoteDataRepository
     * @param Validator $validator
     */
    public function __construct(
        private readonly Config $config,
        private readonly Eligibility $eligibility,
        private readonly QuoteDataRepository $quoteDataRepository,
        private readonly Validator $validator
    ) {
    }

    /**
     * @param Observer $observer
     * @return void
     * @throws LocalizedException
     */
    public function execute(Observer $observer): void
    {
        $quote = $observer->getEvent()->getQuote();
        if (!$quote instanceof Quote) {
            return;
        }

        $storeId = (int)$quote->getStoreId();
        if (!$this->config->isEnabled($storeId)) {
            return;
        }

        if (!$this->eligibility->isAvailableForQuote($quote)) {
            $this->quoteDataRepository->deleteForQuote((int)$quote->getId());
            return;
        }

        $quoteData = $this->quoteDataRepository->getByQuoteId((int)$quote->getId());

        $this->validator->validateSelection(
            (string)($quoteData?->getData('installation_date') ?? ''),
            (string)($quoteData?->getData('time_slot') ?? ''),
            (string)($quoteData?->getData('contact_phone') ?? ''),
            $this->config->isInstallOptionRequired(),
            $storeId
        );
    }
}
