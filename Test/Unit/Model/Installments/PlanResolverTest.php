<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Test\Unit\Model\Installments;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Payment;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RicardoMartins\PagBank\Gateway\Config\Config;
use RicardoMartins\PagBank\Gateway\Config\ConfigCc;
use RicardoMartins\PagBank\Gateway\Http\Client\GeneralClient;
use RicardoMartins\PagBank\Gateway\Http\TransferFactory\GetInterestsTransferFactory;
use RicardoMartins\PagBank\Model\Installments\PlanResolver;
use RicardoMartins\PagBank\Model\Request\InstallmentsFactory;

class PlanResolverTest extends TestCase
{
    private PlanResolver $planResolver;

    private ConfigCc&MockObject $configCc;

    protected function setUp(): void
    {
        $this->configCc = $this->createMock(ConfigCc::class);

        $this->planResolver = new PlanResolver(
            $this->configCc,
            $this->createMock(Config::class),
            $this->createMock(InstallmentsFactory::class),
            $this->createMock(GetInterestsTransferFactory::class),
            $this->createMock(GeneralClient::class),
            $this->createMock(CheckoutSession::class),
            new Json()
        );
    }

    public function testFindPlanReturnsMatchingPlan(): void
    {
        $plans = [
            ['installments' => 1, 'interest_free' => true],
            ['installments' => 3, 'interest_free' => true],
        ];

        $plan = $this->planResolver->findPlan($plans, 3);

        self::assertIsArray($plan);
        self::assertSame(3, $plan['installments']);
    }

    public function testFindPlanReturnsNullForUnknownCount(): void
    {
        $plans = [
            ['installments' => 1, 'interest_free' => true],
        ];

        self::assertNull($this->planResolver->findPlan($plans, 12));
    }

    public function testAssertInstallmentAllowedRejectsAboveMerchantLimit(): void
    {
        $this->configCc->method('isEnabledInstallmentsLimit')->willReturn(true);
        $this->configCc->method('getInstallmentsLimit')->willReturn('6');

        $order = $this->createMock(Order::class);
        $order->method('getStoreId')->willReturn(1);
        $payment = $this->createMock(Payment::class);

        $this->expectException(LocalizedException::class);
        $this->planResolver->assertInstallmentAllowed(12, $order, $payment);
    }

    public function testAssertInstallmentAllowedAllowsSingleInstallment(): void
    {
        $this->configCc->method('isEnabledInstallmentsLimit')->willReturn(true);
        $this->configCc->method('getInstallmentsLimit')->willReturn('3');

        $order = $this->createMock(Order::class);
        $order->method('getStoreId')->willReturn(1);
        $payment = $this->createMock(Payment::class);

        $this->planResolver->assertInstallmentAllowed(1, $order, $payment);
        self::assertTrue(true);
    }
}