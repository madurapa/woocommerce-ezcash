<?php
/**
 * Plugin Name: eZ Cash for Woocommerce
 * Plugin URI: https://wordpress.org/plugins/dialog-ez-cash-payment-gateway-for-woocommerce
 * Description: Dialog eZ Cash WooCommerce Payment Gateway allows you to accept payments via Dialog, Etisalat and Hutch mobile phones.
 * Version: 1.0.14
 * Author: Maduka Jayalath
 * Author URI: https://github.com/madurapa/woocommerce-ezcash
 * License: GPL-3.0+
 * License URI: http://www.gnu.org/licenses/gpl-3.0.txt
 * GitHub Plugin URI: https://github.com/madurapa/woocommerce-ezcash
 * Text Domain: woocommerce-ezcash
 * Requires PHP: 8.2
 * WC requires at least: 6.0
 * WC tested up to: 8.0
 */

// Exit if accessed directly
if (! defined('ABSPATH')) {
    exit;
}

// Ensure minimum PHP version
if (version_compare(PHP_VERSION, '8.2', '<')) {
    add_action('admin_notices', function () {
        echo '<div class="error"><p>' . esc_html__('eZ Cash for WooCommerce requires PHP 8.2 or higher. Please contact your host to upgrade.', 'woocommerce-ezcash') . '</p></div>';
    });
    return;
}

load_plugin_textdomain('woocommerce-ezcash', false, dirname(plugin_basename(__FILE__)) . '/languages/');

add_action('plugins_loaded', 'mj_wc_ezcash_init', 0);

