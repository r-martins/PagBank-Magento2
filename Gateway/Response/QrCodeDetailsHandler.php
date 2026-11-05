<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Gateway\Response;

use RicardoMartins\PagBank\Gateway\Config\Config;
use RicardoMartins\PagBank\Model\Partner\Branding;
use Magento\Payment\Gateway\Data\PaymentDataObjectInterface;
use Magento\Payment\Gateway\Response\HandlerInterface;
use Magento\Sales\Model\Order\Payment;

class QrCodeDetailsHandler implements HandlerInterface
{
    public function __construct(
        private readonly Config $config,
        private readonly Branding $branding
    ) {
    }

    /**
     * @inheritDoc
     */
    public function handle(array $handlingSubject, array $response)
    {
        if (!isset($handlingSubject['payment'])) {
            throw new \InvalidArgumentException('Invalid response from gateway');
        }

        /** @var PaymentDataObjectInterface $paymentDataObject */
        $paymentDataObject = $handlingSubject['payment'];

        /** @var Payment $payment */
        $payment = $paymentDataObject->getPayment();

        if (!isset($response['qr_codes'])) {
            throw new \InvalidArgumentException('Invalid response from gateway');
        }

        $qrCodes = $response['qr_codes'][0];
        $qrCodesLinks = $qrCodes['links'] ?? [];
        $data = [];

        foreach ($qrCodesLinks as $qrcodesLink) {
            if (!is_array($qrcodesLink)) {
                continue;
            }
            $href = (string) ($qrcodesLink['href'] ?? '');
            $media = (string) ($qrcodesLink['media'] ?? '');
            $rel = strtoupper((string) ($qrcodesLink['rel'] ?? ''));
            if ($href !== '' && ($media === 'image/png' || $rel === 'QRCODE.PNG')) {
                $data['payment_link_qrcode'] = $href;
            }
        }

        $storeId = $payment->getOrder() ? $payment->getOrder()->getStoreId() : null;
        $detector = $this->config->getPartnerDetector($storeId);
        $isSandbox = $detector->isSandbox();
        $billId = isset($response['partner_bill_id']) ? (string) $response['partner_bill_id'] : '';
        $chargeId = '';
        if (!empty($response['charges'][0]['id'])) {
            $chargeId = (string) $response['charges'][0]['id'];
        } elseif (!empty($response['partner_charge_id'])) {
            $chargeId = (string) $response['partner_charge_id'];
        }

        $data['payment_id'] = $response['id'];
        $data['payment_text_pix'] = $qrCodes['text'] ?? '';
        $data['expiration_date'] = $qrCodes['expiration_date'] ?? '';
        $data['is_sandbox'] = $isSandbox;
        $data['partner'] = $detector->getPartner();
        $data['connect_key_fp'] = $detector->fingerprint();
        if ($billId !== '') {
            $data['partner_bill_id'] = $billId;
        }
        if ($chargeId !== '') {
            $data['charge_id'] = $chargeId;
        }

        $chargeLink = $this->branding->withDetector($detector)->adminPortalUrl(
            $billId !== '' ? $billId : null,
            $chargeId !== '' ? $chargeId : null,
            $isSandbox
        );
        if ($chargeLink) {
            $data['charge_link'] = $chargeLink;
        }

        try {
            $additionalInfo = $payment->getAdditionalInformation();
            $payment->setAdditionalInformation(array_merge($additionalInfo, $data));
        } catch (\Exception $e) {}
    }
}
