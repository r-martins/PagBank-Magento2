<?php
declare(strict_types=1);

namespace RicardoMartins\PagBank\Model\CheckoutPb;

use RicardoMartins\PagBank\Gateway\Config\ConfigCheckoutPb;

/**
 * Admin preview URL (checkout.pbintegracoes.com/preview), same query contract as WooCommerce.
 */
class PreviewUrl
{
    public function __construct(
        private readonly ConfigCheckoutPb $config,
        private readonly Discount $discount,
        private readonly Installments $installments
    ) {
    }

    /**
     * @param array<string, mixed> $snapshot unsaved admin form values
     * @param array<string, mixed> $item
     */
    public function build(array $snapshot, array $item): string
    {
        $theme = (string) $this->cfg($snapshot, 'checkout_pb_theme', 'painel');
        if (!in_array($theme, ['painel', 'coluna', 'central'], true)) {
            $theme = 'painel';
        }
        $name = trim((string) $this->cfg($snapshot, 'checkout_pb_brand_name', ''));
        if ($name === '') {
            $name = 'Loja';
        }
        $methods = $this->methods($snapshot);
        $colors = array_values(array_filter([
            ConfigCheckoutPb::normalizeHex((string) $this->cfg($snapshot, 'checkout_pb_color_button', '#171717')),
            ConfigCheckoutPb::normalizeHex((string) $this->cfg($snapshot, 'checkout_pb_color_summary', '#171717')),
            ConfigCheckoutPb::normalizeHex((string) $this->cfg($snapshot, 'checkout_pb_color_background', '#f5f5f4')),
            ConfigCheckoutPb::normalizeHex((string) $this->cfg($snapshot, 'checkout_pb_color_text', '#171717')),
        ]));

        $query = [
            'theme' => $theme,
            'name' => mb_substr($name, 0, 80),
            'methods' => implode(',', $methods),
            'items' => $this->encodeJson([$item]),
            'cm' => '1',
            'ship_addr' => '1',
        ];
        if ($colors !== []) {
            $query['colors'] = implode(',', array_map(static fn ($color) => ltrim($color, '#'), $colors));
        }
        $logo = trim((string) $this->cfg($snapshot, 'checkout_pb_logo_url', ''));
        if (preg_match('#^https://#i', $logo)) {
            $query['logo'] = $logo;
        }
        $background = trim((string) $this->cfg($snapshot, 'checkout_pb_summary_bg_image', ''));
        if (preg_match('#^https://#i', $background)) {
            $query['bg'] = $background;
        }

        $shipMode = (string) $this->cfg($snapshot, 'checkout_pb_shipping_mode', 'free');
        if ($shipMode === 'fixed') {
            $raw = str_replace(',', '.', trim((string) $this->cfg($snapshot, 'checkout_pb_shipping_fixed_amount', '0')));
            $cents = is_numeric($raw) ? max(0, (int) round(((float) $raw) * 100)) : 0;
            $query['ship'] = 'FIXED';
            if ($cents > 0) {
                $query['ship_amount'] = (string) $cents;
            }
        } elseif ($shipMode === 'calculate') {
            $query['ship'] = 'CALCULATE';
        } else {
            $query['ship'] = 'FREE';
        }

        $itemCents = (int) ($item['unit_amount'] ?? 7900);
        $discountCents = $this->discount->toCents($this->discount->amount(
            (string) $this->cfg($snapshot, 'checkout_pb_discount', ''),
            $itemCents / 100,
            0.0,
            false
        ));
        if ($discountCents > 0) {
            $query['discount'] = (string) $discountCents;
        }

        $limit = (string) $this->cfg($snapshot, 'checkout_pb_installments_options_limit_installments', 'no') === 'yes';
        $max = $this->installments->maxInstallments(
            $limit,
            (int) $this->cfg($snapshot, 'checkout_pb_installments_options_max_installments', 12)
        );
        $query['imax'] = (string) ($max ?? 12);
        $free = $this->installments->interestFree(
            (string) $this->cfg($snapshot, 'checkout_pb_installment_options', 'buyer'),
            (int) $this->cfg($snapshot, 'checkout_pb_installment_options_fixed', 3),
            (int) $this->cfg($snapshot, 'checkout_pb_installments_options_min_total', 50),
            $itemCents / 100
        );
        if ($free > 0) {
            $query['ifree'] = (string) $free;
        }

        return 'https://checkout.pbintegracoes.com/preview?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * @param array<string, mixed> $snapshot
     * @return list<string>
     */
    private function methods(array $snapshot): array
    {
        $raw = $this->cfg($snapshot, 'checkout_pb_payment_methods', 'CREDIT_CARD,PIX');
        if (is_array($raw)) {
            $parts = $raw;
        } else {
            $parts = explode(',', (string) $raw);
        }
        $methods = [];
        foreach ($parts as $part) {
            $code = strtoupper(trim((string) $part));
            if (in_array($code, ['CREDIT_CARD', 'PIX', 'BOLETO'], true)) {
                $methods[] = $code;
            }
        }

        return $methods !== [] ? $methods : ['CREDIT_CARD', 'PIX'];
    }

    /**
     * @param array<string, mixed> $snapshot
     * @param mixed $default
     * @return mixed
     */
    private function cfg(array $snapshot, string $key, $default = '')
    {
        if (array_key_exists($key, $snapshot) && $snapshot[$key] !== '' && $snapshot[$key] !== null) {
            return $snapshot[$key];
        }
        $saved = $this->config->getValue($key);

        return $saved !== null && $saved !== '' ? $saved : $default;
    }

    /**
     * @param mixed $value
     */
    private function encodeJson($value): string
    {
        $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return is_string($json) ? base64_encode($json) : '';
    }
}
