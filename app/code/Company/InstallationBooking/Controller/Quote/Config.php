<?php
/**
 * Returns the installation booking widget configuration for the current quote.
 */
declare(strict_types=1);

namespace Company\InstallationBooking\Controller\Quote;

use Company\InstallationBooking\Model\Config as BookingConfig;
use Company\InstallationBooking\Model\Eligibility;
use Company\InstallationBooking\Model\QuoteDataRepository;
use Company\InstallationBooking\Model\Validator;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Controller\ResultInterface;

class Config extends Action implements HttpGetActionInterface
{
    /**
     * @param Context $context
     * @param CheckoutSession $checkoutSession
     * @param BookingConfig $bookingConfig
     * @param Eligibility $eligibility
     * @param QuoteDataRepository $quoteDataRepository
     * @param Validator $validator
     * @param JsonFactory $jsonFactory
     */
    public function __construct(
        Context $context,
        private readonly CheckoutSession $checkoutSession,
        private readonly BookingConfig $bookingConfig,
        private readonly Eligibility $eligibility,
        private readonly QuoteDataRepository $quoteDataRepository,
        private readonly Validator $validator,
        private readonly JsonFactory $jsonFactory
    ) {
        parent::__construct($context);
    }

    /**
     * @return ResultInterface
     */
    public function execute()
    {
        $quote = $this->checkoutSession->getQuote();
        $storeId = (int)$quote->getStoreId();
        $enabled = $this->bookingConfig->isEnabled($storeId);
        $hasInstallItem = $this->eligibility->isAvailableForQuote($quote);

        $quoteData = $hasInstallItem && $quote->getId()
            ? $this->quoteDataRepository->getByQuoteId((int)$quote->getId())
            : null;

        return $this->jsonFactory->create()->setData([
            'enabled' => $enabled,
            'hasInstallItem' => $hasInstallItem,
            'date' => $quoteData ? (string)$quoteData->getData('installation_date') : '',
            'slot' => $quoteData ? (string)$quoteData->getData('time_slot') : '',
            'phone' => $quoteData ? (string)$quoteData->getData('contact_phone') : '',
            'note' => $quoteData ? (string)$quoteData->getData('note') : '',
            'slots' => $this->bookingConfig->getTimeSlots($storeId),
            'minDate' => $this->validator->getMinDate($storeId),
            'workingDays' => $this->bookingConfig->getWorkingDays($storeId),
            'holidays' => $this->bookingConfig->getHolidays($storeId),
        ]);
    }
}
