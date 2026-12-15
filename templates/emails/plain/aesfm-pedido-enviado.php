<?php
/**
 * E-mail "Seu pedido foi enviado" (texto puro).
 *
 * @var WC_Order $order
 * @var array    $rastreio ['codigo','link','previsao','servico']
 */
defined('ABSPATH') || exit;

echo "=================================================================\n";
echo esc_html(wp_strip_all_tags($email_heading)) . "\n";
echo "=================================================================\n\n";
/* translators: %s: customer first name */
echo esc_html(sprintf(__('Hi %s,', 'ae-shipping-for-mandae-and-woocommerce'), $order->get_billing_first_name())) . "\n\n";
/* translators: %s: order number */
echo esc_html(sprintf(__('Your order #%s has left our store and is now with the carrier.', 'ae-shipping-for-mandae-and-woocommerce'), $order->get_order_number())) . "\n\n";
if ($rastreio['codigo']) {
    echo esc_html(($rastreio['servico'] ?: 'Mandaê') . ' · ' . __('tracking code', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $rastreio['codigo']) . "\n";
    /* translators: %s: estimated delivery date */
    if ($rastreio['previsao']) echo esc_html(sprintf(__('Estimated delivery by %s.', 'ae-shipping-for-mandae-and-woocommerce'), $rastreio['previsao'])) . "\n";
}
echo esc_html__('Track delivery', 'ae-shipping-for-mandae-and-woocommerce') . ': ' . esc_url_raw($rastreio['link'] ?: $order->get_view_order_url()) . "\n\n";
echo "----------------------------------------\n\n";
do_action('woocommerce_email_order_details', $order, $sent_to_admin, $plain_text, $email); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- gancho do WooCommerce para e-mails
if ($additional_content) echo esc_html(wp_strip_all_tags(wptexturize($additional_content))) . "\n\n";
echo wp_kses_post(apply_filters('woocommerce_email_footer_text', get_option('woocommerce_email_footer_text'))); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- gancho do WooCommerce para e-mails
