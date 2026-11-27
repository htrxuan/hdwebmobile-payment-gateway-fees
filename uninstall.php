<?php

/**
 * Removes the stored payment rules. Orders are never touched.
 */
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

delete_option('hdpgf_rules');
