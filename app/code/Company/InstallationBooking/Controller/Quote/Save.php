<?php
/**
 * Stores the requested installation date/slot for the current quote.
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
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\LocalizedException;

class Save extends Action implements HttpPostActionInterface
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
        $result = $this->jsonFactory->create();
        $request = $this->getRequest();

        if (!$request->isPost()) {
            return $result->setData(['success' => false, 'message' => (string)__('Invalid request.')]);
        }

        $quote = $this->checkoutSession->getQuote();
        $quoteId = (int)$quote->getId();
        $storeId = (int)$quote->getStoreId();

        if (!$quoteId) {
            return $result->setData(['success' => false, 'message' => (string)__('Your cart is empty.')]);
        }

        if (!$this->eligibility->isAvailableForQuote($quote)) {
            $this->quoteDataRepository->deleteForQuote($quoteId);
            return $result->setData(['success' => true, 'message' => '']);
        }

        $date = trim((string)$request->getParam('installation_date', ''));
        $slot = trim((string)$request->getParam('time_slot', ''));
        $phone = trim((string)$request->getParam('contact_phone', ''));
        $note = trim((string)$request->getParam('note', ''));

        if ($date === '' && $slot === '') {
            $this->quoteDataRepository->deleteForQuote($quoteId);
            return $result->setData(['success' => true, 'message' => '']);
        }

        try {
            $this->validator->validateDateAndSlot($date, $slot, $storeId);
            $this->validator->validatePhone($phone);
        } catch (LocalizedException $exception) {
            return $result->setData([
                'success' => false,
                'message' => $exception->getMessage(),
            ]);
        }

        $this->quoteDataRepository->saveForQuote($quoteId, $date, $slot, $phone, $note);

        return $result->setData([
            'success' => true,
            'message' => (string)__('Installation request saved. We will confirm it shortly.'),
        ]);
    }
}
