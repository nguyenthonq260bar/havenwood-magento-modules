<?php
declare(strict_types=1);

namespace Company\HomeContent\Block;

use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;

class Price extends Template
{
    private PriceCurrencyInterface $priceCurrency;

    public function __construct(Context $context, PriceCurrencyInterface $priceCurrency, array $data = [])
    {
        parent::__construct($context, $data);
        $this->priceCurrency = $priceCurrency;
    }

    public function getCurrencySymbol(): string
    {
        return (string)$this->priceCurrency->getCurrencySymbol();
    }

    public function format(float $value): string
    {
        return $this->priceCurrency->format($value, false, 0);
    }
}
