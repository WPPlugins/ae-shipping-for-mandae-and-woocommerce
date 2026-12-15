<?php
/**
 * Etiqueta da loja: impressa pelo próprio painel (sem o PDF da Mandaê), com o logo da loja e o que a Mandaê
 * exige para etiqueta impressa no sistema do cliente: remetente e destinatário, código de barras Code 128 com
 * o código de rastreio e o código por extenso. 10 × 15 cm (térmica) ou A4 com 4 por folha.
 * Um volume por pedido (o plugin manda um item por pedido), então não leva o sufixo V1, V2.
 */
defined('ABSPATH') || exit;

/** Modelo escolhido: 'loja' (esta etiqueta) ou 'mandae' (PDF gerado pela Mandaê). */
function aesfm_modelo_etiqueta(): string {
    return aesfm_cfg('etiqueta') === 'mandae' ? 'mandae' : 'loja';
}

/** Link da página de etiquetas da loja. */
function aesfm_etiquetas_url(array $ids, string $formato = ''): string {
    $q = ['action' => 'aesfm_etiquetas_loja', 'pedidos' => implode(',', array_map('absint', $ids))];
    if ($formato !== '') $q['formato'] = $formato;
    // Sem escapar aqui (serve para redirecionar); escape com esc_url ao imprimir no HTML
    $q['_wpnonce'] = wp_create_nonce('aesfm_etiquetas_loja');
    return add_query_arg($q, admin_url('admin-post.php'));
}

/** Logo: o do site (Aparência → Personalizar) ou o do filtro aesfm_etiqueta_logo (URL; vazio = nome da loja). */
function aesfm_etiqueta_logo(): string {
    $id = (int) get_theme_mod('custom_logo');
    $url = $id ? (string) wp_get_attachment_image_url($id, 'medium') : '';
    return (string) apply_filters('aesfm_etiqueta_logo', $url);
}

/** Formato guardado por usuário (o último usado). */
function aesfm_etiqueta_formato(): string {
    $f = (string) get_user_meta(get_current_user_id(), 'aesfm_etiqueta_formato', true);
    return in_array($f, ['10x15', 'a4'], true) ? $f : '10x15';
}

/**
 * Código de barras Code 128 (conjunto B) em SVG. Módulo de 0,375 mm = 3 pontos de impressora térmica de
 * 203 dpi, o que mantém as barras com largura exata e a leitura firme.
 */
function aesfm_code128_svg(string $texto, float $altura_mm = 22.0): string {
    static $p = ['212222', '222122', '222221', '121223', '121322', '131222', '122213', '122312', '132212', '221213', '221312', '231212', '112232', '122132', '122231', '113222', '123122', '123221', '223211', '221132',
        '221231', '213212', '223112', '312131', '311222', '321122', '321221', '312212', '322112', '322211', '212123', '212321', '232121', '111323', '131123', '131321', '112313', '132113', '132311', '211313',
        '231113', '231311', '112133', '112331', '132131', '113123', '113321', '133121', '313121', '211331', '231131', '213113', '213311', '213131', '311123', '311321', '331121', '312113', '312311', '332111',
        '314111', '221411', '431111', '111224', '111422', '121124', '121421', '141122', '141221', '112214', '112412', '122114', '122411', '142112', '142211', '241211', '221114', '413111', '241112', '134111',
        '111242', '121142', '121241', '114212', '124112', '124211', '411212', '421112', '421211', '212141', '214121', '412121', '111143', '111341', '131141', '114113', '114311', '411113', '411311', '113141',
        '114131', '311141', '411131', '211412', '211214', '211232', '2331112'];
    $texto = (string) preg_replace('/[^\x20-\x7E]/', '', $texto);
    $vals = [104];
    foreach (str_split($texto) as $c) $vals[] = ord($c) - 32;
    $soma = 104;
    foreach (array_slice($vals, 1) as $i => $v) $soma += ($i + 1) * $v;
    $vals[] = $soma % 103;
    $vals[] = 106;
    $mod = 0.375;
    $x = 10; // zona livre de 10 módulos de cada lado
    $barras = '';
    foreach ($vals as $v) {
        foreach (str_split($p[$v]) as $i => $w) {
            if ($i % 2 === 0) $barras .= 'M' . $x . ' 0h' . $w . 'v1h-' . $w . 'z';
            $x += (int) $w;
        }
    }
    $total = $x + 10;
    return '<svg class="ae-etq-barras" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $total . ' 1" preserveAspectRatio="none" width="' . round($total * $mod, 3) . 'mm" height="' . $altura_mm . 'mm" shape-rendering="crispEdges" role="img" aria-label="' . esc_attr($texto) . '"><path d="' . $barras . '" fill="#000"/></svg>';
}

