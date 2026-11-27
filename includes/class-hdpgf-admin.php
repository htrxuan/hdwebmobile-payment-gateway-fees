<?php

namespace htrxuan\hdpgf;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The "Payment Fees" hub tab. The two admin_post handlers are the only write paths; each
 * checks manage_woocommerce and a nonce before reading input, and HDPGF_Rules validates
 * every value.
 */
class HDPGF_Admin
{

    const NONCE_SAVE = 'hdpgf_save_rule';
    const NONCE_OP   = 'hdpgf_rule_op';
    const TAB        = 'payment-gateway-fees';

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
        require_once HDPGF_PLUGIN_DIR . 'includes/class-hdpgf-hub.php';
        add_filter('hdwebmobile_hub_tabs', array($this, 'register_hub_tabs'));
        add_action('admin_post_hdpgf_save_rule', array($this, 'handle_save'));
        add_action('admin_post_hdpgf_rule_op', array($this, 'handle_op'));
    }

    public function register_hub_tabs($tabs)
    {
        $tabs[self::TAB] = array(
            'label'  => __('Payment Fees', 'hdwebmobile-payment-gateway-fees'),
            'order'  => 168,
            'render' => array($this, 'render_page'),
        );
        return $tabs;
    }

    private static function page_url($args = array())
    {
        return add_query_arg($args, admin_url('admin.php?page=hdwebmobile&tab=' . self::TAB));
    }

    private static function finish($type, $message, $args = array())
    {
        set_transient('hdpgf_notice_' . get_current_user_id(), array('type' => $type, 'message' => $message), 60);
        wp_safe_redirect(self::page_url($args));
        exit;
    }

    public function handle_save()
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('You do not have permission to do this.', 'hdwebmobile-payment-gateway-fees'));
        }
        if (!isset($_POST['hdpgf_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['hdpgf_nonce'])), self::NONCE_SAVE)) {
            wp_die(esc_html__('Security check failed. Please try again.', 'hdwebmobile-payment-gateway-fees'));
        }
        $id    = isset($_POST['rule_id']) ? sanitize_key(wp_unslash($_POST['rule_id'])) : '';
        $input = array(
            'enabled' => !empty($_POST['enabled']),
            'taxable' => !empty($_POST['taxable']),
            'action'  => isset($_POST['rule_action']) ? sanitize_key(wp_unslash($_POST['rule_action'])) : '',
        );
        foreach (array('name', 'amount', 'label', 'subtotal_min', 'subtotal_max', 'weight_min', 'weight_max', 'category_match', 'coupon_match') as $key) {
            $input[$key] = isset($_POST[$key]) ? sanitize_text_field(wp_unslash($_POST[$key])) : '';
        }
        foreach (array('gateways', 'coupons', 'countries', 'roles', 'shipping', 'categories') as $key) {
            $input[$key] = isset($_POST[$key]) && is_array($_POST[$key]) ? array_map('sanitize_text_field', wp_unslash($_POST[$key])) : array();
        }
        $result = HDPGF_Rules::save($input, $id);
        if (is_wp_error($result)) {
            self::finish('error', $result->get_error_message(), '' !== $id ? array('edit' => $id) : array('add' => 1));
        }
        self::finish('success', __('Rule saved.', 'hdwebmobile-payment-gateway-fees'));
    }

    public function handle_op()
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('You do not have permission to do this.', 'hdwebmobile-payment-gateway-fees'));
        }
        if (!isset($_POST['hdpgf_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['hdpgf_nonce'])), self::NONCE_OP)) {
            wp_die(esc_html__('Security check failed. Please try again.', 'hdwebmobile-payment-gateway-fees'));
        }
        $id = isset($_POST['rule_id']) ? sanitize_key(wp_unslash($_POST['rule_id'])) : '';
        $op = isset($_POST['op']) ? sanitize_key(wp_unslash($_POST['op'])) : '';
        if (!HDPGF_Rules::get($id)) {
            self::finish('error', __('That rule no longer exists.', 'hdwebmobile-payment-gateway-fees'));
        }
        if ('delete' === $op) {
            HDPGF_Rules::delete($id);
            self::finish('success', __('Rule deleted.', 'hdwebmobile-payment-gateway-fees'));
        }
        if ('toggle' === $op) {
            HDPGF_Rules::toggle($id);
        }
        wp_safe_redirect(self::page_url());
        exit;
    }

    public static function action_labels()
    {
        return array(
            'fee_fixed'        => __('Add a fixed fee', 'hdwebmobile-payment-gateway-fees'),
            'fee_percent'      => __('Add a percentage fee', 'hdwebmobile-payment-gateway-fees'),
            'discount_fixed'   => __('Give a fixed discount', 'hdwebmobile-payment-gateway-fees'),
            'discount_percent' => __('Give a percentage discount', 'hdwebmobile-payment-gateway-fees'),
            'hide'             => __('Hide the payment method', 'hdwebmobile-payment-gateway-fees'),
        );
    }

    /* ---------- screens ---------- */

    public function render_page()
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('You do not have permission to do this.', 'hdwebmobile-payment-gateway-fees'));
        }
        $notice = get_transient('hdpgf_notice_' . get_current_user_id());
        if ($notice) {
            delete_transient('hdpgf_notice_' . get_current_user_id());
            printf('<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', 'error' === $notice['type'] ? 'error' : 'success', esc_html($notice['message']));
        }
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only screen switches; writes go through nonce-checked admin_post handlers.
        $edit = isset($_GET['edit']) ? sanitize_key(wp_unslash($_GET['edit'])) : '';
        $add  = !empty($_GET['add']);
        // phpcs:enable
        if ($add || ('' !== $edit && HDPGF_Rules::get($edit))) {
            $this->render_form($add ? null : HDPGF_Rules::get($edit));
            return;
        }
        $this->render_list();
    }

    private function op_button($rule_id, $op, $label, $class = 'button button-small', $confirm = '')
    {
        ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline;" <?php echo $confirm ? 'onsubmit="return confirm(' . esc_attr(wp_json_encode($confirm)) . ');"' : ''; ?>>
            <input type="hidden" name="action" value="hdpgf_rule_op" />
            <input type="hidden" name="rule_id" value="<?php echo esc_attr($rule_id); ?>" />
            <input type="hidden" name="op" value="<?php echo esc_attr($op); ?>" />
            <?php wp_nonce_field(self::NONCE_OP, 'hdpgf_nonce', false); ?>
            <button type="submit" class="<?php echo esc_attr($class); ?>"><?php echo esc_html($label); ?></button>
        </form>
        <?php
    }

    private static function summary($rule)
    {
        $parts = array();
        $cur   = html_entity_decode(get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8');
        if ('' !== $rule['subtotal_min'] || '' !== $rule['subtotal_max']) {
            $parts[] = sprintf(
                /* translators: 1: minimum, 2: maximum */
                __('Subtotal %1$s – %2$s', 'hdwebmobile-payment-gateway-fees'),
                '' !== $rule['subtotal_min'] ? $cur . $rule['subtotal_min'] : '0',
                '' !== $rule['subtotal_max'] ? $cur . $rule['subtotal_max'] : '∞'
            );
        }
        if ('' !== $rule['weight_min'] || '' !== $rule['weight_max']) {
            $unit    = get_option('woocommerce_weight_unit');
            $parts[] = sprintf(
                /* translators: 1: minimum weight, 2: maximum weight */
                __('Weight %1$s – %2$s', 'hdwebmobile-payment-gateway-fees'),
                '' !== $rule['weight_min'] ? $rule['weight_min'] . ' ' . $unit : '0',
                '' !== $rule['weight_max'] ? $rule['weight_max'] . ' ' . $unit : '∞'
            );
        }
        $lists = array(
            'coupons'    => array(HDPGF_Rules::coupon_choices(), 'none' === $rule['coupon_match'] ? __('Coupons (none of)', 'hdwebmobile-payment-gateway-fees') : __('Coupons', 'hdwebmobile-payment-gateway-fees')),
            'countries'  => array(HDPGF_Rules::country_choices(), __('Countries', 'hdwebmobile-payment-gateway-fees')),
            'roles'      => array(HDPGF_Rules::role_choices(), __('Roles', 'hdwebmobile-payment-gateway-fees')),
            'shipping'   => array(HDPGF_Rules::shipping_choices(), __('Shipping', 'hdwebmobile-payment-gateway-fees')),
            'categories' => array(HDPGF_Rules::category_choices(), 'none' === $rule['category_match'] ? __('Categories (none of)', 'hdwebmobile-payment-gateway-fees') : __('Categories', 'hdwebmobile-payment-gateway-fees')),
        );
        foreach ($lists as $key => $def) {
            if ($rule[$key]) {
                $parts[] = $def[1] . ': ' . implode(', ', array_intersect_key($def[0], array_flip($rule[$key])));
            }
        }
        return $parts ? implode(' · ', $parts) : __('Always', 'hdwebmobile-payment-gateway-fees');
    }

    private function render_list()
    {
        $rules    = HDPGF_Rules::all();
        $gateways = HDPGF_Rules::gateway_choices();
        $actions  = self::action_labels();
        ?>
        <p><?php esc_html_e('Add a fee or a discount for a payment method (for example a cash-on-delivery fee), or hide a payment method, when the conditions match. Amounts are calculated on your server and shown in the cart and checkout totals as soon as the customer picks the payment method.', 'hdwebmobile-payment-gateway-fees'); ?></p>
        <p><a class="button button-primary" href="<?php echo esc_url(self::page_url(array('add' => 1))); ?>"><?php esc_html_e('Add rule', 'hdwebmobile-payment-gateway-fees'); ?></a></p>
        <table class="widefat striped" style="max-width:1100px;">
            <thead><tr>
                <th style="width:20%;"><?php esc_html_e('Rule', 'hdwebmobile-payment-gateway-fees'); ?></th>
                <th><?php esc_html_e('Payment methods', 'hdwebmobile-payment-gateway-fees'); ?></th>
                <th><?php esc_html_e('Action', 'hdwebmobile-payment-gateway-fees'); ?></th>
                <th><?php esc_html_e('When', 'hdwebmobile-payment-gateway-fees'); ?></th>
                <th style="width:90px;"><?php esc_html_e('Status', 'hdwebmobile-payment-gateway-fees'); ?></th>
                <th></th>
            </tr></thead>
            <tbody>
            <?php if (!$rules) : ?>
                <tr><td colspan="6"><?php esc_html_e('No rules yet.', 'hdwebmobile-payment-gateway-fees'); ?></td></tr>
            <?php endif; ?>
            <?php foreach ($rules as $rule) : ?>
                <?php
                $what = $actions[$rule['action']];
                if ('' !== $rule['amount']) {
                    $what .= ': ' . (false !== strpos($rule['action'], 'percent') ? $rule['amount'] . '%' : wp_strip_all_tags(wc_price($rule['amount']))) . ' "' . $rule['label'] . '"';
                }
                ?>
                <tr>
                    <td><strong><?php echo esc_html($rule['name']); ?></strong></td>
                    <td><?php echo esc_html(implode(', ', array_intersect_key($gateways, array_flip($rule['gateways'])))); ?></td>
                    <td><?php echo esc_html($what); ?></td>
                    <td><?php echo esc_html(self::summary($rule)); ?></td>
                    <td><?php $this->op_button($rule['id'], 'toggle', $rule['enabled'] ? __('Enabled', 'hdwebmobile-payment-gateway-fees') : __('Disabled', 'hdwebmobile-payment-gateway-fees'), $rule['enabled'] ? 'button button-small button-primary' : 'button button-small'); ?></td>
                    <td style="text-align:right;white-space:nowrap;">
                        <a class="button button-small" href="<?php echo esc_url(self::page_url(array('edit' => $rule['id']))); ?>"><?php esc_html_e('Edit', 'hdwebmobile-payment-gateway-fees'); ?></a>
                        <?php $this->op_button($rule['id'], 'delete', __('Delete', 'hdwebmobile-payment-gateway-fees'), 'button button-small', __('Delete this rule?', 'hdwebmobile-payment-gateway-fees')); ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php
    }

    private function checkboxes($name, $choices, $selected)
    {
        echo '<div style="display:flex;flex-wrap:wrap;gap:4px 16px;max-width:760px;">';
        foreach ($choices as $value => $label) {
            printf(
                '<label><input type="checkbox" name="%1$s[]" value="%2$s" %3$s /> %4$s</label>',
                esc_attr($name),
                esc_attr($value),
                checked(in_array((string) $value, array_map('strval', $selected), true), true, false),
                esc_html($label)
            );
        }
        echo '</div>';
    }

    private function multiselect($name, $choices, $selected, $placeholder)
    {
        printf('<select name="%1$s[]" multiple="multiple" class="wc-enhanced-select" style="width:100%%;max-width:520px;" data-placeholder="%2$s">', esc_attr($name), esc_attr($placeholder));
        foreach ($choices as $value => $label) {
            printf('<option value="%1$s" %2$s>%3$s</option>', esc_attr($value), selected(in_array((string) $value, array_map('strval', $selected), true), true, false), esc_html($label));
        }
        echo '</select>';
    }

    private function render_form($rule)
    {
        wp_enqueue_script('wc-enhanced-select');
        wp_enqueue_style('woocommerce_admin_styles');
        $is_new = null === $rule;
        $rule   = $is_new ? HDPGF_Rules::defaults() : $rule;
        ?>
        <h2><?php echo $is_new ? esc_html__('Add rule', 'hdwebmobile-payment-gateway-fees') : esc_html__('Edit rule', 'hdwebmobile-payment-gateway-fees'); ?></h2>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="hdpgf_save_rule" />
            <input type="hidden" name="rule_id" value="<?php echo esc_attr($rule['id']); ?>" />
            <?php wp_nonce_field(self::NONCE_SAVE, 'hdpgf_nonce'); ?>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><label for="hdpgf-name"><?php esc_html_e('Rule name', 'hdwebmobile-payment-gateway-fees'); ?></label></th>
                    <td><input type="text" id="hdpgf-name" name="name" class="regular-text" maxlength="80" required value="<?php echo esc_attr($rule['name']); ?>" />
                        <label style="margin-left:12px;"><input type="checkbox" name="enabled" value="1" <?php checked($rule['enabled']); ?> /> <?php esc_html_e('Enabled', 'hdwebmobile-payment-gateway-fees'); ?></label></td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e('Payment methods', 'hdwebmobile-payment-gateway-fees'); ?></th>
                    <td><?php $this->checkboxes('gateways', HDPGF_Rules::gateway_choices(), $rule['gateways']); ?></td>
                </tr>
                <tr>
                    <th scope="row"><label for="hdpgf-action"><?php esc_html_e('Action', 'hdwebmobile-payment-gateway-fees'); ?></label></th>
                    <td>
                        <select id="hdpgf-action" name="rule_action">
                            <?php foreach (self::action_labels() as $key => $label) : ?>
                                <option value="<?php echo esc_attr($key); ?>" <?php selected($rule['action'], $key); ?>><?php echo esc_html($label); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <p>
                            <label><?php esc_html_e('Amount', 'hdwebmobile-payment-gateway-fees'); ?> <input type="number" min="0" step="any" name="amount" value="<?php echo esc_attr($rule['amount']); ?>" style="width:110px;" /></label>
                            <label style="margin-left:12px;"><?php esc_html_e('Label shown to customers', 'hdwebmobile-payment-gateway-fees'); ?> <input type="text" name="label" maxlength="80" value="<?php echo esc_attr($rule['label']); ?>" placeholder="<?php esc_attr_e('e.g. Cash on delivery fee', 'hdwebmobile-payment-gateway-fees'); ?>" /></label>
                        </p>
                        <p><label><input type="checkbox" name="taxable" value="1" <?php checked($rule['taxable']); ?> /> <?php esc_html_e('Fee is taxable (standard rate)', 'hdwebmobile-payment-gateway-fees'); ?></label></p>
                        <p class="description"><?php esc_html_e('Percentages are calculated on the cart total after coupons plus shipping. Amount, label and tax are ignored for "Hide the payment method".', 'hdwebmobile-payment-gateway-fees'); ?></p>
                    </td>
                </tr>
                <tr><th colspan="2"><h3 style="margin:0;"><?php esc_html_e('Only when all of these match', 'hdwebmobile-payment-gateway-fees'); ?></h3><p class="description" style="font-weight:normal;"><?php esc_html_e('Leave a condition empty to ignore it.', 'hdwebmobile-payment-gateway-fees'); ?></p></th></tr>
                <tr>
                    <th scope="row"><?php esc_html_e('Cart subtotal', 'hdwebmobile-payment-gateway-fees'); ?></th>
                    <td><input type="number" min="0" step="any" name="subtotal_min" value="<?php echo esc_attr($rule['subtotal_min']); ?>" style="width:110px;" placeholder="<?php esc_attr_e('min', 'hdwebmobile-payment-gateway-fees'); ?>" /> – <input type="number" min="0" step="any" name="subtotal_max" value="<?php echo esc_attr($rule['subtotal_max']); ?>" style="width:110px;" placeholder="<?php esc_attr_e('max', 'hdwebmobile-payment-gateway-fees'); ?>" /></td>
                </tr>
                <tr>
                    <th scope="row"><?php
                        /* translators: %s: weight unit */
                        echo esc_html(sprintf(__('Cart weight (%s)', 'hdwebmobile-payment-gateway-fees'), get_option('woocommerce_weight_unit')));
                    ?></th>
                    <td><input type="number" min="0" step="any" name="weight_min" value="<?php echo esc_attr($rule['weight_min']); ?>" style="width:110px;" placeholder="<?php esc_attr_e('min', 'hdwebmobile-payment-gateway-fees'); ?>" /> – <input type="number" min="0" step="any" name="weight_max" value="<?php echo esc_attr($rule['weight_max']); ?>" style="width:110px;" placeholder="<?php esc_attr_e('max', 'hdwebmobile-payment-gateway-fees'); ?>" /></td>
                </tr>
                <?php $coupons = HDPGF_Rules::coupon_choices(); ?>
                <?php if ($coupons) : ?>
                <tr>
                    <th scope="row"><?php esc_html_e('Coupons', 'hdwebmobile-payment-gateway-fees'); ?></th>
                    <td>
                        <select name="coupon_match">
                            <option value="any" <?php selected($rule['coupon_match'], 'any'); ?>><?php esc_html_e('Cart uses any of', 'hdwebmobile-payment-gateway-fees'); ?></option>
                            <option value="none" <?php selected($rule['coupon_match'], 'none'); ?>><?php esc_html_e('Cart uses none of', 'hdwebmobile-payment-gateway-fees'); ?></option>
                        </select><br />
                        <?php $this->multiselect('coupons', $coupons, $rule['coupons'], __('Any coupon', 'hdwebmobile-payment-gateway-fees')); ?>
                    </td>
                </tr>
                <?php endif; ?>
                <tr>
                    <th scope="row"><?php esc_html_e('Shipping country', 'hdwebmobile-payment-gateway-fees'); ?></th>
                    <td><?php $this->multiselect('countries', HDPGF_Rules::country_choices(), $rule['countries'], __('Any country', 'hdwebmobile-payment-gateway-fees')); ?></td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e('Customer role', 'hdwebmobile-payment-gateway-fees'); ?></th>
                    <td><?php $this->checkboxes('roles', HDPGF_Rules::role_choices(), $rule['roles']); ?></td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e('Chosen shipping method', 'hdwebmobile-payment-gateway-fees'); ?></th>
                    <td><?php $this->checkboxes('shipping', HDPGF_Rules::shipping_choices(), $rule['shipping']); ?></td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e('Product categories', 'hdwebmobile-payment-gateway-fees'); ?></th>
                    <td>
                        <select name="category_match">
                            <option value="any" <?php selected($rule['category_match'], 'any'); ?>><?php esc_html_e('Cart contains any of', 'hdwebmobile-payment-gateway-fees'); ?></option>
                            <option value="none" <?php selected($rule['category_match'], 'none'); ?>><?php esc_html_e('Cart contains none of', 'hdwebmobile-payment-gateway-fees'); ?></option>
                        </select><br />
                        <?php $this->multiselect('categories', HDPGF_Rules::category_choices(), $rule['categories'], __('Any category', 'hdwebmobile-payment-gateway-fees')); ?>
                    </td>
                </tr>
            </table>
            <p>
                <?php submit_button($is_new ? __('Add rule', 'hdwebmobile-payment-gateway-fees') : __('Save rule', 'hdwebmobile-payment-gateway-fees'), 'primary', 'submit', false); ?>
                <a class="button" href="<?php echo esc_url(self::page_url()); ?>"><?php esc_html_e('Cancel', 'hdwebmobile-payment-gateway-fees'); ?></a>
            </p>
        </form>
        <?php
    }
}
