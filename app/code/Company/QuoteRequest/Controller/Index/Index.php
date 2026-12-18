<?php
/**
 * Request a quote form.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Controller\Index;

use Company\QuoteRequest\Model\Config;
use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\View\Result\PageFactory;

class Index extends Action implements HttpGetActionInterface
{
    /**
     * @param Context $context
     * @param PageFactory $resultPageFactory
     * @param Config $config
     */
    public function __construct(
        Context $context,
        private readonly PageFactory $resultPageFactory,
        private readonly Config $config
    ) {
        parent::__construct($context);
    }

    /**
     * @return \Magento\Framework\Controller\ResultInterface
     */
    public function execute()
    {
        $resultPage = $this->resultPageFactory->create();
        $resultPage->getConfig()->getTitle()->set(__('Request a Quote'));

        if (!$this->config->isEnabled()) {
            $this->messageManager->addNoticeMessage(__('Request a Quote is currently unavailable.'));
        }

        return $resultPage;
    }
}
