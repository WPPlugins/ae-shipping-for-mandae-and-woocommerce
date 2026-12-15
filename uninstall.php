<?php
/**
 * Remoção do plugin: apaga configurações, token do webhook, log e rotinas. Os dados gravados nos pedidos
 * (código de rastreio, histórico de entrega, frete cobrado) ficam, porque fazem parte do histórico da loja.
 */
defined('WP_UNINSTALL_PLUGIN') || exit;

global $wpdb;
foreach (['woocommerce_aesfm_settings', 'aesfm_webhook_token', 'aesfm_ultimo_webhook', 'aesfm_log', 'aesfm_sem_medidas', 'aesfm_conexao_sandbox', 'aesfm_conexao_producao',
    'aesfm_ultima_rotina', 'aesfm_intervalo_agendado', 'aesfm_site_producao', 'aesfm_token_ilegivel', 'woocommerce_aesfm_pedido_enviado_settings', 'woocommerce_aesfm_atualizacao_settings', 'aesfm_servicos_sandbox', 'aesfm_servicos_producao', 'aesfm_uso'] as $aesfm_opcao) delete_option($aesfm_opcao);
$wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE 'ae\\_mandae\\_trava\\_%'"); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
// Cotações guardadas, avisos de tela e detecção do campo da NF-e
$wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_ae\\_mandae\\_%' OR option_name LIKE '\\_transient\\_timeout\\_ae\\_mandae\\_%' OR option_name LIKE '\\_transient\\_ae\\_mdq%' OR option_name LIKE '\\_transient\\_timeout\\_ae\\_mdq%'"); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
// Configurações de cada método "Mandaê" nas zonas de entrega
$wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE 'woocommerce\\_ae\\_mandae\\_%\\_settings'"); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query("DELETE FROM {$wpdb->prefix}woocommerce_shipping_zone_methods WHERE method_id = 'aesfm'"); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
if (function_exists('as_unschedule_all_actions')) as_unschedule_all_actions('', [], 'aesfm');
delete_metadata('user', 0, 'aesfm_avaliacao_off', '', true);
