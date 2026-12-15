<?php
/**
 * Para o cliente: rastreio no detalhe do pedido (Minha conta e página de obrigado) e código + link
 * nos e-mails do pedido. Cada parte liga/desliga nas configurações; o tema pode trocar pelo dele
 * com os filtros aesfm_exibir_conta e aesfm_exibir_emails.
 */
defined('ABSPATH') || exit;

add_action('wp_enqueue_scripts', function () {
    if (aesfm_cfg('exibir_conta') && (is_account_page() || is_wc_endpoint_url('order-received'))) {
        wp_enqueue_style('aesfm-historico', AESFM_URL . 'assets/historico.css', [], AESFM_VERSAO);
        wp_enqueue_style('aesfm-conta', AESFM_URL . 'assets/conta.css', ['aesfm-historico'], AESFM_VERSAO);
    }
});

add_action('woocommerce_order_details_after_order_table', function ($o) {
    if (!$o instanceof WC_Order || !aesfm_cfg('exibir_conta') || !apply_filters('aesfm_exibir_conta', true, $o)) return;
    $r = aesfm_rastreio($o);
    if (!$r) return;
    $nomes = aesfm_situacoes();
    $link = aesfm_link($r['codigo']);
    echo '<section class="aesfm-rastreio"><h2>' . esc_html__('Delivery tracking', 'ae-shipping-for-mandae-and-woocommerce') . '</h2>';
    $sit = aesfm_situacao_cliente($r);
    echo '<p class="aesfm-rastreio-situacao"><strong>' . esc_html($nomes[$sit] ?? $sit) . '</strong></p>';
    echo '<p>Mandaê · ' . esc_html__('tracking code', 'ae-shipping-for-mandae-and-woocommerce') . ' <code>' . esc_html($r['codigo']) . '</code>' . ($link ? ' · <a href="' . esc_url($link) . '" target="_blank" rel="noopener">' . esc_html__('Track on the carrier site', 'ae-shipping-for-mandae-and-woocommerce') . '</a>' : '') . '</p>';
    if (($sh = aesfm_linha_frete($o)) && $r['situacao'] !== 'entregue' && ($v = (string) $sh->get_meta('_aesfm_previsao')) && ($d = date_create($v))) {
        /* translators: %s: estimated delivery date */
        echo '<p>' . esc_html(sprintf(__('Estimated delivery by %s.', 'ae-shipping-for-mandae-and-woocommerce'), date_i18n(get_option('date_format'), $d->getTimestamp()))) . '</p>';
    }
    echo aesfm_historico_html($r); // phpcs:ignore WordPress.Security.EscapeOutput -- HTML montado com escape
    echo '</section>';
}, 5);

// Código e link nos e-mails do cliente (processando, concluído, nota...), depois de enviado à Mandaê
add_action('woocommerce_email_order_meta', function ($o, $admin = false, $texto = false, $email = null) {
    if (!$o instanceof WC_Order || !aesfm_cfg('exibir_emails') || !apply_filters('aesfm_exibir_emails', true, $o, $email)) return;
    if ($email && isset($email->id) && $email->id === 'aesfm_pedido_enviado') return; // esse já traz o rastreio
    $r = aesfm_rastreio($o);
    if (!$r || in_array($r['situacao'], ['devolvido'], true)) return;
    $link = aesfm_link($r['codigo']);
    if ($texto) {
        echo "\n" . esc_html__('Delivery tracking', 'ae-shipping-for-mandae-and-woocommerce') . ': Mandaê ' . esc_html($r['codigo']) . ($link ? ' · ' . esc_url_raw($link) : '') . "\n";
        return;
    }
    echo '<h2>' . esc_html__('Delivery tracking', 'ae-shipping-for-mandae-and-woocommerce') . '</h2><p>Mandaê · ' . esc_html__('tracking code', 'ae-shipping-for-mandae-and-woocommerce') . ' <strong>' . esc_html($r['codigo']) . '</strong>'
        . ($link ? '<br><a href="' . esc_url($link) . '">' . esc_html__('Track delivery', 'ae-shipping-for-mandae-and-woocommerce') . '</a>' : '') . '</p>';
}, 20, 4);
