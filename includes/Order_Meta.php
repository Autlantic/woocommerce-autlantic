<?php

declare(strict_types=1);

namespace Autlantic\WooCommerce;

use Autlantic\Billing\Settlement;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Order meta keys and helpers shared across gateway, webhooks, and admin.
 */
final class Order_Meta
{
    public const PAYMENT_LINK_ID = '_autlantic_payment_link_id';
    public const PAYMENT_LINK_URL = '_autlantic_payment_link_url';
    public const PAYMENT_ID = '_autlantic_payment_id';
    public const SUBSCRIPTION_ID = '_autlantic_subscription_id';
    public const INVOICE_ID = '_autlantic_invoice_id';
    public const CHECKOUT_URL = '_autlantic_checkout_url';
    public const TX_HASH = '_autlantic_tx_hash';
    public const MODE = '_autlantic_mode';
    public const MERCHANT_REF = '_autlantic_merchant_ref';
    public const LINK_AMOUNT = '_autlantic_link_amount_usdc';
    public const SETTLEMENT_TOKEN = '_autlantic_settlement_token';

    /**
     * Pending wallet used only until hosted checkout replaces it.
     * Hosted UI calls POST /checkout/subscribe/:id/wallet before pay.
     */
    public const PENDING_CUSTOMER_WALLET = '0x0000000000000000000000000000000000000001';

    public static function set(\WC_Order $order, string $key, string $value): void
    {
        $order->update_meta_data($key, $value);
    }

    public static function get(\WC_Order $order, string $key): string
    {
        return (string) $order->get_meta($key, true);
    }

    public static function find_by_meta(string $key, string $value): ?\WC_Order
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        $orders = wc_get_orders([
            'limit' => 1,
            'type' => ['shop_order', 'shop_subscription'],
            'meta_key' => $key,
            'meta_value' => $value,
            'return' => 'objects',
        ]);

        $order = $orders[0] ?? null;

        return $order instanceof \WC_Order ? $order : null;
    }

    /**
     * Order total in hosted major units. Field name stays amountUsdc on the API.
     */
    public static function amount_usdc(\WC_Order $order): float
    {
        return round((float) $order->get_total(), 6);
    }

    public static function store_currency_supported(): bool
    {
        if (!function_exists('get_woocommerce_currency')) {
            return false;
        }

        return Settlement::isSupportedStoreCurrency(get_woocommerce_currency());
    }

    public static function currency_supported(\WC_Order $order): bool
    {
        return Settlement::isSupportedStoreCurrency($order->get_currency());
    }

    public static function settlement_token(\WC_Order $order): string
    {
        return Settlement::settlementTokenForStoreCurrency($order->get_currency());
    }

    public static function store_settlement_token(): string
    {
        if (!function_exists('get_woocommerce_currency')) {
            return Settlement::TOKEN_USDC;
        }

        $currency = get_woocommerce_currency();
        if (!Settlement::isSupportedStoreCurrency($currency)) {
            return Settlement::TOKEN_USDC;
        }

        return Settlement::settlementTokenForStoreCurrency($currency);
    }

    public static function default_checkout_title(?string $token = null): string
    {
        $token ??= self::store_settlement_token();

        return sprintf(
            /* translators: %s: USDC or EURC */
            __('%s (Autlantic)', 'autlantic-billing-for-woocommerce'),
            $token,
        );
    }

    public static function default_checkout_description(?string $token = null): string
    {
        $token ??= self::store_settlement_token();

        return sprintf(
            /* translators: %s: USDC or EURC */
            __('Pay with %s on Base. You will connect a wallet on Autlantic checkout.', 'autlantic-billing-for-woocommerce'),
            $token,
        );
    }

    public static function resolved_checkout_title(string $saved): string
    {
        $saved = trim($saved);
        if ($saved === '' || $saved === 'USDC (Autlantic)' || $saved === 'EURC (Autlantic)') {
            return self::default_checkout_title();
        }

        return $saved;
    }

    public static function resolved_checkout_description(string $saved): string
    {
        $saved = trim($saved);
        $defaults = [
            'Pay with USDC on Base. You will connect a wallet on Autlantic checkout.',
            'Pay with EURC on Base. You will connect a wallet on Autlantic checkout.',
            'Pay with USDC on Base via Autlantic.',
            'Pay with EURC on Base via Autlantic.',
        ];
        if ($saved === '' || in_array($saved, $defaults, true)) {
            return self::default_checkout_description();
        }

        return $saved;
    }
}
