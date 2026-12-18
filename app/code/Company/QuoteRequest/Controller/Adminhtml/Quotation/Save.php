<?php
/**
 * Creates or updates a draft quotation.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Controller\Adminhtml\Quotation;

use Company\QuoteRequest\Model\QuotationManager;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Exception\LocalizedException;

class Save extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Company_QuoteRequest::quotation_create';

    /**
     * @param Context $context
     * @param QuotationManager $quotationManager
     * @param AuthSession $authSession
     */
    public function __construct(
        Context $context,
        private readonly QuotationManager $quotationManager,
        private readonly AuthSession $authSession
    ) {
        parent::__construct($context);
    }

    /**
     * @return \Magento\Framework\Controller\ResultInterface
     */
    public function execute()
    {
        $requestId = (int)$this->getRequest()->getParam('request_id');
        $quotationId = (int)$this->getRequest()->getParam('quotation_id');
        $redirect = $this->resultRedirectFactory->create();

        if (!$this->getRequest()->isPost()) {
            return $redirect->setPath('quoterequest/request/view', ['request_id' => $requestId]);
        }

        $user = $this->authSession->getUser();
        $adminId = $user && $user->getId() ? (int)$user->getId() : null;
        $adminName = $user ? (string)$user->getUserName() : null;

        try {
            $items = $this->collectItems();

            if ($quotationId) {
                $quotation = $this->quotationManager->updateDraft(
                    $quotationId,
                    $this->collectQuotationData(),
                    $items,
                    $adminId,
                    $adminName,
                    $this->getRequest()->getClientIp()
                );
            } else {
                $quotation = $this->quotationManager->createDraft(
                    $requestId,
                    $this->collectQuotationData(),
                    $items,
                    $adminId,
                    $adminName,
                    $this->getRequest()->getClientIp()
                );
            }

            $this->messageManager->addSuccessMessage(__(
                'Quotation %1 (version %2) has been saved as draft.',
                (string)$quotation->getData('quotation_number'),
                (int)$quotation->getData('version')
            ));

            return $redirect->setPath('quoterequest/quotation/view', ['quotation_id' => (int)$quotation->getId()]);
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
        }

        return $redirect->setPath(
            'quoterequest/quotation/new',
            $quotationId ? ['quotation_id' => $quotationId] : ['request_id' => $requestId]
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function collectQuotationData(): array
    {
        $request = $this->getRequest();

        return [
            'tax_rate' => $request->getParam('tax_rate', 0),
            'shipping_fee' => $request->getParam('shipping_fee', 0),
            'installation_fee' => $request->getParam('installation_fee', 0),
            'valid_until' => trim((string)$request->getParam('valid_until', '')),
            'payment_terms' => (string)$request->getParam('payment_terms', ''),
            'warranty_terms' => (string)$request->getParam('warranty_terms', ''),
            'included_services' => (string)$request->getParam('included_services', ''),
            'excluded_services' => (string)$request->getParam('excluded_services', ''),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     * @throws LocalizedException
     */
    private function collectItems(): array
    {
        $decoded = json_decode((string)$this->getRequest()->getParam('items_json', ''), true);
        if (!is_array($decoded) || $decoded === []) {
            throw new LocalizedException(__('Please add at least one quotation item.'));
        }

        $items = [];
        foreach ($decoded as $row) {
            if (!is_array($row)) {
                continue;
            }
            $items[] = [
                'request_item_id' => !empty($row['request_item_id']) ? (int)$row['request_item_id'] : null,
                'name' => trim((string)($row['name'] ?? '')),
                'sku' => trim((string)($row['sku'] ?? '')),
                'description' => trim((string)($row['description'] ?? '')),
                'qty' => $row['qty'] ?? 0,
                'unit_price' => $row['unit_price'] ?? 0,
                'discount_amount' => $row['discount_amount'] ?? 0,
                'tax_rate' => $row['tax_rate'] ?? 0,
            ];
        }

        return $items;
    }
}
