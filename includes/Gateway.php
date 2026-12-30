<?php

declare(strict_types=1);

namespace Autlantic\WooCommerce;

use Autlantic\Billing\AutlanticBillingException;
use Autlantic\Billing\Settlement;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * WooCommerce payment gateway for Autlantic Billing (USDC or EURC on Base).
 */
final class Gateway extends \WC_Payment_Gateway
{
    public function __construct()
    {
        $this->id = 'autlantic';
        $this->method_title = __('Autlantic Billing', 'autlantic-billing-for-woocommerce');
        $this->method_description = __(
            'Accept USDC or EURC on Base. Buyers pay via hosted Autlantic checkout. Funds settle to your merchant payout wallet.',
            'autlantic-billing-for-woocommerce',
        );
        $this->has_fields = false;
        $this->supports = ['products', 'refunds'];

        if (Subscriptions::is_active()) {
            $this->supports = array_merge($this->supports, Subscriptions::gateway_supports());
        }

        $this->init_form_fields();
        $this->init_settings();

        $this->title = Order_Meta::resolved_checkout_title(
            (string) $this->get_option('title', Order_Meta::default_checkout_title()),
        );
        $this->description = Order_Meta::resolved_checkout_description(
            (string) $this->get_option(
                'description',
                Order_Meta::default_checkout_description(),
            ),
        );
        $this->enabled = $this->get_option('enabled', 'no');
        $this->icon = AUTLANTIC_WC_PLUGIN_URL . 'assets/img/mark-64.png';

        add_filter('woocommerce_gateway_icon', [$this, 'branded_icon'], 10, 2);
        add_action(
            'woocommerce_update_options_payment_gateways_' . $this->id,
            [$this, 'process_admin_options'],
        );
        add_action('woocommerce_thankyou_' . $this->id, [$this, 'thankyou_panel']);
    }

    /**
     * @param string $icon
     * @param string $gateway_id
     */
    public function branded_icon($icon, $gateway_id): string
    {
        if ($gateway_id !== $this->id) {
            return (string) $icon;
        }

        return '<img src="' . esc_url(AUTLANTIC_WC_PLUGIN_URL . 'assets/img/mark-64.png')
            . '" alt="' . esc_attr__('Autlantic', 'autlantic-billing-for-woocommerce')
            . '" style="height:24px;width:auto;vertical-align:middle;" />';
    }

    public function admin_options(): void
    {
        $webhook_url = rest_url('autlantic/v1/webhook');
        echo '<img src="' . esc_url(AUTLANTIC_WC_PLUGIN_URL . 'assets/img/wordmark.svg')
            . '" alt="Autlantic" style="height:28px;width:auto;margin:8px 0 4px;" />';
        echo '<p>' . esc_html__(
            'USDC or EURC on Base. Customers pay on hosted Autlantic checkout. Funds settle to your payout wallet.',
            'autlantic-billing-for-woocommerce',
        ) . '</p>';
        echo '<p><strong>' . esc_html__('Webhook URL', 'autlantic-billing-for-woocommerce') . '</strong><br /><code style="user-select:all;">'
            . esc_html($webhook_url) . '</code></p>';
        Admin_Tools::render_panel();
        parent::admin_options();
    }

