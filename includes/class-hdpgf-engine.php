<?php

namespace htrxuan\hdpgf;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Applies the rules: hides payment methods and adds fee/discount lines to the cart.
 *
 * Every amount is computed on the server from the cart WooCommerce built. The browser only
 * ever tells us which payment method the shopper picked, and that id is accepted only if it
 * is one of the gateways actually available. At order placement the submitted payment
 * method is written to the session before WooCommerce's final total calculation, so the
 * fee on the order always matches the method used to pay.
 */
final class HDPGF_Engine
{

    private static $instance = null;

    public static function get_instance()
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct()
    {
        add_filter('woocommerce_available_payment_gateways', array($this, 'filter_gateways'), 100);
        add_action('woocommerce_cart_calculate_fees', array($this, 'add_fees'), 20);

        // Block checkout: the script below reports the selected method; this stores it.
        add_action('woocommerce_blocks_loaded', array($this, 'register_store_api_callback'));
        add_action('woocommerce_store_api_checkout_update_customer_from_request', array($this, 'sync_method_from_checkout_request'), 10, 2);

        add_action('wp_enqueue_scripts', array($this, 'enqueue_scripts'));
    }

    /* ---------- context ---------- */

    public static function roles()
    {
        $user = wp_get_current_user();
        return ($user && $user->exists()) ? array_values((array) $user->roles) : array('guest');
    }

    /**
     * @param \WC_Cart $cart
     */
    public static function context($cart)
    {
        $incl_tax = 'incl' === get_option('woocommerce_tax_display_cart');
        $subtotal = (float) $cart->get_cart_contents_total() + ($incl_tax ? (float) $cart->get_cart_contents_tax() : 0);

        $categories = array();
        foreach ($cart->get_cart() as $item) {
            $product = isset($item['data']) ? $item['data'] : null;
            if ($product instanceof \WC_Product) {
                $parent     = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
                $categories = array_merge($categories, wc_get_product_term_ids($parent, 'product_cat'));
            }
        }

        $shipping = array();
        $chosen   = WC()->session ? (array) WC()->session->get('chosen_shipping_methods', array()) : array();
        foreach ($chosen as $rate_id) {
            $type = strtok((string) $rate_id, ':');
            if ($type) {
                $shipping[] = $type;
            }
        }

        $customer = WC()->customer;
        $country  = $customer ? ($customer->get_shipping_country() ? $customer->get_shipping_country() : $customer->get_billing_country()) : '';

        return array(
            'weight'     => (float) $cart->get_cart_contents_weight(),
            'coupons'    => array_values(array_map('wc_format_coupon_code', $cart->get_applied_coupons())),
            'subtotal'   => $subtotal,
            'categories' => array_values(array_unique(array_map('intval', $categories))),
            'shipping'   => array_values(array_unique($shipping)),
            'roles'      => self::roles(),
            'country'    => (string) $country,
        );
    }

    public static function rule_matches($rule, $ctx)
    {
        if ('' !== $rule['subtotal_min'] && $ctx['subtotal'] < (float) $rule['subtotal_min']) {
            return false;
        }
        if ('' !== $rule['subtotal_max'] && $ctx['subtotal'] > (float) $rule['subtotal_max']) {
            return false;
        }
        if ('' !== $rule['weight_min'] && $ctx['weight'] < (float) $rule['weight_min']) {
            return false;
        }
        if ('' !== $rule['weight_max'] && $ctx['weight'] > (float) $rule['weight_max']) {
            return false;
        }
        if ($rule['coupons']) {
            $used = (bool) array_intersect($ctx['coupons'], $rule['coupons']);
            if ('none' === $rule['coupon_match'] ? $used : !$used) {
                return false;
            }
        }
        if ($rule['countries'] && !in_array($ctx['country'], $rule['countries'], true)) {
            return false;
        }
        if ($rule['roles'] && !array_intersect($ctx['roles'], $rule['roles'])) {
            return false;
        }
        if ($rule['shipping'] && !array_intersect($ctx['shipping'], $rule['shipping'])) {
            return false;
        }
        if ($rule['categories']) {
            $hit = (bool) array_intersect($ctx['categories'], $rule['categories']);
            if ('none' === $rule['category_match'] ? $hit : !$hit) {
                return false;
            }
        }
        return true;
    }

    private static function active_rules()
    {
        return array_filter(HDPGF_Rules::all(), function ($r) {
            return $r['enabled'];
        });
    }

