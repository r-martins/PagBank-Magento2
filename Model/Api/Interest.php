<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Model\Api;

use Magento\Checkout\Model\Session;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Api\CartTotalRepositoryInterface;
use RicardoMartins\PagBank\Api\InterestInterface;
use RicardoMartins\PagBank\Gateway\Config\ConfigCc;
use RicardoMartins\PagBank\Model\Installments\PlanResolver;

class Interest implements InterestInterface
{
    /**
     * @param CartRepositoryInterface $cartRepository
     * @param CartTotalRepositoryInterface $cartTotalRepository
     * @param ConfigCc $config
     * @param Session $checkoutSession
     */
    public function __construct(
        private readonly CartRepositoryInterface $cartRepository,
        private readonly CartTotalRepositoryInterface $cartTotalRepository,
        private readonly ConfigCc $config,
        private readonly Session $checkoutSession,
        private readonly PlanResolver $planResolver
    ) {}

    /**
     * @inheritDoc
     */
    public function execute(int $cartId, int $installment, int $creditCardBin)
    {
        $quote = $totalRepository = $installmentsList = null;

        try {
            $quote = $this->cartRepository->getActive($cartId);
            $totalRepository = $this->cartTotalRepository->get($cartId);
        } catch (\Exception $e) {
            return __('Quote not found');
        }

        $storeId = (int) $quote->getStoreId();
        $this->planResolver->rememberCreditCardBin($creditCardBin);

        if ($installment < 1 || $installment > 18) {
            return __('Invalid number of installments. Choose an available option and try again.');
        }

        try {
            $installmentsList = $this->checkoutSession->getInstallments();
        } catch (\Exception $e) {}

        if (!$installmentsList) {
            try {
                $priorInterest = (float) ($quote->getData('ricardomartins_pagbank_interest_amount') ?? 0);
                $grandTotalAmount = $totalRepository->getGrandTotal() - $priorInterest;
                $installmentsList = $this->planResolver->getInstallmentPlans(
                    $storeId,
                    (float) $grandTotalAmount,
                    $creditCardBin
                );
            } catch (\Exception $e) {
                return false;
            }
        }

        if ($installment > 1 && $this->config->isEnabledInstallmentsLimit($storeId)) {
            $maxInstallments = (int) $this->config->getInstallmentsLimit($storeId);
            if ($installment > $maxInstallments) {
                return __('The number of installments selected is not available for this store.');
            }
        }

        $selectedPlan = $this->planResolver->findPlan($installmentsList, $installment);
        if ($selectedPlan === null) {
            return __('The number of installments selected is not available for this order.');
        }

        $interestAmount = 0;
        if (!$selectedPlan['interest_free']) {
            $interestAmount = $selectedPlan['amount']['fees']['buyer']['interest']['total'];
            $interestAmount = $interestAmount / 100;
        }

        try {
            $quote->setData('ricardomartins_pagbank_interest_amount', $interestAmount);
            $quote->setData('ricardomartins_pagbank_interest_base_amount', $interestAmount);
            $this->cartRepository->save($quote);
        } catch (\Exception $e) {
            return false;
        }

        return true;
    }
}
