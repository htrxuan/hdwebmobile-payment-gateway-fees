<?php

namespace htrxuan\hdpgf;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Storage and validation for payment rules -- the only place rules are written.
 *
 * Rules live in one option as an ordered list. On save every field is validated against a
 * fixed shape: numbers are range-checked, every gateway, role, country, shipping method type
 * and category must exist on this site, and the action comes from an allowlist.
 */
class HDPGF_Rules
{

    const OPTION    = 'hdpgf_rules';
    const MAX_RULES = 100;
    const ACTIONS   = array('fee_fixed', 'fee_percent', 'discount_fixed', 'discount_percent', 'hide');

    public static function defaults()
    {
        return array(
            'id'             => '',
            'name'           => '',
            'enabled'        => true,
            'gateways'       => array(),
            'action'         => 'fee_fixed',
            'amount'         => '',
            'label'          => '',
            'taxable'        => false,
            'subtotal_min'   => '',
            'subtotal_max'   => '',
            'weight_min'     => '',
            'weight_max'     => '',
            'coupons'        => array(),
            'coupon_match'   => 'any', // any | none
            'countries'      => array(),
            'roles'          => array(),
            'shipping'       => array(), // shipping method types, e.g. "flat_rate", "local_pickup"
            'categories'     => array(),
            'category_match' => 'any', // any | none
        );
    }

    /** @return array<int, array> */
    public static function all()
    {
        $stored = get_option(self::OPTION, array());
        $out    = array();
        foreach (is_array($stored) ? $stored : array() as $rule) {
            if (is_array($rule) && !empty($rule['id'])) {
                $out[] = array_merge(self::defaults(), array_intersect_key($rule, self::defaults()));
            }
        }
        return $out;
    }

    public static function get($id)
    {
        foreach (self::all() as $rule) {
            if ($rule['id'] === $id) {
                return $rule;
            }
        }
        return null;
    }

    /* ---------- choices (and allowlists) ---------- */

    /** Every payment gateway WooCommerce knows, enabled or not. */
    public static function gateway_choices()
    {
        $out = array();
        foreach (WC()->payment_gateways()->payment_gateways() as $id => $gateway) {
            $title = $gateway->get_method_title() ? $gateway->get_method_title() : $gateway->get_title();
            $out[$id] = wp_strip_all_tags($title) . ('yes' === $gateway->enabled ? '' : ' ' . __('(disabled)', 'hdwebmobile-payment-gateway-fees'));
        }
        return $out;
    }

    /** Published coupons, code => code (capped so the editor stays fast). */
    public static function coupon_choices()
    {
        $out = array();
        $ids = get_posts(array('post_type' => 'shop_coupon', 'post_status' => 'publish', 'numberposts' => 500, 'fields' => 'ids', 'orderby' => 'title', 'order' => 'ASC'));
        foreach ($ids as $id) {
            $code = wc_format_coupon_code(get_the_title($id));
            if ('' !== $code) {
                $out[$code] = $code;
            }
        }
        return $out;
    }

    public static function role_choices()
    {
        $out = array('guest' => __('Guest (not logged in)', 'hdwebmobile-payment-gateway-fees'));
        foreach (wp_roles()->get_names() as $key => $name) {
            $out[$key] = translate_user_role($name);
        }
        return $out;
    }

    public static function country_choices()
    {
        return WC()->countries->get_countries();
    }

    public static function shipping_choices()
    {
        $out = array();
        foreach (WC()->shipping()->get_shipping_methods() as $id => $method) {
            $out[$id] = wp_strip_all_tags($method->get_method_title());
        }
        // Two methods can share a title (e.g. classic "Local pickup" and the block-checkout
        // one): add the method id so the store owner can tell them apart.
        $counts = array_count_values($out);
        foreach ($out as $id => $title) {
            if ($counts[$title] > 1) {
                $out[$id] = $title . ' (' . $id . ')';
            }
        }
        return $out;
    }

    public static function category_choices()
    {
        $terms = get_terms(array('taxonomy' => 'product_cat', 'hide_empty' => false));
        $out   = array();
        if (!is_wp_error($terms)) {
            foreach ($terms as $t) {
                $out[(int) $t->term_id] = $t->name;
            }
        }
        return $out;
    }

    /* ---------- write paths ---------- */

    private static function number_or_blank($value, $max)
    {
        $value = is_scalar($value) ? trim((string) $value) : '';
        if ('' === $value) {
            return '';
        }
        $value = wc_format_decimal($value);
        if ('' === $value || !is_numeric($value) || (float) $value < 0 || (float) $value > $max) {
            return '';
        }
        return (string) (float) $value;
    }

    private static function pick($values, $allowed, $cast_int = false)
    {
        $out = array();
        foreach ((array) $values as $v) {
            if (!is_scalar($v)) {
                continue;
            }
            $v = $cast_int ? (int) $v : (string) $v;
            if (array_key_exists($v, $allowed)) {
                $out[] = $v;
            }
        }
        return array_values(array_unique($out));
    }