function mj_wc_ezcash_init(): void
{
    if (! class_exists('WC_Payment_Gateway')) {
        return;
    }

    /**
     * Gateway class
     */
    class WC_Mj_EzCash_Gateway extends \WC_Payment_Gateway
    {
        // Typed properties (PHP 8.2+)
        public string $id = 'mj_wc_ezcash_gateway';
        public string $icon = '';
        public bool $has_fields = false;
        public string $order_button_text = '';
        public string $notify_url = '';
        public string $method_title = '';
        public string $method_description = '';
        public string $title = '';
        public string $description = '';
        public bool $test_mode = false;
        public string $public_test_key = '';
        public string $private_test_key = '';
        public string $public_live_key = '';
        public string $private_live_key = '';
        public string $public_key = '';
        public string $private_key = '';
        public string $merchant_code = '';
        public string $request_url = '';
        public string $msg = '';

        public function __construct()
        {
            $this->id                 = 'mj_wc_ezcash_gateway';
            $this->icon               = apply_filters('woocommerce_ezcash_icon', plugins_url('ezcash.png', __FILE__));
            $this->has_fields         = false;
            $this->order_button_text  = __('Make Payment', 'woocommerce-ezcash');
            $this->notify_url         = esc_url_raw(WC()->api_request_url('check_ezcash_response'));
            $this->method_title       = __('eZ Cash', 'woocommerce-ezcash');
            $this->method_description = __('Payment Methods Accepted: Dialog, Etisalat and Hutch Mobile Phones', 'woocommerce-ezcash');

            $this->init_form_fields();
            $this->init_settings();

            // Define user set variables
            $this->title         = $this->get_option('title', '');
            $this->description   = $this->get_option('description', '');
            $this->test_mode     = $this->get_option('test_mode') === 'yes';

            $this->public_test_key  = $this->get_option('public_test_key', '');
            $this->private_test_key = $this->get_option('private_test_key', '');

            $this->public_live_key  = $this->get_option('public_live_key', '');
            $this->private_live_key = $this->get_option('private_live_key', '');

            $this->public_key  = $this->test_mode ? $this->public_test_key : $this->public_live_key;
            $this->private_key = $this->test_mode ? $this->private_test_key : $this->private_live_key;

            $this->merchant_code = $this->get_option('merchant_code', '');
            $this->request_url   = $this->get_option('request_url', '');

            // Actions
            add_action('woocommerce_api_check_ezcash_response', [$this, 'response_page']);
            add_action('woocommerce_receipt_mj_wc_ezcash_gateway', [$this, 'receipt_page'], 10, 1);
            add_action('woocommerce_update_options_payment_gateways_' . $this->id, [$this, 'process_admin_options']);

            // Check if the gateway can be used
            if (! $this->is_valid_for_use()) {
                $this->enabled = 'no';
            }
        }

        /**
         * Check if the store currency is set to LKR.
         *
         * @return bool
         */
        public function is_valid_for_use(): bool
        {
            if (! in_array(WC()->get_currency(), ['LKR', 'SLR', 'RS'], true)) {
                $this->msg = __('eZ Cash doesn\'t support your store currency, set it to Sri Lankan Rupee (Rs)', 'woocommerce-ezcash') . ' <a href="' . esc_url(admin_url('admin.php?page=wc-settings&tab=general')) . '">' . esc_html__('here', 'woocommerce-ezcash') . '</a>';

                return false;
            }

            return true;
        }

        /**
         * Check if this gateway is enabled and available.
         *
         * @return bool
         */
        public function is_available(): bool
        {
            if ($this->enabled === 'yes') {
                if (! $this->public_key || ! $this->private_key || ! $this->merchant_code || ! $this->request_url) {
                    return false;
                }

                return true;
            }

            return false;
        }

        /**
         * Admin Panel Options.
         */
        public function admin_options(): void
        {
            echo '<h3>' . esc_html('eZ Cash') . '</h3>';
            echo '<p>' . sprintf(
                // phpcs:ignore WordPress.XSS.EscapeOutput
                __('eZ Cash WooCommerce Payment Gateway allows you to accept payments on your WooCommerce store via Dialog, Etisalat and Hutch mobile phones. To open an eZ Cash merchant account click <a href="%s" target="_blank" rel="noopener noreferrer">here</a>', 'woocommerce-ezcash'),
                esc_url('http://www.ezcash.lk')
            ) . '</p>';

            if ($this->is_valid_for_use()) {
                echo '<table class="form-table">';
                $this->generate_settings_html();
                echo '</table>';
            } else {
                echo '<div class="inline error"><p><strong>' . esc_html__('eZ Cash Payment Gateway Disabled', 'woocommerce-ezcash') . '</strong>: ' . wp_kses_post($this->msg) . '</p></div>';
            }
        }

        /**
         * Initialise Gateway Settings Form Fields.
         */
        public function init_form_fields(): void
        {
            $this->form_fields = [
                'enabled' => [
                    'title'       => __('Enable/Disable', 'woocommerce-ezcash'),
                    'type'        => 'checkbox',
                    'label'       => __('Enable eZ Cash Payment Gateway', 'woocommerce-ezcash'),
                    'description' => __('Enable or disable the gateway.', 'woocommerce-ezcash'),
                    'desc_tip'    => true,
                    'default'     => 'yes',
                ],
                'title' => [
                    'title'       => __('Title', 'woocommerce-ezcash'),
                    'type'        => 'text',
                    'description' => __('The title which the user sees during checkout.', 'woocommerce-ezcash'),
                    'desc_tip'    => false,
                    'default'     => __('eZ Cash', 'woocommerce-ezcash'),
                ],
                'description' => [
                    'title'       => __('Description', 'woocommerce-ezcash'),
                    'type'        => 'textarea',
                    'description' => __('The description which the user sees during checkout.', 'woocommerce-ezcash'),
                    'default'     => __('Payment Methods Accepted: Dialog, Etisalat and Hutch Mobile Phones', 'woocommerce-ezcash'),
                ],
                'merchant_code' => [
                    'title'       => __('Merchant Code', 'woocommerce-ezcash'),
                    'type'        => 'text',
                    'description' => __('Enter your Merchant Alias.', 'woocommerce-ezcash'),
                    'desc_tip'    => false,
                    'default'     => '',
                ],
                'request_url' => [
                    'title'       => __('Request URL', 'woocommerce-ezcash'),
                    'type'        => 'text',
                    'description' => __('eZ Cash server request URL.', 'woocommerce-ezcash'),
                    'desc_tip'    => false,
                    'default'     => 'https://ipg.dialog.lk/ezCashIPGExtranet/servlet_sentinal',
                ],
                'public_test_key' => [
                    'title'       => __('Public Test Key', 'woocommerce-ezcash'),
                    'type'        => 'textarea',
                    'description' => __('Enter your Public Test Key here.', 'woocommerce-ezcash'),
                    'default'     => '',
                ],
                'private_test_key' => [
                    'title'       => __('Private Test Key', 'woocommerce-ezcash'),
                    'type'        => 'textarea',
                    'description' => __('Enter your Private Test Key here.', 'woocommerce-ezcash'),
                    'default'     => '',
                ],
                'public_live_key' => [
                    'title'       => __('Public Live Key', 'woocommerce-ezcash'),
                    'type'        => 'textarea',
                    'description' => __('Enter your Public Live Key here.', 'woocommerce-ezcash'),
                    'default'     => '',
                ],
                'private_live_key' => [
                    'title'       => __('Private Live Key', 'woocommerce-ezcash'),
                    'type'        => 'textarea',
                    'description' => __('Enter your Private Live Key here.', 'woocommerce-ezcash'),
                    'default'     => '',
                ],
                'testing' => [
                    'title'       => __('Gateway Testing', 'woocommerce-ezcash'),
                    'type'        => 'title',
                    'description' => '',
                ],
                'test_mode' => [
                    'title'       => __('Test Mode', 'woocommerce-ezcash'),
                    'type'        => 'checkbox',
                    'label'       => __('Enable Test Mode', 'woocommerce-ezcash'),
                    'default'     => 'no',
                    'description' => __('Test mode enables you to test payments before going live. If you are ready to start receiving payment on your site, kindly uncheck this.', 'woocommerce-ezcash'),
                ],
            ];
        }

        /**
         * Process the payment and return the result.
         *
         * @param int $order_id Order ID.
         * @return array
         */
        public function process_payment(int $order_id): array
        {
            $order = wc_get_order($order_id);

            if (! $order instanceof \WC_Order) {
                return [
                    'result'   => 'failure',
                    'redirect' => esc_url_raw(wc_get_checkout_url()),
                ];
            }

            return [
                'result'   => 'success',
                'redirect' => $order->get_checkout_payment_url(true),
            ];
        }

        /**
         * Output for the order received page.
         *
         * @param int $order_id Order ID.
         * @return void
         */
        public function receipt_page(int $order_id): void
        {
            if (! is_checkout_pay_page()) {
                return;
            }

            if (is_checkout_pay_page() && get_query_var('order-pay')) {
                if (! isset($_GET['key'])) {
                    return;
                }

                $order_key = sanitize_text_field(wp_unslash($_GET['key']));
                $order_id  = absint(get_query_var('order-pay'));
                $order     = wc_get_order($order_id);

                if ($order instanceof \WC_Order && $order->get_id() === $order_id && $order->get_order_key() === $order_key) {
                    $mcode     = $this->merchant_code;
                    $tid       = $order_id . '_' . random_int(100000, 999999);
                    $tamount   = (float) $order->get_total();
                    $rurl      = $this->notify_url;
                    $sensitiveData = $mcode . '|' . $tid . '|' . $tamount . '|' . $rurl;

                    // Use native openssl instead of phpseclib
                    $publicKey = $this->get_public_key_resource($this->public_key);

                    if (! $publicKey) {
                        wp_die(__('Failed to load public key', 'woocommerce-ezcash'), '', ['response' => 500]);
                    }

                    $encrypted = '';
                    if (! openssl_public_encrypt($sensitiveData, $encrypted, $publicKey)) {
                        wp_die(__('Failed to encrypt data', 'woocommerce-ezcash'), '', ['response' => 500]);
                    }

                    openssl_free_key($publicKey);

                    $invoice = base64_encode($encrypted);

                    $html = '<p>' . esc_html__('Thank you for your order, please click the button below to pay with Dialog, Etisalat and Hutch mobile phones using eZ Cash.', 'woocommerce-ezcash') . '</p>';
                    $html .= '<div id="mj-wc-ezcash-form">';
                    $html .= '<form id="order_review" method="post" action="' . esc_url('https://ipg.dialog.lk/ezCashIPGExtranet/servlet_sentinal') . '">';
                    $html .= '<input type="hidden" value="' . esc_attr($invoice) . '" name="merchantInvoice">';
                    $html .= '<button class="button alt" id="mj-wc-ezcash-payment-button">' . esc_html__('Pay Now', 'woocommerce-ezcash') . '</button>';
                    $html .= '&nbsp;&nbsp;<a class="button cancel" href="' . esc_url($order->get_cancel_order_url()) . '">' . esc_html__('Cancel order &amp; restore cart', 'woocommerce-ezcash') . '</a>';
                    $html .= '</form>';
                    $html .= '</div>';

                    echo $html; // phpcs:ignore WordPress.XSS.EscapeOutput
                }
            }
        }

        /**
         * Get public key resource from PEM string.
         *
         * @param string $key PEM public key.
         * @return resource|false
         */
        private function get_public_key_resource(string $key)
        {
            if (empty($key)) {
                return false;
            }

            $res = openssl_pkey_get_public($key);

            return $res;
        }

        /**
         * Get private key resource from PEM string.
         *
         * @param string $key PEM private key.
         * @return resource|false
         */
        private function get_private_key_resource(string $key)
        {
            if (empty($key)) {
                return false;
            }

            $res = openssl_pkey_get_private($key);

            return $res;
        }

        /**
         * Verify the payment response from eZ Cash.
         *
         * @return void
         */
        public function response_page(): void
        {
            if (! isset($_POST['merchantReciept']) || ! is_string($_POST['merchantReciept'])) {
                wp_safe_redirect(wc_get_page_permalink('checkout'));
                exit;
            }

            // Verify nonce for security
            if (! isset($_POST['_wpnonce']) || ! wp_verify_nonce(sanitize_text_field($_POST['_wpnonce']), 'ezcash_response_page')) {
                wp_die(__('Security check failed.', 'woocommerce-ezcash'), '', ['response' => 403]);
            }

            $rsa_private_key = $this->get_private_key_resource($this->private_key);

            if (! $rsa_private_key) {
                wp_die(__('Failed to load private key', 'woocommerce-ezcash'), '', ['response' => 500]);
            }

            $encrypted = base64_decode($_POST['merchantReciept'], true);

            if (false === $encrypted) {
                wp_safe_redirect(wc_get_page_permalink('checkout'));
                exit;
            }

            $decrypted = '';
            if (! openssl_private_decrypt($encrypted, $decrypted, $rsa_private_key)) {
                openssl_free_key($rsa_private_key);
                wp_die(__('Failed to decrypt data', 'woocommerce-ezcash'), '', ['response' => 500]);
            }

            openssl_free_key($rsa_private_key);

            $decrypted_array = explode('|', $decrypted);

            if (! is_array($decrypted_array) || count($decrypted_array) < 6) {
                wp_safe_redirect(wc_get_page_permalink('checkout'));
                exit;
            }

            $transaction_id       = $decrypted_array[0] ?? '';
            $status_code          = $decrypted_array[1] ?? '';
            $status_description   = $decrypted_array[2] ?? '';
            $transaction_amount   = $decrypted_array[3] ?? '';
            $merchant_code        = $decrypted_array[4] ?? '';
            $wallet_reference_id  = $decrypted_array[5] ?? '';

            if (! is_string($transaction_id) || ! is_numeric($transaction_amount)) {
                wp_safe_redirect(wc_get_page_permalink('checkout'));
                exit;
            }

            // Extract order ID from transaction ID (format: orderID_random)
            $order_id = (int) substr($transaction_id, 0, strrpos($transaction_id, '_'));
            $order    = wc_get_order($order_id);

            // Only process receipts for orders of this gateway that are still pending/on-hold
            if (! $order instanceof \WC_Order
                || $order->get_payment_method() !== $this->id
                || $this->merchant_code !== $merchant_code
                || ! in_array($order->get_status(), ['pending', 'on-hold'], true)
            ) {
                wp_safe_redirect(wc_get_page_permalink('checkout'));
                exit;
            }

            if ((int) $status_code !== 2) {
                $order->update_status('failed');
                $order->add_order_note(sprintf(__('Transaction ID: %s', 'woocommerce-ezcash'), $transaction_id));
                $order->add_order_note(wp_kses_post($status_description));
                $order->save();
                wc_add_notice(__('Payment error: ', 'woocommerce-ezcash') . esc_html($status_description), 'error');
                wp_safe_redirect(wc_get_page_permalink('checkout'));
                exit;
            }

            $order_total = (float) $order->get_total();

            if ((float) $transaction_amount < $order_total) {
                $order->update_status('on-hold', '');
                $order->add_order_note(
                    sprintf(
                        __('Look into this order. This order is currently on hold. Reason: Amount paid is less than the order amount. Amount Paid was Rs %s while the order amount is Rs %s.', 'woocommerce-ezcash'),
                        wc_price((float) $transaction_amount),
                        wc_price($order_total)
                    )
                );
                $order->reduce_order_stock();
                $order->save();
                $notice = __('Thank you for shopping with us. The payment was successful, but the amount paid is not the same as the order amount. Your order is currently on-hold. Kindly contact us for more information regarding your order and payment status.', 'woocommerce-ezcash');
                wc_add_notice($notice, 'notice');
            } else {
                $order->payment_complete((string) $transaction_id);
                $order->add_order_note(__('eZ Cash payment completed', 'woocommerce-ezcash'));
            }

            // Persist receipt metadata on the order object
            $order->update_meta_data('_transaction_id', sanitize_text_field($transaction_id));
            $order->update_meta_data('_wallet_reference_id', sanitize_text_field($wallet_reference_id));
            $order->save();

            $order->add_order_note(sprintf(__('Transaction ID: %s', 'woocommerce-ezcash'), $transaction_id));
            $order->add_order_note(sprintf(__('Wallet Reference ID: %s', 'woocommerce-ezcash'), $wallet_reference_id));

            wc_empty_cart();
            wp_safe_redirect($this->get_return_url($order));
            exit;
        }
    }

    /**
     * Add eZ Cash Gateway to WC.
     *
     * @param array $methods Gateway methods.
     * @return array
     */
    function mj_wc_add_ezcash_gateway(array $methods): array
    {
        $methods[] = 'WC_Mj_EzCash_Gateway';

        return $methods;
    }

    add_filter('woocommerce_payment_gateways', 'mj_wc_add_ezcash_gateway');

    /**
     * Add Settings link to the plugin entry in the plugins menu.
     */
    add_filter('plugin_action_links_' . plugin_basename(__FILE__), 'mj_wc_ezcash_plugin_action_links', 10, 1);

    function mj_wc_ezcash_plugin_action_links(array $links): array
    {
        $settings_link = '<a href="' . esc_url(admin_url('admin.php?page=wc-settings&tab=checkout&section=wc_mj_ezcash_gateway')) . '">' . esc_html__('Settings', 'woocommerce-ezcash') . '</a>';

        array_unshift($links, $settings_link);

        return $links;
    }

    /**
     * Display the test mode notice.
     */
    function mj_wc_ezcash_test_mode_notice(): void
    {
        $ezcash_settings = get_option('woocommerce_mj_wc_ezcash_gateway_settings', []);
        $test_mode       = isset($ezcash_settings['test_mode']) && $ezcash_settings['test_mode'] === 'yes';
        $is_enable       = isset($ezcash_settings['enabled']) && $ezcash_settings['enabled'] === 'yes';

        $public_test_key  = $ezcash_settings['public_test_key']  ?? '';
        $private_test_key = $ezcash_settings['private_test_key'] ?? '';
        $public_live_key  = $ezcash_settings['public_live_key']  ?? '';
        $private_live_key = $ezcash_settings['private_live_key'] ?? '';

        $merchant_code = $ezcash_settings['merchant_code'] ?? '';
        $request_url   = $ezcash_settings['request_url']   ?? '';

        $public_key  = $test_mode ? $public_test_key : $public_live_key;
        $private_key = $test_mode ? $private_test_key : $private_live_key;

        if ($is_enable) {
            if ($test_mode) {
                echo '<div class="notice notice-warning"><p>' . sprintf(
                    // phpcs:ignore WordPress.XSS.EscapeOutput
                    __('eZ Cash Test Mode is still enabled. Click <a href="%s">here</a> to disable it when you want to start accepting live payment on your site.', 'woocommerce-ezcash'),
                    esc_url(admin_url('admin.php?page=wc-settings&tab=checkout&section=wc_mj_ezcash_gateway'))
                ) . '</p></div>';
            }

            // Check required fields
            if (! ($public_key && $private_key && $merchant_code && $request_url)) {
                echo '<div class="notice notice-error"><p>' . sprintf(
                    // phpcs:ignore WordPress.XSS.EscapeOutput
                    __('Please enter your eZ Cash keys, Request URL and the Merchant Code <a href="%s">here</a> to be able to use the eZ Cash WooCommerce plugin.', 'woocommerce-ezcash'),
                    esc_url(admin_url('admin.php?page=wc-settings&tab=checkout&section=wc_mj_ezcash_gateway'))
                ) . '</p></div>';
            }
        }
    }

    add_action('admin_notices', 'mj_wc_ezcash_test_mode_notice');
}