/** Remetente: nome da loja na Mandaê e o endereço da loja (WooCommerce → Configurações → Geral). */
function aesfm_remetente(): array {
    $pais = explode(':', (string) get_option('woocommerce_default_country'));
    $cep = aesfm_cep((string) get_option('woocommerce_store_postcode'));
    $r = [
        'nome' => (string) aesfm_cfg('loja_nome') ?: wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES),
        'linhas' => array_values(array_filter([
            trim((string) get_option('woocommerce_store_address')),
            trim((string) get_option('woocommerce_store_address_2')),
            trim(($cep !== '' ? substr($cep, 0, 5) . '-' . substr($cep, 5) . ' ' : '') . get_option('woocommerce_store_city') . (!empty($pais[1]) ? ' - ' . $pais[1] : '')),
        ])),
    ];
    return (array) apply_filters('aesfm_remetente', $r);
}

/** Dados de uma etiqueta, os mesmos que foram para a Mandaê no envio. */
function aesfm_dados_etiqueta(WC_Order $o): array {
    $e = aesfm_envio($o);
    if (!$e) return [];
    $item = (array) (aesfm_montar($o)['corpo']['items'][0] ?? []);
    $d = (array) ($item['recipient'] ?? []);
    $a = (array) ($d['address'] ?? []);
    $cep = (string) ($a['postalCode'] ?? '');
    $qtd = 0;
    foreach ($o->get_items() as $it) $qtd += (int) $it->get_quantity();
    return [
        'id' => $o->get_id(),
        'codigo' => (string) $e['codigo'],
        'pedido' => (string) $o->get_order_number(),
        'servico' => (string) ($e['servico'] ?? '') ?: aesfm_servico($o),
        'nome' => (string) ($d['fullName'] ?? ''),
        'rua' => trim(($a['street'] ?? '') . ', ' . ($a['number'] ?? 'S/N'), ', '),
        'complemento' => (string) ($a['addressLine2'] ?? ''),
        'bairro' => (string) ($a['neighborhood'] ?? ''),
        'cidade' => trim(($cep !== '' ? substr($cep, 0, 5) . '-' . substr($cep, 5) . ' ' : '') . ($a['city'] ?? '') . (!empty($a['state']) ? ' - ' . $a['state'] : '')),
        'peso' => (float) ($item['dimensions']['weight'] ?? 0),
        'qtd' => $qtd,
    ];
}

add_action('admin_post_aesfm_etiquetas_loja', function () {
    check_admin_referer('aesfm_etiquetas_loja');
    if (!current_user_can('edit_shop_orders')) wp_die(esc_html__('You do not have permission to do this.', 'ae-shipping-for-mandae-and-woocommerce'), 403);
    $ids = isset($_GET['pedidos']) ? array_values(array_unique(array_filter(array_map('absint', explode(',', sanitize_text_field(wp_unslash($_GET['pedidos']))))))) : [];
    $formato = isset($_GET['formato']) ? sanitize_key(wp_unslash($_GET['formato'])) : '';
    if (in_array($formato, ['10x15', 'a4'], true)) update_user_meta(get_current_user_id(), 'aesfm_etiqueta_formato', $formato);
    $etqs = [];
    foreach (array_slice($ids, 0, 300) as $id) if (($o = wc_get_order($id)) && ($d = aesfm_dados_etiqueta($o))) $etqs[] = $d;
    aesfm_etiquetas_pagina($etqs, aesfm_etiqueta_formato(), $ids);
    exit;
});

