<?php
/**
 * E-mail "Seu pedido foi enviado" (HTML).
 * Sobrescreva copiando para seu-tema/woocommerce/emails/aesfm-pedido-enviado.php.
 *
 * @var WC_Order $order
 * @var array    $rastreio ['codigo','link','previsao','servico']
 */
defined('ABSPATH') || exit;

do_action('woocommerce_email_header', $email_heading, $email); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- gancho do WooCommerce para e-mails ?>

<?php /* translators: %s: customer first name */ ?>
<p><?php printf(esc_html__('Hi %s,', 'ae-shipping-for-mandae-and-woocommerce'), esc_html($order->get_billing_first_name())); ?></p>
<?php /* translators: %s: order number */ ?>
<p><?php printf(esc_html__('Your order #%s has left our store and is now with the carrier.', 'ae-shipping-for-mandae-and-woocommerce'), esc_html($order->get_order_number())); ?></p>

<?php if ($rastreio['codigo']) : ?>
<p>
    <?php echo esc_html($rastreio['servico'] ?: 'Mandaê'); ?> · <?php esc_html_e('tracking code', 'ae-shipping-for-mandae-and-woocommerce'); ?> <strong><?php echo esc_html($rastreio['codigo']); ?></strong>
    <?php if ($rastreio['previsao']) : ?>
        <?php /* translators: %s: estimated delivery date */ ?>
        <br><?php printf(esc_html__('Estimated delivery by %s.', 'ae-shipping-for-mandae-and-woocommerce'), esc_html($rastreio['previsao'])); ?>
    <?php endif; ?>
</p>
<?php endif; ?>

<p><a class="link" href="<?php echo esc_url($rastreio['link'] ?: $order->get_view_order_url()); ?>"><?php esc_html_e('Track delivery', 'ae-shipping-for-mandae-and-woocommerce'); ?></a></p>

<?php
do_action('woocommerce_email_order_details', $order, $sent_to_admin, $plain_text, $email); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- gancho do WooCommerce para e-mails
if ($additional_content) echo wp_kses_post(wpautop(wptexturize($additional_content)));
do_action('woocommerce_email_footer', $email); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- gancho do WooCommerce para e-mails