    public function init_form_fields(): void
    {
        $webhook_url = rest_url('autlantic/v1/webhook');

        $this->form_fields = [
            'enabled' => [
                'title' => __('Enable / Disable', 'autlantic-billing-for-woocommerce'),
                'type' => 'checkbox',
                'label' => __('Enable Autlantic Billing', 'autlantic-billing-for-woocommerce'),
                'default' => 'no',
            ],
            'title' => [
                'title' => __('Title', 'autlantic-billing-for-woocommerce'),
                'type' => 'text',
                'description' => __('Shown to customers at checkout.', 'autlantic-billing-for-woocommerce'),
                'default' => Order_Meta::default_checkout_title(),
                'desc_tip' => true,
            ],
            'description' => [
                'title' => __('Description', 'autlantic-billing-for-woocommerce'),
                'type' => 'textarea',
                'default' => Order_Meta::default_checkout_description(),
            ],
            'api_key' => [
                'title' => __('API key', 'autlantic-billing-for-woocommerce'),
                'type' => 'password',
                'description' => __(
                    'From the Autlantic merchant portal. Use abk_test_… for Test or abk_live_… for Live.',
                    'autlantic-billing-for-woocommerce',
                ),
                'default' => '',
                'desc_tip' => true,
            ],
            'webhook_secret' => [
                'title' => __('Webhook signing secret', 'autlantic-billing-for-woocommerce'),
                'type' => 'password',
                'description' => sprintf(
                    /* translators: %s: webhook URL */
                    __(
                        'Required. Portal → Webhooks → endpoint secret for this store. Register this URL: %s',
                        'autlantic-billing-for-woocommerce',
                    ),
                    esc_html($webhook_url),
                ),
                'default' => '',
            ],
            'payout_address' => [
                'title' => __('Payout wallet override (EVM)', 'autlantic-billing-for-woocommerce'),
                'type' => 'text',
                'description' => __(
                    'Optional. Leave blank to use the Billing account (payout wallet) from Autlantic portal → Billing settings. That wallet applies to both Test and Live keys for the merchant. Fill this only to override the settlement address on checkouts from this store.',
                    'autlantic-billing-for-woocommerce',
                ),
                'default' => '',
                'desc_tip' => true,
            ],
            'api_url' => [
                'title' => __('API base URL', 'autlantic-billing-for-woocommerce'),
                'type' => 'text',
                'description' => __('Default https://billing.autlantic.com. Change only for staging.', 'autlantic-billing-for-woocommerce'),
                'default' => 'https://billing.autlantic.com',
                'desc_tip' => true,
            ],
            'merchant_id' => [
                'title' => __('Merchant ID', 'autlantic-billing-for-woocommerce'),
                'type' => 'text',
                'description' => __('Optional. Usually inferred from the API key.', 'autlantic-billing-for-woocommerce'),
                'default' => '',
                'desc_tip' => true,
            ],
            'order_status_on_paid' => [
                'title' => __('Order status after payment', 'autlantic-billing-for-woocommerce'),
                'type' => 'select',
                'options' => [
                    'processing' => __('Processing', 'autlantic-billing-for-woocommerce'),
                    'completed' => __('Completed', 'autlantic-billing-for-woocommerce'),
                ],
                'default' => 'processing',
            ],
            'logging' => [
                'title' => __('Debug log', 'autlantic-billing-for-woocommerce'),
                'type' => 'checkbox',
                'label' => __('Also log info-level Autlantic events to WooCommerce → Status → Logs', 'autlantic-billing-for-woocommerce'),
                'default' => 'no',
            ],
        ];
    }

    /**
     * Merchant USDC ceiling from hosted GET /v1/account (500 until KYC approved).
     * Fail closed to 500 if the account response is unavailable.
     * Filter: autlantic_wc_max_amount_usdc
     */
    public static function max_amount_usdc(): float
    {
        $merchant_max = Amount_Limit::max_amount_usdc();
        $max = (float) apply_filters('autlantic_wc_max_amount_usdc', $merchant_max);

        return $max > 0 ? $max : Amount_Limit::FALLBACK;
    }

    public function is_available(): bool
    {
        if (!parent::is_available()) {
            return false;
        }

        if (trim((string) $this->get_option('api_key', '')) === '') {
            return false;
        }

        if (trim((string) $this->get_option('webhook_secret', '')) === '') {
            return false;
        }

        if (!Order_Meta::store_currency_supported()) {
            return false;
        }

        $total = 0.0;
        if (function_exists('WC') && WC()->cart) {
            $total = (float) WC()->cart->get_total('edit');
        }
        if ($total > self::max_amount_usdc()) {
            return false;
        }

        return true;
    }

