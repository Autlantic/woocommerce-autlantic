<?php

declare(strict_types=1);

namespace Autlantic\WooCommerce;

use Autlantic\Billing\AutlanticBillingException;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Merchant amount ceiling from hosted GET /v1/account, cached for checkout.
 */
final class Amount_Limit
{
    public const FALLBACK = 500.0;
    public const CACHE_TTL = 3 * HOUR_IN_SECONDS;
    private const TRANSIENT_PREFIX = 'autlantic_wc_max_usdc_';

    /**
     * Parse maxAmountUsdc from GET /v1/account. Invalid values fall back to 500.
     *
     * @param array<string, mixed> $account
     */
    public static function parse_max_amount_usdc(array $account): float
    {
        $raw = $account['maxAmountUsdc'] ?? null;
        $max = is_numeric($raw) ? (float) $raw : 0.0;

        return $max > 0 ? $max : self::FALLBACK;
    }

    public static function cache_key(?Gateway $gateway = null): string
    {
        $gateway ??= Client_Factory::gateway();
        $api_key = $gateway instanceof Gateway ? trim((string) $gateway->get_option('api_key', '')) : '';
        $api_url = $gateway instanceof Gateway ? trim((string) $gateway->get_option('api_url', '')) : '';

        return self::TRANSIENT_PREFIX . md5($api_key . '|' . $api_url);
    }

    public static function clear_cache(?Gateway $gateway = null): void
    {
        delete_transient(self::cache_key($gateway));
    }

    /**
     * Effective checkout max for this store. Fail closed to 500 if the API is unreachable.
     */
    public static function max_amount_usdc(?Gateway $gateway = null, bool $refresh = false): float
    {
        $gateway ??= Client_Factory::gateway();
        $key = self::cache_key($gateway);
        if (!$refresh) {
            $cached = get_transient($key);
            if (is_numeric($cached) && (float) $cached > 0) {
                return (float) $cached;
            }
        }

        $max = self::FALLBACK;
        try {
            $billing = Client_Factory::from_gateway($gateway, 'checkout');
            $account = $billing->getAccount();
            $max = self::parse_max_amount_usdc(is_array($account) ? $account : []);
        } catch (AutlanticBillingException $e) {
            unset($e);
            $cached = get_transient($key);
            if (is_numeric($cached) && (float) $cached > 0) {
                return (float) $cached;
            }
        } catch (\Throwable $e) {
            unset($e);
        }

        set_transient($key, $max, self::CACHE_TTL);

        return $max;
    }

    public static function checkout_notice_text(float $max, ?string $token = null): string
    {
        $token ??= Order_Meta::store_settlement_token();

        return sprintf(
            /* translators: 1: USDC or EURC, 2: amount */
            __('%1$s payments are available up to %2$s %1$s for this store.', 'autlantic-billing-for-woocommerce'),
            $token,
            number_format_i18n($max, 0),
        );
    }

    public static function maybe_checkout_notice(): void
    {
        $text = self::over_limit_notice_text();
        if ($text === null) {
            return;
        }

        if (!wc_has_notice($text, 'notice') && !wc_has_notice($text, 'error')) {
            wc_add_notice($text, 'notice');
        }
    }

    /**
     * Blocks cart/checkout validate through the Store API, which only surfaces error notices.
     *
     * @param \WP_Error $errors
     * @param mixed     $cart
     */
    public static function store_api_cart_errors($errors, $cart = null): void
    {
        unset($cart);
        if (!$errors instanceof \WP_Error) {
            return;
        }

        $text = self::over_limit_notice_text();
        if ($text === null) {
            return;
        }

        $errors->add('autlantic_amount_limit', $text);
    }

    private static function over_limit_notice_text(): ?string
    {
        $gateway = Client_Factory::gateway();
        if (!$gateway instanceof Gateway || $gateway->enabled !== 'yes') {
            return null;
        }
        if (!Order_Meta::store_currency_supported()) {
            return null;
        }

        $total = 0.0;
        if (function_exists('WC') && WC()->cart) {
            $total = (float) WC()->cart->get_total('edit');
        }
        if ($total <= 0) {
            return null;
        }

        $max = Gateway::max_amount_usdc();
        if ($total <= $max) {
            return null;
        }

        return self::checkout_notice_text($max);
    }
}
