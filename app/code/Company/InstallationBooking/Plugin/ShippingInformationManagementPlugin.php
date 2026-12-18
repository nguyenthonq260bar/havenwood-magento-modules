<?php
/**
 * Validates the installation selection when shipping information is saved.
 * Covers both guest and logged in checkout because the guest controller
 * delegates to Magento\Checkout\Model\ShippingInformationManagement.
 */
declare(strict_types=1);

namespace Company\InstallationBooking\Plugin;

use Company\InstallationBooking\Model\Config;
use Company\InstallationBooking\Model\Eligibility;
use Company\InstallationBooking\Model\QuoteDataRepository;
use Company\InstallationBooking\Model\Validator;
use Magento\Checkout\Api\Data\ShippingInformationInterface;
use Magento\Checkout\Model\ShippingInformationManagement;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\MaskedQuoteIdToQuoteIdInterface;
use Magento\Quote\Model\Quote;

class ShippingInformationManagementPlugin
{
    /**
     * @param Config $config
     * @param Eligibility $eligibility
     * @param QuoteDataRepository $quoteDataRepository
     * @param Validator $validator
     * @param CartRepositoryInterface $cartRepository
     * @param MaskedQuoteIdToQuoteIdInterface $maskedQuoteIdToQuoteId
     */
    public function __construct(
        private readonly Config $config,
        private readonly Eligibility $eligibility,
        private readonly QuoteDataRepository $quoteDataRepository,
        private readonly Validator $validator,
        private readonly CartRepositoryInterface $cartRepository,
        private readonly MaskedQuoteIdToQuoteIdInterface $maskedQuoteIdToQuoteId
    ) {
    }

    /**
     * @param ShippingInformationManagement $subject
     * @param int|string $cartId
     * @param ShippingInformationInterface $addressInformation
     * @return void
     * @throws LocalizedException
     */
    public function beforeSaveAddressInformation(
        ShippingInformationManagement $subject,
        $cartId,
        ShippingInformationInterface $addressInformation
    ): void {
        $quote = $this->loadQuote($cartId);
        if (!$quote) {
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

    /**
     * @param int|string $cartId
     * @return Quote|null
     */
    private function loadQuote($cartId): ?Quote
    {
        try {
            $quoteId = (int)$this->maskedQuoteIdToQuoteId->execute((string)$cartId);
        } catch (\Throwable $exception) {
            $quoteId = (int)$cartId;
        }

        if ($quoteId <= 0) {
            return null;
        }

        try {
            return $this->cartRepository->get($quoteId);
        } catch (\Throwable $exception) {
            return null;
        }
    }
}