    /**
     * @param int $order_id
     * @return array{result: string, redirect?: string, messages?: string}
     */
    public function process_payment($order_id): array
    {
        $order = wc_get_order($order_id);
        if (!$order instanceof \WC_Order) {
            wc_add_notice(__('Order not found.', 'autlantic-billing-for-woocommerce'), 'error');

            return ['result' => 'fail'];
        }

        if (!Order_Meta::currency_supported($order)) {
            wc_add_notice(
                __('Autlantic Billing supports USD, USDC, EUR, or EURC store currency.', 'autlantic-billing-for-woocommerce'),
                'error',
            );

            return ['result' => 'fail'];
        }

        $amount = Order_Meta::amount_usdc($order);
        if ($amount <= 0) {
            wc_add_notice(__('Order total must be greater than zero.', 'autlantic-billing-for-woocommerce'), 'error');

            return ['result' => 'fail'];
        }

        try {
            if (Subscriptions::order_contains_subscription($order)) {
                return $this->process_subscription_payment($order, $amount);
            }

            return $this->process_one_time_payment($order, $amount);
        } catch (AutlanticBillingException $e) {
            $this->log_error('process_payment failed: ' . $e->getMessage(), $e);
            Checkout_Errors::record_exception($e);
            wc_add_notice(
                __('Autlantic payment failed. Please try again or contact the store.', 'autlantic-billing-for-woocommerce'),
                'error',
            );

            return ['result' => 'fail'];
        } catch (\Throwable $e) {
            $this->log_error('process_payment unexpected: ' . $e->getMessage(), $e);
            Checkout_Errors::record_exception($e);
            wc_add_notice(__('Autlantic payment failed. Please try again.', 'autlantic-billing-for-woocommerce'), 'error');

            return ['result' => 'fail'];
        }
    }

    /**
     * Keep existing secret when the password field is submitted empty.
     *
     * @param string $key
     * @param mixed $value
     */
    public function validate_api_key_field($key, $value): string
    {
        $value = is_string($value) ? trim(wp_unslash($value)) : '';
        if ($value === '') {
            return (string) $this->get_option($key, '');
        }

        return $value;
    }

    /**
     * @param string $key
     * @param mixed $value
     */
    public function validate_webhook_secret_field($key, $value): string
    {
        $value = is_string($value) ? trim(wp_unslash($value)) : '';
        if ($value === '') {
            return (string) $this->get_option($key, '');
        }

        return $value;
    }

    /**
     * @param string $key
     * @param mixed $value
     */
    public function validate_api_url_field($key, $value): string
    {
        $value = is_string($value) ? trim(wp_unslash($value)) : '';
        if ($value === '') {
            return 'https://billing.autlantic.com';
        }
        $value = esc_url_raw($value);
        if ($value === '' || !preg_match('#^https://#i', $value)) {
            \WC_Admin_Settings::add_error(
                __('API base URL must be a valid https URL.', 'autlantic-billing-for-woocommerce'),
            );

            return (string) $this->get_option($key, 'https://billing.autlantic.com');
        }

        return untrailingslashit($value);
    }