/** Página de impressão (documento próprio, sem o painel em volta). */
function aesfm_etiquetas_pagina(array $etqs, string $formato, array $ids): void {
    $ver = fn($f) => AESFM_VERSAO . '.' . (int) filemtime(AESFM_DIR . 'assets/' . $f);
    wp_register_style('aesfm-etiqueta', AESFM_URL . 'assets/etiqueta.css', [], $ver('etiqueta.css'));
    // @page não aceita classe: o tamanho do papel sai daqui, conforme o formato
    wp_add_inline_style('aesfm-etiqueta', '@page { size: ' . ($formato === 'a4' ? 'A4 portrait' : '100mm 150mm') . '; margin: 0; }');
    wp_register_script('aesfm-etiqueta', AESFM_URL . 'assets/etiqueta.js', [], $ver('etiqueta.js'), true);
    $logo = aesfm_etiqueta_logo();
    $rem = aesfm_remetente();
    $um = count($ids) === 1 ? wc_get_order($ids[0]) : null;
    $voltar = $um ? $um->get_edit_order_url() : admin_url('admin.php?page=wc-orders');
    nocache_headers();
    header('Content-Type: text/html; charset=utf-8');
    ?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php /* translators: %d: number of labels */ echo esc_html(sprintf(_n('%d Mandaê label', '%d Mandaê labels', count($etqs), 'ae-shipping-for-mandae-and-woocommerce'), count($etqs))); ?></title>
<?php wp_print_styles(['aesfm-etiqueta']); ?>
</head>
<body class="<?php echo esc_attr('ae-etq-formato-' . $formato); ?>">
  <div class="ae-etq-barra">
    <a href="<?php echo esc_url($voltar); ?>">&larr; <?php echo esc_html(count($ids) === 1 ? __('Back to the order', 'ae-shipping-for-mandae-and-woocommerce') : __('Orders', 'ae-shipping-for-mandae-and-woocommerce')); ?></a>
    <span class="ae-etq-formatos"><?php esc_html_e('Size:', 'ae-shipping-for-mandae-and-woocommerce'); ?>
      <?php foreach (['10x15' => __('10 × 15 cm (thermal printer)', 'ae-shipping-for-mandae-and-woocommerce'), 'a4' => __('A4, 4 per sheet', 'ae-shipping-for-mandae-and-woocommerce')] as $k => $rot) : ?>
        <?php if ($k === $formato) : ?><strong><?php echo esc_html($rot); ?></strong><?php else : ?><a href="<?php echo esc_url(aesfm_etiquetas_url($ids, $k)); ?>"><?php echo esc_html($rot); ?></a><?php endif; ?>
      <?php endforeach; ?>
    </span>
    <?php if (count($etqs) < count($ids)) : ?><span class="ae-etq-aviso"><?php /* translators: %d: number of orders */ echo esc_html(sprintf(_n('%d order of the selection was not sent to Mandaê yet.', '%d orders of the selection were not sent to Mandaê yet.', count($ids) - count($etqs), 'ae-shipping-for-mandae-and-woocommerce'), count($ids) - count($etqs))); ?></span><?php endif; ?>
        <?php if ($etqs) : ?><button type="button" class="ae-etq-imprimir js-ae-etq-imprimir"><?php esc_html_e('Print', 'ae-shipping-for-mandae-and-woocommerce'); ?></button><?php endif; ?>
  </div>
  <?php if (!$etqs) : ?>
    <p class="ae-etq-vazio"><?php esc_html_e('No order of the selection was sent to Mandaê.', 'ae-shipping-for-mandae-and-woocommerce'); ?></p>
  <?php endif; ?>
  <div class="ae-etq-folhas">
  <?php foreach ($etqs as $l) : ?>
    <section class="ae-etq">
      <header class="ae-etq-topo">
        <?php if ($logo !== '') : ?>
          <img class="ae-etq-logo" src="<?php echo esc_url($logo); ?>" alt="<?php echo esc_attr($rem['nome']); ?>">
        <?php else : ?>
          <span class="ae-etq-loja"><?php echo esc_html($rem['nome']); ?></span>
        <?php endif; ?>
        <span class="ae-etq-servico">Mandaê<br><strong><?php echo esc_html($l['servico']); ?></strong></span>
      </header>
      <div class="ae-etq-codigo">
        <?php echo aesfm_code128_svg($l['codigo']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG montado aqui só com números e o texto escapado ?>
        <strong class="ae-etq-rastreio"><?php echo esc_html($l['codigo']); ?></strong>
      </div>
      <div class="ae-etq-venda">
        <span><span class="ae-etq-rot"><?php esc_html_e('Order', 'ae-shipping-for-mandae-and-woocommerce'); ?></span><strong>#<?php echo esc_html($l['pedido']); ?></strong></span>
        <span class="ae-etq-volume"><?php /* translators: %d: number of items */ echo esc_html(sprintf(_n('%d item', '%d items', $l['qtd'], 'ae-shipping-for-mandae-and-woocommerce'), $l['qtd'])); ?><?php if ($l['peso'] > 0) echo esc_html(' · ' . wc_format_localized_decimal(round($l['peso'], 2)) . ' kg'); ?></span>
      </div>
      <div class="ae-etq-bloco ae-etq-dest">
        <span class="ae-etq-rot"><?php esc_html_e('Recipient', 'ae-shipping-for-mandae-and-woocommerce'); ?></span>
        <strong class="ae-etq-nome"><?php echo esc_html($l['nome']); ?></strong>
        <span class="ae-etq-rua"><?php echo esc_html($l['rua']); ?></span>
        <?php if ($l['complemento'] !== '') : ?><span><?php echo esc_html($l['complemento']); ?></span><?php endif; ?>
        <span><?php echo esc_html($l['bairro']); ?></span>
        <strong class="ae-etq-cidade"><?php echo esc_html($l['cidade']); ?></strong>
      </div>
      <footer class="ae-etq-bloco ae-etq-rem">
        <span class="ae-etq-rot"><?php esc_html_e('Sender', 'ae-shipping-for-mandae-and-woocommerce'); ?></span>
        <strong><?php echo esc_html($rem['nome']); ?></strong>
        <?php foreach ((array) $rem['linhas'] as $linha) : ?><span><?php echo esc_html($linha); ?></span><?php endforeach; ?>
      </footer>
    </section>
  <?php endforeach; ?>
  </div>
<?php wp_print_scripts(['aesfm-etiqueta']); ?>
</body>
</html>
    <?php
}
