<?php
/**
 * Plugin Name: DNK Checkout Coupon Guard
 * Description: Keeps the demo checkout clean when CART10 is already present in the WooCommerce session.
 */

if (!defined('ABSPATH')) {
    exit;
}

function dnk_coupon_guard_code($code) {
    return function_exists('wc_format_coupon_code') ? wc_format_coupon_code($code) : strtolower((string) $code);
}

function dnk_coupon_guard_clean_notices() {
    if (!function_exists('wc_get_notices') || !function_exists('wc_set_notices')) {
        return;
    }

    $notices = wc_get_notices();
    if (empty($notices['error']) || !is_array($notices['error'])) {
        return;
    }

    $notices['error'] = array_values(array_filter($notices['error'], function ($notice) {
        $message = is_array($notice) ? ($notice['notice'] ?? '') : (string) $notice;
        $message = wp_strip_all_tags($message);

        return !(stripos($message, 'cart10') !== false && stripos($message, 'already been applied') !== false);
    }));

    wc_set_notices($notices);
}

function dnk_coupon_guard_fix_cart10_state() {
    if (!function_exists('WC') || !WC()->cart) {
        return;
    }

    $target = dnk_coupon_guard_code('cart10');
    $coupons = array_map('dnk_coupon_guard_code', WC()->cart->get_applied_coupons());
    $uniqueCoupons = array_values(array_unique($coupons));

    if (in_array($target, $uniqueCoupons, true) && count($uniqueCoupons) > 1) {
        WC()->cart->remove_coupon($target);
        WC()->cart->calculate_totals();
    }

    dnk_coupon_guard_clean_notices();
}

add_action('template_redirect', function () {
    if ((function_exists('is_cart') && is_cart()) || (function_exists('is_checkout') && is_checkout())) {
        dnk_coupon_guard_fix_cart10_state();
    }
}, 1);

add_action('woocommerce_before_calculate_totals', 'dnk_coupon_guard_fix_cart10_state', 1);
add_action('woocommerce_before_checkout_form', 'dnk_coupon_guard_clean_notices', 1);
add_action('woocommerce_before_cart', 'dnk_coupon_guard_clean_notices', 1);

add_filter('woocommerce_coupon_error', function ($message, $errorCode, $coupon) {
    $couponCode = is_object($coupon) && method_exists($coupon, 'get_code') ? dnk_coupon_guard_code($coupon->get_code()) : '';

    if ($couponCode === dnk_coupon_guard_code('cart10') && stripos((string) $message, 'already been applied') !== false) {
        return '';
    }

    return $message;
}, 10, 3);
