<?php
declare(strict_types=1);

namespace Company\HomeContent\Block;

use Company\HomeContent\Helper\Data;
use Magento\Framework\App\Http\Context as HttpContext;
use Magento\Framework\View\Element\Template\Context;
use Magento\Theme\Block\Html\Footer as HtmlFooter;

class Footer extends HtmlFooter
{
    private Data $helper;

    public function __construct(
        Context $context,
        HttpContext $httpContext,
        Data $helper,
        array $data = []
    ) {
        parent::__construct($context, $httpContext, $data);
        $this->helper = $helper;
    }

    public function getSocialLinks(): array
    {
        return $this->helper->getSocialLinks();
    }

    /**
     * Nhóm link footer: dựa trên các trang CMS/module thực tế của site.
     *
     * @return array<int, array{title: string, links: array<int, array{label: string, url: string}>}>
     */
    public function getLinkGroups(): array
    {
        $groups = [
            'company' => [
                'title' => (string) __('Company'),
                'links' => [
                    ['label' => (string) __('About Us'), 'path' => 'about-us'],
                    ['label' => (string) __('Request a Quote'), 'path' => 'request-quote'],
                    ['label' => (string) __('Installation Booking'), 'path' => 'installation-booking'],
                    ['label' => (string) __('Contact Us'), 'path' => 'contact'],
                ],
            ],
            'care' => [
                'title' => (string) __('Customer Care'),
                'links' => [
                    ['label' => (string) __('Shipping & Delivery'), 'path' => 'shipping-delivery'],
                    ['label' => (string) __('Returns & Refunds'), 'path' => 'returns-refund'],
                    ['label' => (string) __('Warranty Policy'), 'path' => 'warranty-policy'],
                    ['label' => (string) __('Payment Guide'), 'path' => 'payment-guide'],
                    ['label' => (string) __('FAQ'), 'path' => 'faq'],
                ],
            ],
            'policies' => [
                'title' => (string) __('Terms & Policies'),
                'links' => [
                    ['label' => (string) __('Terms & Conditions'), 'path' => 'terms-conditions'],
                    ['label' => (string) __('Privacy & Cookies'), 'path' => 'privacy-policy-cookie-restriction-mode'],
                    ['label' => (string) __('Sitemap'), 'path' => 'sitemap.xml'],
                ],
            ],
        ];

        $result = [];
        foreach ($groups as $group) {
            $links = [];
            foreach ($group['links'] as $link) {
                $links[] = [
                    'label' => $link['label'],
                    'url' => $this->getUrl($link['path']),
                ];
            }
            $result[] = ['title' => $group['title'], 'links' => $links];
        }

        return $result;
    }

    /**
     * Copyright lấy từ config design/footer/copyright (Stores → Configuration → Design → Footer).
     */
    public function getStoreCopyright(): string
    {
        $copyright = trim((string) $this->getCopyright());

        return $copyright !== '' ? $copyright : (string) __('Havenwood Furniture. All rights reserved.');
    }
}
