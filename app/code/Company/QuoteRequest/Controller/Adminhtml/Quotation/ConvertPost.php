<?php
/**
 * Converts an accepted quotation into a Magento order (POST).
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Controller\Adminhtml\Quotation;

use Company\QuoteRequest\Api\QuotationRepositoryInterface;
use Company\QuoteRequest\Api\QuoteRequestRepositoryInterface;
use Company\QuoteRequest\Model\Config;
use Company\QuoteRequest\Model\OrderConverter;
use Company\QuoteRequest\Model\Payment\PayosLinkService;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Module\Manager as ModuleManager;

class ConvertPost extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Company_QuoteRequest::quotation_convert';

    /**
     * @param Context $context
     * @param OrderConverter $orderConverter
     * @param AuthSession $authSession
     */
    public function __construct(
        Context $context,
        private readonly OrderConverter $orderConverter,
        private readonly AuthSession $authSession,
        private readonly QuotationRepositoryInterface $quotationRepository,
        private readonly QuoteRequestRepositoryInterface $requestRepository,
        private readonly PayosLinkService $payosLinkService,
        private readonly Config $config,
        private readonly ModuleManager $moduleManager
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

        if (!$this->getRequest()->isPost()) {
            return $redirect;
        }

        $user = $this->authSession->getUser();
        $request = $this->getRequest();

        $address = [
            'firstname' => trim((string)$request->getParam('firstname')),
            'lastname' => trim((string)$request->getParam('lastname')),
            'email' => trim((string)$request->getParam('email')),
            'telephone' => trim((string)$request->getParam('telephone')),
            'street' => trim((string)$request->getParam('street')),
            'city' => trim((string)$request->getParam('city')),
            'postcode' => trim((string)$request->getParam('postcode')),
            'country_id' => trim((string)$request->getParam('country_id')) ?: 'VN',
            'region' => trim((string)$request->getParam('region')),
        ];
        $regionId = (int)$request->getParam('region_id');
        if ($regionId > 0) {
            $address['region_id'] = $regionId;
        }

        $paymentMethod = trim((string)$request->getParam('payment_method'));

        /* Không tạo order pending_payment khi payOS không thể tạo link. */
        if ($paymentMethod === PayosLinkService::PAYOS_METHOD_CODE
            && $this->moduleManager->isEnabled('Company_PayOS')
        ) {
            try {
                $quotation = $this->quotationRepository->getById($quotationId);
                $quoteRequest = $this->requestRepository->getById((int)$quotation->getData('request_id'));
                if (!$this->payosLinkService->isAvailable((int)$quoteRequest->getData('store_id'))) {
                    $this->messageManager->addErrorMessage($this->payosLinkService->getUnavailableReason());

                    return $redirect;
                }
            } catch (LocalizedException $exception) {
                $this->messageManager->addErrorMessage($exception->getMessage());

                return $redirect;
            }
        }

        try {
            $order = $this->orderConverter->convert(
                $quotationId,
                $address,
                trim((string)$request->getParam('payment_method')),
                trim((string)$request->getParam('shipping_method')) ?: null,
                $user && $user->getId() ? (int)$user->getId() : null,
                $user ? (string)$user->getUserName() : null,
                $request->getClientIp()
            );

            $this->messageManager->addSuccessMessage(__(
                'Quotation converted to order %1.',
                (string)$order->getIncrementId()
            ));

            if ($this->moduleManager->isEnabled('Company_PayOS')
                && $this->payosLinkService->isPayosOrder($order)
                && $this->config->isPayosAutoLinkEnabled((int)$order->getStoreId())
            ) {
                $quotation = $this->quotationRepository->getById($quotationId);
                $quoteRequest = $this->requestRepository->getById((int)$quotation->getData('request_id'));
                $link = $this->payosLinkService->createAndSend($quoteRequest, $quotation, $order);

                $state = (string)($link['state'] ?? '');
                if (!empty($link['checkout_url'])) {
                    $this->messageManager->addSuccessMessage(__(
                        'payOS payment link: %1',
                        (string)$link['checkout_url']
                    ));
                }
                if (!empty($link['email_error'])) {
                    $this->messageManager->addWarningMessage(__(
                        'The payOS payment link could not be emailed: %1 You can resend it from the quotation page.',
                        (string)$link['email_error']
                    ));
                } elseif (!empty($link['checkout_url']) && $state !== 'error') {
                    $this->messageManager->addSuccessMessage(__('The payOS payment link was emailed to the customer.'));
                }

                if (empty($link['checkout_url'])) {
                    $this->messageManager->addWarningMessage(__(
                        'The payOS payment link was not created: %1',
                        (string)($link['message'] ?? '')
                    ));
                    if ($state === \Company\PayOS\Model\Checkout\PaymentLinkResult::UNKNOWN) {
                        $this->messageManager->addWarningMessage(__(
                            'The link creation outcome is unknown (timeout/invalid response). Do NOT retry the payment. Check the payOS dashboard, then use "Create / resend payOS payment link" on the quotation page.'
                        ));
                    } else {
                        $this->messageManager->addWarningMessage(__(
                            'Fix the payOS configuration and use "Create / resend payOS payment link" on the quotation page. The order stays pending until a valid link exists.'
                        ));
                    }
                }
            }
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
        } catch (\Throwable $exception) {
            $this->messageManager->addErrorMessage(
                __('Could not convert the quotation. See the log for details.')
            );
        }

        return $redirect;
    }
}
