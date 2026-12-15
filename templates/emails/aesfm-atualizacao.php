<?php
/**
 * E-mail "Atualização da entrega" (HTML).
 * Sobrescreva copiando para seu-tema/woocommerce/emails/aesfm-atualizacao.php.
 *
 * @var WC_Order $order
 * @var array    $rastreio ['codigo','link','titulo','texto','situacao']
 */
defined('ABSPATH') || exit;

do_action('woocommerce_email_header', $email_heading, $email); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- gancho do WooCommerce para e-mails ?>

<?php /* translators: %s: customer first name */ ?>
<p><?php printf(esc_html__('Hi %s,', 'ae-shipping-for-mandae-and-woocommerce'), esc_html($order->get_billing_first_name())); ?></p>
<?php /* translators: %s: order number */ ?>
<p><?php printf(esc_html__('There is news about the delivery of your order #%s:', 'ae-shipping-for-mandae-and-woocommerce'), esc_html($order->get_order_number())); ?></p>

<p><strong><?php echo esc_html($rastreio['titulo']); ?></strong><?php if ($rastreio['texto'] !== '') : ?><br><?php echo esc_html($rastreio['texto']); ?><?php endif; ?></p>

<?php if ($rastreio['codigo']) : ?>
<p>Mandaê · <?php esc_html_e('tracking code', 'ae-shipping-for-mandae-and-woocommerce'); ?> <strong><?php echo esc_html($rastreio['codigo']); ?></strong></p>
<?php endif; ?>

<p><a class="link" href="<?php echo esc_url($rastreio['link'] ?: $order->get_view_order_url()); ?>"><?php esc_html_e('Track delivery', 'ae-shipping-for-mandae-and-woocommerce'); ?></a></p>

<?php
if ($additional_content) echo wp_kses_post(wpautop(wptexturize($additional_content)));
do_action('woocommerce_email_footer', $email); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- gancho do WooCommerce para e-mails