    /**
     * @return array{result: string, redirect: string}
     */
    private function process_one_time_payment(\WC_Order $order, float $amount): array
    {
        $existing_link_id = Order_Meta::get($order, Order_Meta::PAYMENT_LINK_ID);
        $existing_url = Order_Meta::get($order, Order_Meta::PAYMENT_LINK_URL);
        if ($existing_url === '') {
            $existing_url = Order_Meta::get($order, Order_Meta::CHECKOUT_URL);
        }
        $stored_amount = Order_Meta::get($order, Order_Meta::LINK_AMOUNT);
        $amount_unchanged = $stored_amount !== ''
            && Order_Match::amount_matches((float) $stored_amount, $amount);
        $token = Order_Meta::settlement_token($order);
        $stored_token = Order_Meta::get($order, Order_Meta::SETTLEMENT_TOKEN);
        $token_unchanged = $stored_token === $token
            || ($stored_token === '' && $token === Settlement::TOKEN_USDC);

        if ($existing_link_id !== '' && $existing_url !== '' && $amount_unchanged && $token_unchanged && !$order->is_paid()) {
            $this->log(sprintf('Reusing payment link %s for order %d', $existing_link_id, $order->get_id()));

            return [
                'result' => 'success',
                'redirect' => $existing_url,
            ];
        }

        if ($amount > self::max_amount_usdc()) {
            throw new AutlanticBillingException(
                sprintf(
                    'Order total %.2f %s is above the Autlantic maximum of %.0f %s for this store.',
                    $amount,
                    $token,
                    self::max_amount_usdc(),
                    $token,
                ),
                'validation',
            );
        }

        $billing = Client_Factory::from_gateway($this, 'checkout');

        $merchant_ref_prefix = 'woo_' . $order->get_id();
        $success_url = $this->get_return_url($order);
        $cancel_url = $order->get_checkout_payment_url();

        $body = [
            'amountUsdc' => $amount,
            'settlementToken' => $token,
            'merchantRefPrefix' => $merchant_ref_prefix,
            'description' => sprintf('WooCommerce order #%s', $order->get_order_number()),
            'maxUses' => 1,
            'successUrl' => $success_url,
            'cancelUrl' => $cancel_url,
            'collectEmail' => true,
            'metadata' => [
                'woo_order_id' => (string) $order->get_id(),
                'woo_order_key' => $order->get_order_key(),
                'woo_site' => home_url('/'),
            ],
        ];

        $payout = Client_Factory::payout_address($this);
        if ($payout !== '') {
            $body['payoutAddressEvm'] = $payout;
        }

        // Create the new link first. Only disable the previous link after success so a
        // failed create (e.g. amount cap) does not leave the order on a disabled link.
        $created = $billing->createPaymentLink($body);
        $payment_link = is_array($created['paymentLink'] ?? null) ? $created['paymentLink'] : [];
        $url = (string) ($created['url'] ?? '');
        $link_id = (string) ($payment_link['id'] ?? '');

        if ($url === '' || $link_id === '') {
            throw new AutlanticBillingException(
                'Payment link response missing url or id',
                'api_error',
            );
        }

        if ($existing_link_id !== '' && $existing_link_id !== $link_id) {
            try {
                $billing->disablePaymentLink($existing_link_id);
                $this->log(sprintf('Disabled previous payment link %s', $existing_link_id));
            } catch (AutlanticBillingException $e) {
                $this->log('disablePaymentLink: ' . $e->getMessage());
            }
        }

        Order_Meta::set($order, Order_Meta::PAYMENT_LINK_ID, $link_id);
        Order_Meta::set($order, Order_Meta::PAYMENT_LINK_URL, $url);
        Order_Meta::set($order, Order_Meta::CHECKOUT_URL, $url);
        Order_Meta::set($order, Order_Meta::MERCHANT_REF, $merchant_ref_prefix);
        Order_Meta::set($order, Order_Meta::MODE, $billing->mode);
        Order_Meta::set($order, Order_Meta::LINK_AMOUNT, (string) $amount);
        Order_Meta::set($order, Order_Meta::SETTLEMENT_TOKEN, $token);
        $order->update_status(
            'pending',
            sprintf(
                /* translators: %s: USDC or EURC */
                __('Awaiting %s payment via Autlantic checkout.', 'autlantic-billing-for-woocommerce'),
                $token,
            ),
        );
        $order->save();

        Checkout_Errors::clear();
        $this->log(sprintf('Created payment link %s for order %d', $link_id, $order->get_id()));

        return [
            'result' => 'success',
            'redirect' => $url,
        ];
    }