    /**
     * Validates and stores one rule. $input must already be unslashed.
     *
     * @return string|\WP_Error The rule id.
     */
    public static function save($input, $id = '')
    {
        $rules = self::all();
        $index = null;
        if ('' !== $id) {
            foreach ($rules as $i => $r) {
                if ($r['id'] === $id) {
                    $index = $i;
                }
            }
            if (null === $index) {
                return new \WP_Error('hdpgf_missing', __('That rule no longer exists.', 'hdwebmobile-payment-gateway-fees'));
            }
        } elseif (count($rules) >= self::MAX_RULES) {
            return new \WP_Error('hdpgf_limit', __('You have reached the maximum number of rules.', 'hdwebmobile-payment-gateway-fees'));
        }

        $name = isset($input['name']) ? sanitize_text_field($input['name']) : '';
        if ('' === $name || mb_strlen($name) > 80) {
            return new \WP_Error('hdpgf_name', __('Enter a rule name of 1 to 80 characters.', 'hdwebmobile-payment-gateway-fees'));
        }
        $gateways = self::pick($input['gateways'] ?? array(), self::gateway_choices());
        if (!$gateways) {
            return new \WP_Error('hdpgf_gateways', __('Choose at least one payment method.', 'hdwebmobile-payment-gateway-fees'));
        }
        $action = isset($input['action']) && in_array($input['action'], self::ACTIONS, true) ? $input['action'] : '';
        if ('' === $action) {
            return new \WP_Error('hdpgf_action', __('Choose what the rule should do.', 'hdwebmobile-payment-gateway-fees'));
        }

        $amount = '';
        $label  = '';
        if ('hide' !== $action) {
            $percent = in_array($action, array('fee_percent', 'discount_percent'), true);
            $amount  = self::number_or_blank($input['amount'] ?? '', $percent ? 100 : 1000000);
            if ('' === $amount || 0.0 === (float) $amount) {
                return new \WP_Error('hdpgf_amount', $percent
                    ? __('Enter a percentage above 0 and up to 100.', 'hdwebmobile-payment-gateway-fees')
                    : __('Enter an amount above 0.', 'hdwebmobile-payment-gateway-fees'));
            }
            $label = mb_substr(sanitize_text_field($input['label'] ?? ''), 0, 80);
            if ('' === $label) {
                $label = 0 === strpos($action, 'fee') ? __('Payment fee', 'hdwebmobile-payment-gateway-fees') : __('Payment discount', 'hdwebmobile-payment-gateway-fees');
            }
        }

        $rule = array(
            'id'             => '' !== $id ? $id : 'r' . strtolower(wp_generate_password(10, false, false)),
            'name'           => $name,
            'enabled'        => !empty($input['enabled']),
            'gateways'       => $gateways,
            'action'         => $action,
            'amount'         => $amount,
            'label'          => $label,
            'taxable'        => !empty($input['taxable']) && 0 === strpos($action, 'fee'),
            'subtotal_min'   => self::number_or_blank($input['subtotal_min'] ?? '', 1000000000),
            'subtotal_max'   => self::number_or_blank($input['subtotal_max'] ?? '', 1000000000),
            'weight_min'     => self::number_or_blank($input['weight_min'] ?? '', 1000000),
            'weight_max'     => self::number_or_blank($input['weight_max'] ?? '', 1000000),
            'coupons'        => self::pick(array_map('wc_format_coupon_code', (array) ($input['coupons'] ?? array())), self::coupon_choices()),
            'coupon_match'   => (isset($input['coupon_match']) && 'none' === $input['coupon_match']) ? 'none' : 'any',
            'countries'      => self::pick($input['countries'] ?? array(), self::country_choices()),
            'roles'          => self::pick($input['roles'] ?? array(), self::role_choices()),
            'shipping'       => self::pick($input['shipping'] ?? array(), self::shipping_choices()),
            'categories'     => self::pick($input['categories'] ?? array(), self::category_choices(), true),
            'category_match' => (isset($input['category_match']) && 'none' === $input['category_match']) ? 'none' : 'any',
        );

        if (null === $index) {
            $rules[] = $rule;
        } else {
            $rules[$index] = $rule;
        }
        update_option(self::OPTION, array_values($rules), true);
        return $rule['id'];
    }

    public static function delete($id)
    {
        update_option(self::OPTION, array_values(array_filter(self::all(), function ($r) use ($id) {
            return $r['id'] !== $id;
        })), true);
    }

    public static function toggle($id)
    {
        $rules = self::all();
        foreach ($rules as $i => $r) {
            if ($r['id'] === $id) {
                $rules[$i]['enabled'] = !$r['enabled'];
            }
        }
        update_option(self::OPTION, $rules, true);
    }
}
