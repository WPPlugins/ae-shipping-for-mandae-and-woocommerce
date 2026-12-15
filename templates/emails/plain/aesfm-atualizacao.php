<?php
/**
 * E-mail "Atualização da entrega" (texto puro).
 *
 * @var WC_Order $order
 * @var array    $rastreio ['codigo','link','titulo','texto','situacao']
 */
defined('ABSPATH') || exit;

echo "=================================================================\n";
echo esc_html(wp_strip_all_tags($email_heading)) . "\n";
echo "=================================================================\n\n";
/* translators: %s: customer first name */
echo esc_html(sprintf(__('Hi %s,', 'ae-shipping-for-mandae-and-woocommerce'), $order->get_billing_first_name())) . "\n\n";
/* translators: %s: order number */
echo esc_html(sprintf(__('There is news about the delivery of your order #%s:', 'ae-shipping-for-mandae-and-woocommerce'), $order->get_order_number())) . "\n\n";
echo esc_html($rastreio['titulo']) . "\n";
if ($rastreio['texto'] !== '') echo esc_html($rastreio['texto']) . "\n";
echo "\n";
if ($rastreio['codigo']) echo esc_html('Mandaê · ' . __('tracking code', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $rastreio['codigo']) . "\n";
echo esc_html__('Track delivery', 'ae-shipping-for-mandae-and-woocommerce') . ': ' . esc_url_raw($rastreio['link'] ?: $order->get_view_order_url()) . "\n\n";
if ($additional_content) echo esc_html(wp_strip_all_tags(wptexturize($additional_content))) . "\n\n";
echo wp_kses_post(apply_filters('woocommerce_email_footer_text', get_option('woocommerce_email_footer_text'))); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- gancho do WooCommerce para e-mails
