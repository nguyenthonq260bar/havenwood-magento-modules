<?php
/**
 * Shipping carrier for orders created from an accepted quotation.
 *
 * The carrier only produces a rate for quotes explicitly marked by
 * Company\QuoteRequest\Model\OrderConverter (data key "quote_request_shipping_fee").
 * In every other quote - in particular the regular customer checkout - it
 * returns no rate, therefore it is never displayed and cannot alter the
 * existing shipping configuration.
 */
declare(strict_types=1);

namespace Company\QuoteRequest\Model\Carrier;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Quote\Model\Quote\Address\RateRequest;
use Magento\Quote\Model\Quote\Address\RateResult\ErrorFactory;
use Magento\Quote\Model\Quote\Address\RateResult\MethodFactory;
use Magento\Shipping\Model\Carrier\AbstractCarrier;
use Magento\Shipping\Model\Carrier\CarrierInterface;
use Magento\Shipping\Model\Rate\ResultFactory;
use Company\QuoteRequest\Model\Money;
use Psr\Log\LoggerInterface;

class QuoteDelivery extends AbstractCarrier implements CarrierInterface
{
    public const METHOD_CODE = 'delivery';
    public const METHOD_NAME = 'quotedelivery_delivery';
    public const QUOTE_DATA_KEY = 'quote_request_shipping_fee';

    /**
     * @var string
     */
    protected $_code = 'quotedelivery';

    /**
     * @var bool
     */
    protected $_isFixed = true;

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param ErrorFactory $rateErrorFactory
     * @param LoggerInterface $logger
     * @param ResultFactory $rateResultFactory
     * @param MethodFactory $rateMethodFactory
     * @param array $data
     */
    public function __construct(
        ScopeConfigInterface $scopeConfig,
        ErrorFactory $rateErrorFactory,
        LoggerInterface $logger,
        private readonly ResultFactory $rateResultFactory,
        private readonly MethodFactory $rateMethodFactory,
        array $data = []
    ) {
        parent::__construct($scopeConfig, $rateErrorFactory, $logger, $data);
    }

    /**
     * Collect the rate defined in the accepted quotation.
     *
     * @param RateRequest $request
     * @return \Magento\Shipping\Model\Rate\Result|bool
     */
    public function collectRates(RateRequest $request)
    {
        if (!$this->getConfigFlag('active')) {
            return false;
        }

        $fee = $this->getQuotationShippingFee($request);
        if ($fee === null) {
            /* Regular checkout: this carrier never offers a rate. */
            return false;
        }

        $result = $this->rateResultFactory->create();
        $method = $this->rateMethodFactory->create();
        $method->setCarrier($this->_code);
        $method->setCarrierTitle($this->getConfigData('title'));
        $method->setMethod(self::METHOD_CODE);
        $method->setMethodTitle((string)$this->getConfigData('name'));
        $method->setPrice($fee);
        $method->setCost($fee);
        $result->append($method);

        return $result;
    }

    /**
     * @return array<string, string>
     */
    public function getAllowedMethods()
    {
        return [self::METHOD_CODE => (string)$this->getConfigData('name')];
    }

    /**
     * Read the shipping fee stored by the order converter on the quote.
     *
     * @param RateRequest $request
     * @return float|null
     */
    private function getQuotationShippingFee(RateRequest $request): ?float
    {
        foreach ((array)$request->getAllItems() as $item) {
            if (!method_exists($item, 'getQuote')) {
                continue;
            }
            $quote = $item->getQuote();
            if (!$quote) {
                continue;
            }
            $value = $quote->getData(self::QUOTE_DATA_KEY);
            if ($value !== null && $value !== '') {
                return (float)Money::toDb(Money::fromDb($value));
            }
        }

        return null;
    }
}
