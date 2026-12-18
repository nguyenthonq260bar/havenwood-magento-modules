<?php
namespace Company\HomeContent\Helper;

use Magento\Framework\App\Helper\AbstractHelper;
use Magento\Framework\App\Helper\Context;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;

class Data extends AbstractHelper
{
    public const XML_PATH = 'havenwood_home/';

    private StoreManagerInterface $storeManager;

    public function __construct(
        Context $context,
        StoreManagerInterface $storeManager
    ) {
        parent::__construct($context);
        $this->storeManager = $storeManager;
    }

    public function getConfig(string $path, $storeId = null)
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH . $path,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    public function getHeroImageUrl(): string
    {
        $file = (string) $this->getConfig('hero/image');
        if ($file === '') {
            return '';
        }

        return $this->storeManager->getStore()
            ->getBaseUrl(\Magento\Framework\UrlInterface::URL_TYPE_MEDIA) . 'havenwood/home/' . ltrim($file, '/');
    }

    public function getSocialLinks(): array
    {
        $links = [];
        foreach (['facebook', 'instagram', 'tiktok', 'youtube', 'zalo', 'x'] as $network) {
            $url = trim((string) $this->getConfig('social/' . $network));
            if ($url !== '') {
                $links[$network] = $url;
            }
        }

        return $links;
    }
}