    /**
     * @return array{result: string, redirect: string}
     */
    private function process_subscription_payment(\WC_Order $order, float $amount): array
    {
        $period = Subscriptions::billing_period_for_order($order);
        if ($period === null) {
            throw new AutlanticBillingException(
                'Subscription interval must be every 1–12 weeks or months, or every 1 year for Autlantic.',
                'validation',
            );
        }

        $token = Order_Meta::settlement_token($order);
        if ($amount > self::max_amount_usdc()) {
            throw new AutlanticBillingException(
                sprintf(
                    'Order total %.2f %s is above the Autlantic maximum of %.0f %s for this store.',
                    $amount,
                    $token,
                    self::max_amount_usdc(),
                    $token,
                ),
                'validation',
            );
        }

        $billing = Client_Factory::from_gateway($this, 'checkout');
        $merchant_ref = 'woo_sub_' . $order->get_id();
        $success_url = $this->get_return_url($order);
        $cancel_url = $order->get_checkout_payment_url();

        $body = [
            'merchantRef' => $merchant_ref,
            'customerWallet' => Order_Meta::PENDING_CUSTOMER_WALLET,
            'amountUsdc' => $amount,
            'settlementToken' => $token,
            'interval' => $period['interval'],
            'intervalCount' => $period['intervalCount'],
            'successUrl' => $success_url,
            'cancelUrl' => $cancel_url,
            'metadata' => [
                'woo_order_id' => (string) $order->get_id(),
                'woo_order_key' => $order->get_order_key(),
                'woo_site' => home_url('/'),
                'woo_pending_wallet' => '1',
            ],
        ];

        $payout = Client_Factory::payout_address($this);
        if ($payout !== '') {
            $body['payoutAddressEvm'] = $payout;
        }

        $created = $billing->createSubscription($body);
        $subscription = is_array($created['subscription'] ?? null) ? $created['subscription'] : [];
        $invoice = is_array($created['invoice'] ?? null) ? $created['invoice'] : [];
        $checkout_url = (string) ($created['checkoutUrl'] ?? '');
        $subscription_id = (string) ($subscription['id'] ?? '');
        $invoice_id = (string) ($invoice['id'] ?? '');

        if ($checkout_url === '' || $subscription_id === '') {
            throw new AutlanticBillingException(
                'Subscription response missing checkoutUrl or id',
                'api_error',
            );
        }

        Order_Meta::set($order, Order_Meta::SUBSCRIPTION_ID, $subscription_id);
        Order_Meta::set($order, Order_Meta::INVOICE_ID, $invoice_id);
        Order_Meta::set($order, Order_Meta::CHECKOUT_URL, $checkout_url);
        Order_Meta::set($order, Order_Meta::MERCHANT_REF, $merchant_ref);
        Order_Meta::set($order, Order_Meta::MODE, $billing->mode);
        Order_Meta::set($order, Order_Meta::SETTLEMENT_TOKEN, $token);
        Subscriptions::attach_ids_to_wcs_subscriptions($order, $subscription_id);

        $order->update_status(
            'pending',
            sprintf(
                /* translators: %s: USDC or EURC */
                __('Awaiting %s subscription activation via Autlantic checkout.', 'autlantic-billing-for-woocommerce'),
                $token,
            ),
        );
        $order->save();

        Checkout_Errors::clear();
        $this->log(sprintf('Created subscription %s for order %d', $subscription_id, $order->get_id()));

        return [
            'result' => 'success',
            'redirect' => $checkout_url,
        ];
    }