    /* ---------- hiding gateways ---------- */

    public function filter_gateways($gateways)
    {
        if ((is_admin() && !wp_doing_ajax()) || !WC()->cart || !is_array($gateways)) {
            return $gateways;
        }
        $hide = array_filter(self::active_rules(), function ($r) {
            return 'hide' === $r['action'];
        });
        if (!$hide) {
            return $gateways;
        }
        $ctx = self::context(WC()->cart);
        foreach ($hide as $rule) {
            if (self::rule_matches($rule, $ctx)) {
                foreach ($rule['gateways'] as $id) {
                    unset($gateways[$id]);
                }
            }
        }
        return $gateways;
    }

    /* ---------- fees ---------- */

    /** The payment method the totals should be based on. */
    public static function chosen_gateway()
    {
        $available = WC()->payment_gateways() ? WC()->payment_gateways()->get_available_payment_gateways() : array();
        $chosen    = WC()->session ? (string) WC()->session->get('chosen_payment_method', '') : '';
        if ('' !== $chosen && isset($available[$chosen])) {
            return $chosen;
        }
        // Nothing picked yet: checkout pre-selects the first available method.
        return $available ? (string) array_key_first($available) : '';
    }

    /**
     * @param \WC_Cart $cart
     */
    public function add_fees($cart)
    {
        if (is_admin() && !wp_doing_ajax()) {
            return;
        }
        $rules = array_filter(self::active_rules(), function ($r) {
            return 'hide' !== $r['action'];
        });
        if (!$rules) {
            return;
        }
        $gateway = self::chosen_gateway();
        if ('' === $gateway) {
            return;
        }
        $ctx  = self::context($cart);
        $base = (float) $cart->get_cart_contents_total() + (float) $cart->get_shipping_total();
        $decimals = wc_get_price_decimals();

        foreach ($rules as $rule) {
            if (!in_array($gateway, $rule['gateways'], true) || !self::rule_matches($rule, $ctx)) {
                continue;
            }
            $value = (float) $rule['amount'];
            if (in_array($rule['action'], array('fee_percent', 'discount_percent'), true)) {
                $value = $base * $value / 100;
            }
            $value = round($value, $decimals);
            if ($value <= 0) {
                continue;
            }
            if (0 === strpos($rule['action'], 'discount')) {
                $value = -min($value, $base); // never below zero
                $base += $value;
            }
            $cart->fees_api()->add_fee(array(
                'id'      => 'hdpgf_' . $rule['id'],
                'name'    => $rule['label'],
                'amount'  => $value,
                'taxable' => (bool) $rule['taxable'],
            ));
        }
    }

    /* ---------- keeping the selected method in sync ---------- */

    private static function set_chosen($method)
    {
        $method    = sanitize_key((string) $method);
        $available = WC()->payment_gateways()->get_available_payment_gateways();
        if ('' !== $method && isset($available[$method]) && WC()->session) {
            WC()->session->set('chosen_payment_method', $method);
        }
    }

    public function register_store_api_callback()
    {
        if (!function_exists('woocommerce_store_api_register_update_callback')) {
            return;
        }
        woocommerce_store_api_register_update_callback(array(
            'namespace' => 'hdpgf',
            'callback'  => function ($data) {
                self::set_chosen(isset($data['method']) ? $data['method'] : '');
            },
        ));
    }

    /**
     * Block checkout "Place order": runs before WooCommerce's final calculate_totals().
     *
     * @param \WC_Customer     $customer
     * @param \WP_REST_Request $request
     */
    public function sync_method_from_checkout_request($customer, $request)
    {
        self::set_chosen($request['payment_method'] ?? '');
    }

    public function enqueue_scripts()
    {
        if (!function_exists('is_checkout') || !is_checkout() || is_order_received_page() || !self::active_rules()) {
            return;
        }
        if (function_exists('has_block') && has_block('woocommerce/checkout')) {
            wp_enqueue_script('hdpgf-blocks', HDPGF_PLUGIN_URL . 'assets/js/hdpgf-blocks.js', array('wc-blocks-checkout', 'wp-data'), HDPGF_VERSION, true);
        } else {
            wp_enqueue_script('hdpgf-classic', HDPGF_PLUGIN_URL . 'assets/js/hdpgf-classic.js', array('jquery', 'wc-checkout'), HDPGF_VERSION, true);
        }
    }
}
