<?php
/**
 * Creates (or reuses) the payOS payment link of the order converted from a
 * quotation and re-sends the email to the customer.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Controller\Adminhtml\Quotation;

use Company\QuoteRequest\Api\QuotationRepositoryInterface;
use Company\QuoteRequest\Api\QuoteRequestRepositoryInterface;
use Company\QuoteRequest\Model\Payment\PayosLinkService;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Sales\Api\OrderRepositoryInterface;

class Paylink extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Company_QuoteRequest::quotation_convert';

    /**
     * @param Context $context
     * @param QuotationRepositoryInterface $quotationRepository
     * @param QuoteRequestRepositoryInterface $requestRepository
     * @param OrderRepositoryInterface $orderRepository
     * @param PayosLinkService $payosLinkService
     */
    public function __construct(
        Context $context,
        private readonly QuotationRepositoryInterface $quotationRepository,
        private readonly QuoteRequestRepositoryInterface $requestRepository,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly PayosLinkService $payosLinkService
    ) {
        parent::__construct($context);
    }

    /**
     * @return \Magento\Framework\Controller\ResultInterface
     */
    public function execute()
    {
        $quotationId = (int)$this->getRequest()->getParam('quotation_id');
        $redirect = $this->resultRedirectFactory->create()->setPath(
            'quoterequest/quotation/view',
            ['quotation_id' => $quotationId]
        );

        try {
            $quotation = $this->quotationRepository->getById($quotationId);
            $orderId = (int)$quotation->getData('order_id');
            if ($orderId < 1) {
                throw new LocalizedException(__('Convert the quotation to an order first.'));
            }

            $order = $this->orderRepository->get($orderId);
            $quoteRequest = $this->requestRepository->getById((int)$quotation->getData('request_id'));

            $link = $this->payosLinkService->createAndSend($quoteRequest, $quotation, $order, true);

            if (!empty($link['checkout_url'])) {
                $this->messageManager->addSuccessMessage(__('payOS payment link: %1', (string)$link['checkout_url']));
            }
            if (!empty($link['email_error'])) {
                $this->messageManager->addWarningMessage(__(
                    'The payOS payment link could not be emailed: %1',
                    (string)$link['email_error']
                ));
            } elseif (!empty($link['checkout_url'])) {
                $this->messageManager->addSuccessMessage(__('The payOS payment link was emailed to the customer.'));
            } else {
                $this->messageManager->addWarningMessage(__(
                    'The payOS payment link was not created: %1',
                    (string)($link['message'] ?? '')
                ));
            }
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
        } catch (\Throwable $exception) {
            $this->messageManager->addErrorMessage(__('Could not create the payOS payment link.'));
        }

        return $redirect;
    }
}
