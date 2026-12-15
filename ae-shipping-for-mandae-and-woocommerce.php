<?php
/**
 * Plugin Name:       AE Shipping for Mandaê and WooCommerce
 * Plugin URI:        https://aepress.com.br/plugins/ae-shipping-for-mandae-and-woocommerce/
 * Description:       Connects WooCommerce to Mandaê: real-time shipping rates at checkout, orders sent to Mandaê with their own tracking code, printable labels, tracking by webhook, automatic order statuses and a "shipped" email to the customer.
 * Version:           1.2.0
 * Requires at least: 6.4
 * Requires PHP:      8.0
 * Requires Plugins:  woocommerce
 * WC requires at least: 8.2
 * WC tested up to:   11.3
 * Author:            AEPress
 * Author URI:        https://aepress.com.br/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ae-shipping-for-mandae-and-woocommerce
 * Domain Path:       /languages
 */
defined('ABSPATH') || exit;

if (defined('AESFM_VERSAO')) return;

define('AESFM_VERSAO', '1.2.0');
define('AESFM_ARQUIVO', __FILE__);
define('AESFM_DIR', plugin_dir_path(__FILE__));
define('AESFM_URL', plugin_dir_url(__FILE__));
const AESFM_GRUPO = 'aesfm';
const AESFM_SITE = 'https://aepress.com.br/plugins/ae-shipping-for-mandae-and-woocommerce/';
// Máscara do segredo salvo na tela (seguida dos 4 últimos caracteres)
const AESFM_MASCARA = '••••••••';
const AESFM_SUPORTE = 'https://wordpress.org/support/plugin/ae-shipping-for-mandae-and-woocommerce/';

// Pedidos em tabelas próprias (HPOS) e checkout em blocos: compatível
add_action('before_woocommerce_init', function () {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('cart_checkout_blocks', __FILE__, true);
    }
});

add_action('plugins_loaded', function () {
    if (!class_exists('WooCommerce')) {
        add_action('admin_notices', function () {
            echo '<div class="notice notice-error"><p>' . esc_html__('AE Shipping for Mandaê and WooCommerce needs WooCommerce to be active.', 'ae-shipping-for-mandae-and-woocommerce') . '</p></div>';
        });
        return;
    }
    foreach (['funcoes', 'cotacao', 'nota', 'envio', 'etiqueta', 'rastreio', 'ocorrencias', 'conta', 'admin'] as $f) require_once AESFM_DIR . 'includes/' . $f . '.php';
    add_filter('woocommerce_integrations', function ($l) {
        require_once AESFM_DIR . 'includes/class-aesfm-integracao.php';
        $l[] = 'AESFM_Integracao';
        return $l;
    });
    add_action('woocommerce_shipping_init', function () { require_once AESFM_DIR . 'includes/class-aesfm-metodo.php'; });
    add_filter('woocommerce_shipping_methods', function ($m) { $m['aesfm'] = 'AESFM_Metodo'; return $m; });
    add_filter('woocommerce_email_classes', function ($e) {
        require_once AESFM_DIR . 'includes/class-aesfm-email-enviado.php';
        $e['AESFM_Email_Enviado'] = new AESFM_Email_Enviado();
        require_once AESFM_DIR . 'includes/class-aesfm-email-atualizacao.php';
        $e['AESFM_Email_Atualizacao'] = new AESFM_Email_Atualizacao();
        return $e;
    });
    // O WooCommerce carrega os e-mails só quando a ação acontece (aesfm_email_enviado → _notification)
    add_filter('woocommerce_email_actions', function ($a) { $a[] = 'aesfm_email_enviado'; $a[] = 'aesfm_email_atualizacao'; return $a; });
    do_action('aesfm_carregado');
}, 20);

add_filter('plugin_action_links_' . plugin_basename(__FILE__), function ($l) {
    array_unshift($l, '<a href="' . esc_url(admin_url('admin.php?page=wc-settings&tab=integration&section=aesfm')) . '">' . esc_html__('Settings', 'ae-shipping-for-mandae-and-woocommerce') . '</a>');
    return $l;
});
add_filter('plugin_row_meta', function ($links, $file, $data = []) {
    if (plugin_basename(__FILE__) !== $file) return $links;
    if (!empty($data['slug'])) $links[] = '<a href="' . esc_url(AESFM_SITE) . '" target="_blank" rel="noopener">' . esc_html__('Plugin site', 'ae-shipping-for-mandae-and-woocommerce') . '</a>';
    $links[] = '<a href="' . esc_url(AESFM_SUPORTE) . '" target="_blank" rel="noopener">' . esc_html__('Support', 'ae-shipping-for-mandae-and-woocommerce') . '</a>';
    return $links;
}, 10, 3);

// Desativado: tira as rotinas recorrentes da fila (pedidos, rastreios e configurações ficam)
register_deactivation_hook(__FILE__, function () {
    // Tudo do grupo: tarefa avulsa sem o plugin falharia na fila. Ao reativar, as rotinas pegam o que ficou (pedido pago sem envio, rastreio aberto)
    if (function_exists('as_unschedule_all_actions')) as_unschedule_all_actions('', [], AESFM_GRUPO);
    delete_transient('aesfm_agenda_envio');
    delete_transient('aesfm_agenda_rastreio');
});