    /**
     * @param int $order_id
     * @param float|null $amount
     * @param string $reason
     */
    public function process_refund($order_id, $amount = null, $reason = ''): bool|\WP_Error
    {
        $order = wc_get_order($order_id);
        if (!$order instanceof \WC_Order) {
            return new \WP_Error('autlantic_refund', __('Order not found.', 'autlantic-billing-for-woocommerce'));
        }

        $invoice_id = Order_Meta::get($order, Order_Meta::INVOICE_ID);
        $payment_id = Order_Meta::get($order, Order_Meta::PAYMENT_ID);

        if ($invoice_id === '' && $payment_id === '') {
            return new \WP_Error(
                'autlantic_refund',
                __(
                    'No Autlantic invoice or payment id on this order. Cannot refund via API.',
                    'autlantic-billing-for-woocommerce',
                ),
            );
        }

        try {
            $billing = Client_Factory::from_gateway($this);
            $body = [];
            if ($amount !== null && (float) $amount > 0) {
                $body['amountUsdc'] = (float) $amount;
            }

            if ($invoice_id !== '') {
                $billing->refundInvoice($invoice_id, $body !== [] ? $body : null);
                $order->add_order_note(
                    sprintf(
                        /* translators: 1: invoice id, 2: reason */
                        __('Autlantic refund requested for invoice %1$s. %2$s', 'autlantic-billing-for-woocommerce'),
                        $invoice_id,
                        $reason !== '' ? $reason : '',
                    ),
                );
            } else {
                $billing->refundPayment($payment_id, $body !== [] ? $body : null);
                $order->add_order_note(
                    sprintf(
                        /* translators: 1: payment id, 2: reason */
                        __('Autlantic refund requested for payment %1$s. %2$s', 'autlantic-billing-for-woocommerce'),
                        $payment_id,
                        $reason !== '' ? $reason : '',
                    ),
                );
            }
            $order->save();

            return true;
        } catch (AutlanticBillingException $e) {
            return new \WP_Error('autlantic_refund', $e->getMessage());
        }
    }

    public function thankyou_panel(int $order_id): void
    {
        $order = wc_get_order($order_id);
        if (!$order instanceof \WC_Order) {
            return;
        }

        if ($order->get_payment_method() !== $this->id) {
            return;
        }

        if ($order->is_paid()) {
            echo '<p>' . esc_html(
                sprintf(
                    /* translators: %s: USDC or EURC */
                    __('%s payment received. Thank you.', 'autlantic-billing-for-woocommerce'),
                    Order_Meta::currency_supported($order)
                        ? Order_Meta::settlement_token($order)
                        : Settlement::TOKEN_USDC,
                ),
            ) . '</p>';

            return;
        }

        $checkout = Order_Meta::get($order, Order_Meta::CHECKOUT_URL);
        if ($checkout === '') {
            return;
        }

        echo '<p>' . esc_html__(
            'If you have not finished paying, continue to Autlantic checkout:',
            'autlantic-billing-for-woocommerce',
        ) . '</p>';
        echo '<p><a class="button" href="' . esc_url($checkout) . '">';
        echo esc_html(
            sprintf(
                /* translators: %s: USDC or EURC */
                __('Complete %s payment', 'autlantic-billing-for-woocommerce'),
                Order_Meta::currency_supported($order)
                    ? Order_Meta::settlement_token($order)
                    : Settlement::TOKEN_USDC,
            ),
        );
        echo '</a></p>';
    }

    public function log(string $message): void
    {
        if ($this->get_option('logging') !== 'yes') {
            return;
        }

        $logger = wc_get_logger();
        $logger->info($message, ['source' => 'autlantic']);
    }

    public function log_error(string $message, ?\Throwable $e = null): void
    {
        $logger = wc_get_logger();
        $context = ['source' => 'autlantic'];
        if ($e instanceof AutlanticBillingException && $e->requestId !== null) {
            $message .= ' request_id=' . $e->requestId;
        }
        $logger->error($message, $context);
        if ($this->get_option('logging') === 'yes' && $e !== null) {
            $logger->info('detail: ' . $e->getMessage(), $context);
        }
    }
}
