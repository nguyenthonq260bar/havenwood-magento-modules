<?php
/**
 * Sends installation booking status emails to the customer.
 */
declare(strict_types=1);

namespace Company\InstallationBooking\Model\Email;

use Company\InstallationBooking\Model\Booking;
use Company\InstallationBooking\Model\Config;
use Magento\Framework\App\Area;
use Magento\Framework\Escaper;
use Magento\Framework\Mail\Template\TransportBuilder;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

class Sender
{
    /**
     * @param TransportBuilder $transportBuilder
     * @param Escaper $escaper
     * @param Config $config
     * @param StoreManagerInterface $storeManager
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly TransportBuilder $transportBuilder,
        private readonly Escaper $escaper,
        private readonly Config $config,
        private readonly StoreManagerInterface $storeManager,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @param Booking $booking
     * @param string $fromStatus
     * @param string $toStatus
     * @return void
     */
    public function sendStatusUpdate(Booking $booking, string $fromStatus, string $toStatus): void
    {
        $email = trim((string)$booking->getData('customer_email'));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        $storeId = (int)$this->storeManager->getStore()->getId();
        $templateId = $this->config->getEmailTemplate($storeId);
        if ($templateId === '') {
            return;
        }

        try {
            $transport = $this->transportBuilder
                ->setTemplateIdentifier($templateId)
                ->setTemplateOptions(['area' => Area::AREA_FRONTEND, 'store' => $storeId])
                ->setTemplateVars([
                    'data' => [
                        'order_increment_id' => $this->escaper->escapeHtml((string)$booking->getData('order_increment_id')),
                        'status' => $this->escaper->escapeHtml($booking->getStatusLabel()),
                        'installation_date' => $this->escaper->escapeHtml((string)$booking->getData('installation_date')),
                        'time_slot' => $this->escaper->escapeHtml((string)$booking->getData('time_slot')),
                        'installation_address' => $this->formatText((string)$booking->getData('installation_address')),
                        'contact_phone' => $this->escaper->escapeHtml((string)$booking->getData('contact_phone')),
                        'admin_note' => $this->formatText((string)$booking->getData('admin_note')),
                        'customer_name' => $this->escaper->escapeHtml((string)$booking->getData('customer_name')),
                    ],
                ])
                ->setFromByScope($this->config->getEmailIdentity($storeId), $storeId)
                ->addTo($email, (string)$booking->getData('customer_name'))
                ->getTransport();

            $transport->sendMessage();
        } catch (\Throwable $exception) {
            $this->logger->error(
                sprintf(
                    'Installation booking email failed for booking #%s (%s -> %s): %s',
                    (string)$booking->getId(),
                    $fromStatus,
                    $toStatus,
                    $exception->getMessage()
                )
            );
        }
    }

    /**
     * Escape giá trị khách nhập rồi giữ xuống dòng trong email HTML.
     *
     * @param string $value
     * @return string
     */
    private function formatText(string $value): string
    {
        return nl2br($this->escaper->escapeHtml($value));
    }
}
