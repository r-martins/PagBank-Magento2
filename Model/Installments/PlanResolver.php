<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Model\Installments;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Serialize\SerializerInterface;
use Magento\Sales\Api\Data\OrderPaymentInterface;
use Magento\Sales\Model\Order;
use RicardoMartins\PagBank\Api\Connect\InstallmentsInterface;
use RicardoMartins\PagBank\Gateway\Config\Config;
use RicardoMartins\PagBank\Gateway\Config\ConfigCc;
use RicardoMartins\PagBank\Gateway\Http\Client\GeneralClient;
use RicardoMartins\PagBank\Gateway\Http\TransferFactory\GetInterestsTransferFactory;
use RicardoMartins\PagBank\Model\Request\InstallmentsFactory;

/**
 * Resolves installment plans from fees/calculate and rejects tampered counts. PB-1138
 */
class PlanResolver
{
    public const SESSION_CREDIT_CARD_BIN_KEY = 'pagbank_last_credit_card_bin';

    public function __construct(
        private readonly ConfigCc $configCc,
        private readonly Config $config,
        private readonly InstallmentsFactory $installmentsFactory,
        private readonly GetInterestsTransferFactory $getInterestsTransferFactory,
        private readonly GeneralClient $generalClient,
        private readonly CheckoutSession $checkoutSession,
        private readonly SerializerInterface $serializer
    ) {
    }

    /**
     * @param array<int, array<string, mixed>> $plans
     */
    public function findPlan(array $plans, int $installments): ?array
    {
        foreach ($plans as $plan) {
            if ((int) ($plan['installments'] ?? 0) === $installments) {
                return $plan;
            }
        }

        return null;
    }

    /**
     * @throws LocalizedException
     */
    public function assertInstallmentAllowed(
        int $installments,
        Order $order,
        OrderPaymentInterface $payment,
        ?int $creditCardBin = null
    ): void {
        $installments = (int) $installments;
        if ($installments < 1 || $installments > 18) {
            throw new LocalizedException(
                __('Invalid number of installments. Choose an available option and try again.')
            );
        }

        $storeId = (int) $order->getStoreId();
        if ($this->configCc->isEnabledInstallmentsLimit($storeId)) {
            $max = (int) $this->configCc->getInstallmentsLimit($storeId);
            if ($installments > $max) {
                throw new LocalizedException(
                    __('The number of installments selected is not available for this store.')
                );
            }
        }

        if ($installments === 1) {
            return;
        }

        if ($creditCardBin === null) {
            $creditCardBin = $this->resolveCreditCardBin($payment);
        }

        $baseGrandTotal = $this->getBaseGrandTotal($order);
        $plans = $this->getInstallmentPlans($storeId, $baseGrandTotal, $creditCardBin);

        if ($this->findPlan($plans, $installments) === null) {
            throw new LocalizedException(
                __('The number of installments selected is not available for this order.')
            );
        }
    }

    public function rememberCreditCardBin(int $creditCardBin): void
    {
        if ($creditCardBin > 0) {
            $this->checkoutSession->setData(self::SESSION_CREDIT_CARD_BIN_KEY, $creditCardBin);
        }
    }

    public function resolveCreditCardBin(OrderPaymentInterface $payment): ?int
    {
        $extensionAttributes = $payment->getExtensionAttributes();
        $paymentToken = $extensionAttributes?->getVaultPaymentToken();
        if ($paymentToken !== null) {
            $rawDetails = $paymentToken->getTokenDetails();
            if (is_string($rawDetails) && $rawDetails !== '') {
                try {
                    $details = $this->serializer->unserialize($rawDetails);
                } catch (\InvalidArgumentException $e) {
                    $details = [];
                }
                if (!empty($details['cc_bin'])) {
                    return (int) $details['cc_bin'];
                }
            }
        }

        $sessionBin = $this->checkoutSession->getData(self::SESSION_CREDIT_CARD_BIN_KEY);
        if ($sessionBin) {
            return (int) $sessionBin;
        }

        return null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getInstallmentPlans(int $storeId, float $baseGrandTotal, ?int $creditCardBin): array
    {
        $installmentsData = $this->installmentsFactory->create();
        $installmentsData->setPaymentMethods(InstallmentsInterface::PAYMENT_METHOD_TYPE_CC);
        $installmentsData->setValue($baseGrandTotal);

        if ($creditCardBin !== null && $creditCardBin > 0) {
            $installmentsData->setCreditCardBin($creditCardBin);
        }

        if ($this->config->isSandbox($storeId) && !$this->config->isVindi($storeId)) {
            $installmentsData->setCreditCardBin(555566);
        }

        if ($this->configCc->isEnabledInstallmentsLimit($storeId)) {
            $installmentsData->setMaxInstallments($this->configCc->getInstallmentsLimit($storeId));
        }

        $maxInstallmentsNoInterest = $this->configCc->getMaxInstallmentsNoInterest($baseGrandTotal, $storeId);
        if ($maxInstallmentsNoInterest > 0) {
            $installmentsData->setMaxInstallmentsNoInterest($maxInstallmentsNoInterest);
        }

        try {
            $transferObject = $this->getInterestsTransferFactory->create([
                'body' => $installmentsData->getData(),
                'store_id' => $storeId,
            ]);
            $response = $this->generalClient->placeRequest($transferObject);
        } catch (\Exception $e) {
            return [];
        }

        if (!isset($response['payment_methods']['credit_card'])) {
            return [];
        }

        $creditCardMethods = reset($response['payment_methods']['credit_card']);
        if (!is_array($creditCardMethods) || !isset($creditCardMethods['installment_plans'])) {
            return [];
        }

        return $creditCardMethods['installment_plans'];
    }

    private function getBaseGrandTotal(Order $order): float
    {
        $interestAmount = (float) ($order->getData('ricardomartins_pagbank_interest_amount') ?? 0);

        return (float) $order->getGrandTotal() - $interestAmount;
    }
}