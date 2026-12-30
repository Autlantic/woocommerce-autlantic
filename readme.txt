=== Autlantic Billing for WooCommerce ===
Contributors: autlantic
Tags: woocommerce, payments, usdc, eurc, crypto, subscriptions
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 1.1.9
License: MIT
License URI: https://opensource.org/licenses/MIT

Accept USDC or EURC on Base at WooCommerce checkout via Autlantic Billing.

== Description ==

Autlantic Billing for WooCommerce is a payment gateway for USDC or EURC on Base.

* One-time orders redirect to hosted Autlantic checkout (single-use payment link).
* Signed webhooks mark the WooCommerce order paid. Recent deliveries are listed on the gateway settings screen.
* Invoice refunds when an Autlantic invoice id is stored on the order. One-time checkout refunds use the payment refund API.
* Optional WooCommerce Subscriptions: create, cancel, and record renewals from Autlantic. Other subscription features are not claimed.
* Test connection checks the API key against the hosted catalog.
* Cart and Checkout blocks, and High-Performance Order Storage (HPOS).

Store currency must be USD, USDC, EUR, or EURC. USD and USDC settle USDC. EUR and EURC settle EURC. There is no FX conversion. You need an Autlantic merchant API key and a webhook signing secret from the merchant portal.

== Installation ==

1. Install from WordPress.org (Plugins → Add New → search Autlantic Billing), or upload the plugin zip / copy `autlantic-billing-for-woocommerce` into `wp-content/plugins/`.
2. Activate **Autlantic Billing for WooCommerce**. WooCommerce must already be active (Requires Plugins: woocommerce).
3. Go to WooCommerce → Settings → Payments → Autlantic Billing.
4. Paste your API key (`abk_test_…` or `abk_live_…`) and webhook signing secret.
5. In the Autlantic merchant portal, register this webhook URL:

`https://your-store.example/wp-json/autlantic/v1/webhook`

Use the Test endpoint with a test key, and the Live endpoint with a live key.

== Frequently Asked Questions ==

= Does this replace the PHP SDK? =

No. The plugin uses the official `autlantic/billing` PHP client. The WordPress zip vendors that client so the store does not need Composer.

= Do I need WooCommerce Subscriptions? =

No. One-time checkout works without it. Install WooCommerce Subscriptions only if you sell week, month, or year plans. Other billing intervals are not supported.

= Where do funds settle? =

To the merchant payout wallet configured in the Autlantic portal, or the optional payout address in the gateway settings. Autlantic does not custody the payment.

== Changelog ==

= 1.1.9 =
* Accept EUR and EURC store currency. Checkout sends settlementToken EURC.
* Ceiling notices and checkout copy name USDC or EURC from the store token.
* Hold the order when a webhook settlementToken does not match the order token.

= 1.1.8 =
* Hide Autlantic checkout above this merchant's hosted USDC ceiling (500 until KYC approved).
* Show "USDC payments are available up to {max} USDC" on cart and checkout when the total is over the limit.
* Test readiness refreshes the cached ceiling from GET /v1/account.

= 1.1.7 =
* Register Blocks checkout payment method even when woocommerce_blocks_loaded already fired.
* Create the new payment link before disabling the previous one (failed creates no longer leave a dead link).
* Hide gateway above the absolute USDC ceiling; surface amount-cap errors clearly. Hosted API allows a higher ceiling after KYC approval.

= 1.1.6 =
* Subscription intervalCount: every 1–12 weeks or months (and every 1 year). Maps Woo billing interval into Autlantic createSubscription.

= 1.1.5 =
* One-time payment refunds via WooCommerce Refund (POST /v1/payments/:id/refund) and payment.refunded webhooks.

= 1.1.4 =
* Always log checkout errors; show last error on the gateway settings screen.
* Hide gateway at checkout until webhook secret is saved; Test readiness proves payout wallet.
* Match webhooks with woo_site, woo_order_key, and payment link id; verify paid amount.
* Reuse or disable previous payment links on retry; shorter checkout HTTP timeout.
* Reject legacy webhook signatures without a timestamp (opt-in env to allow).
* Deduplicate rejected webhook activity rows when WordPress re-enters permission_callback.

= 1.1.3 =
* Use WordPress HTTP API for billing requests (no curl in the WP.org package).
* Enqueue admin tools script; Requires Plugins: woocommerce; clean activation.
* HMAC permission_callback on webhook REST route; preserve empty secret fields.

= 1.1.2 =
* Enqueue admin tools script via wp_enqueue_script.
* Add Requires Plugins: woocommerce.
* Activate without wp_die when WooCommerce is missing.
* Authorize webhook REST route with HMAC permission_callback.

= 1.1.1 =
* Uninstall removes the webhook activity log.

= 1.1.0 =
* Merchant tools: live/test badge, test connection, webhook activity, and order sync.
* Checkout and settings use the Autlantic mark and wordmark.
* Subscriptions support is limited to create, cancel, and renewal recording.

= 1.0.0 =
* Initial gateway: one-time checkout, webhooks, refunds, optional WooCommerce Subscriptions, blocks checkout.
