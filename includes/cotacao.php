<?php
/**
 * Cotação na API v4 (POST /v4/postalcodes/{CEP}/rates): UMA chamada por carrinho devolve todos os serviços,
 * com cache por requisição e por CEP + itens. Produto sem peso ou medida não cota com dado inventado
 * (a não ser que a loja escolha medidas padrão) e aparece num aviso no painel.
 */
defined('ABSPATH') || exit;

/** "Rápido", "RAPIDO", "Super Rápido" → "rapido"/"superrapido", para casar o nome do serviço. */
function aesfm_norm(string $s): string { return (string) preg_replace('/[^a-z]/', '', strtolower(remove_accents($s))); }

/** Peso (kg) e medidas (cm) do produto, com as medidas padrão quando a loja escolheu usá-las. Null = falta dado. */
function aesfm_medidas(WC_Product $p): ?array {
    $m = [
        'weight' => (float) wc_get_weight((float) $p->get_weight(), 'kg'),
        'height' => (float) wc_get_dimension((float) $p->get_height(), 'cm'),
        'width' => (float) wc_get_dimension((float) $p->get_width(), 'cm'),
        'length' => (float) wc_get_dimension((float) $p->get_length(), 'cm'),
    ];
    if (aesfm_cfg('sem_medidas') === 'padrao') {
        $pad = ['weight' => 'peso_padrao', 'height' => 'altura_padrao', 'width' => 'largura_padrao', 'length' => 'comprimento_padrao'];
        foreach ($pad as $k => $c) if ($m[$k] <= 0) $m[$k] = (float) aesfm_cfg($c);
    }
    $m = (array) apply_filters('aesfm_medidas_produto', $m, $p);
    foreach ($m as $v) if ((float) $v <= 0) return null;
    return $m;
}

/**
 * Cota todos os serviços do pacote. Retorna ['servicos' => [norm => [nome, preço, dias]], 'erro' => ''].
 */
function aesfm_cotar(array $package): array {
    static $memo = [];
    if (!aesfm_ativa()) return ['servicos' => [], 'erro' => 'off'];
    $cep = aesfm_cep((string) ($package['destination']['postcode'] ?? ''));
    if ($cep === '') return ['servicos' => [], 'erro' => 'cep'];
    $seguro = (bool) aesfm_cfg('seguro');
    $itens = []; $faltando = [];
    foreach ((array) ($package['contents'] ?? []) as $l) {
        $p = $l['data'] ?? null;
        if (!$p instanceof WC_Product || !$p->needs_shipping()) continue;
        $q = max(1, (int) ($l['quantity'] ?? 1));
        $m = aesfm_medidas($p);
        if (!$m) { $faltando[$p->get_parent_id() ?: $p->get_id()] = $p->get_name(); continue; }
        $it = ['quantity' => $q, 'weight' => round($m['weight'], 3), 'height' => round($m['height'], 1), 'width' => round($m['width'], 1), 'length' => round($m['length'], 1)];
        if ($seguro) $it['declaredValue'] = round(((float) ($l['line_total'] ?? 0)) / $q, 2) ?: (float) $p->get_price();
        $itens[] = $it;
    }
    if ($faltando) {
        $reg = (array) get_option('aesfm_sem_medidas', []);
        if (array_diff_key($faltando, $reg)) update_option('aesfm_sem_medidas', $reg + $faltando, false);
        return ['servicos' => [], 'erro' => 'medidas'];
    }
    if (!$itens) return ['servicos' => [], 'erro' => 'vazio'];
    // Embalagem: peso extra entra como mais um volume de 1 unidade
    if (($emb = (float) aesfm_cfg('peso_embalagem')) > 0) $itens[] = ['quantity' => 1, 'weight' => round($emb, 3), 'height' => 1, 'width' => 1, 'length' => 1];
    $corpo = (array) apply_filters('aesfm_corpo_cotacao', ['items' => $itens, 'applyInsurance' => $seguro], $package);
    if ($orig = aesfm_cep_origem()) $corpo['originZipCode'] = $orig;
    $chave = 'ae_mdq2_' . md5(aesfm_ambiente() . $cep . wp_json_encode($corpo));
    if (isset($memo[$chave])) return $memo[$chave];
    if (is_array($c = get_transient($chave))) return $memo[$chave] = $c;
    $r = aesfm_req('v4/postalcodes/' . $cep . '/rates', $corpo, 8, 'rates');
    $out = ['servicos' => [], 'erro' => '', 'code' => $r['code']];
    if ($r['code'] === 200) {
        foreach ((array) ($r['body']['data']['shippingServices'] ?? []) as $s) {
            if (!isset($s['name'], $s['price'])) continue;
            $out['servicos'][aesfm_norm((string) $s['name'])] = [(string) $s['name'], (float) $s['price'], (int) ($s['days'] ?? 0)];
        }
        aesfm_guardar_servicos(array_column($out['servicos'], 0));
        set_transient($chave, $out, max(1, (int) aesfm_cfg('cache_min')) * MINUTE_IN_SECONDS);
    } else {
        $out['erro'] = $r['erro'];
        // Erro de negócio (CEP não atendido, limite): não insiste por 10 min; falha de rede tenta na próxima atualização
        if ($r['code'] >= 400 && $r['code'] < 500) set_transient($chave, $out, 10 * MINUTE_IN_SECONDS);
    }
    return $memo[$chave] = $out;
}

/** Teste de conexão: cota um pacote pequeno do CEP de coleta para ele mesmo. Grava o resultado por ambiente. */
function aesfm_testar_conexao(): array {
    $cep = aesfm_cep_origem();
    if (!$cep) return ['ok' => false, 'msg' => __('Fill in the store postcode in WooCommerce → Settings → General, or the pickup postcode in the Mandaê settings.', 'ae-shipping-for-mandae-and-woocommerce')];
    $r = aesfm_req('v4/postalcodes/' . $cep . '/rates', ['items' => [['quantity' => 1, 'weight' => 0.3, 'height' => 10, 'width' => 15, 'length' => 20, 'declaredValue' => 50]], 'originZipCode' => $cep], 15, 'teste');
    $ok = $r['code'] === 200;
    $nomes = $ok ? array_map(fn($s) => (string) ($s['name'] ?? ''), (array) ($r['body']['data']['shippingServices'] ?? [])) : [];
    if ($ok) aesfm_guardar_servicos($nomes);
    /* translators: %s: list of Mandaê services */
    $msg = $ok ? sprintf(__('Connected. Services available for the pickup postcode: %s.', 'ae-shipping-for-mandae-and-woocommerce'), implode(', ', array_filter($nomes)) ?: '—') : $r['erro'];
    update_option('aesfm_conexao_' . aesfm_ambiente(), ['ok' => $ok, 'quando' => current_time('mysql'), 'msg' => $msg], false);
    return ['ok' => $ok, 'msg' => $msg];
}

/* ================================================================ Painel: produtos sem peso ou medidas */

// Aparece no Painel, na configuração da Mandaê (lista) e no próprio produto afetado
add_action('admin_notices', function () {
    $s = (array) get_option('aesfm_sem_medidas', []);
    $t = get_current_screen();
    if (!$s || !$t || !current_user_can('edit_products') || aesfm_cfg('sem_medidas') === 'padrao') return;
    // Seção atual vem do WooCommerce ($current_section) e o produto do $post da tela de edição: nada lido da URL
    global $current_section, $post;
    $config = $t->id === 'woocommerce_page_wc-settings' && sanitize_key((string) $current_section) === 'aesfm';
    $produto = $t->id === 'product' && $post instanceof WP_Post ? (int) $post->ID : 0;
    if ($t->id !== 'dashboard' && !$config && !isset($s[$produto])) return;
    $antes = $s;
    foreach (array_keys($s) as $id) {
        $p = wc_get_product($id);
        if (!$p) { unset($s[$id]); continue; }
        $filhos = $p->is_type('variable') ? array_filter(array_map('wc_get_product', $p->get_children())) : [$p];
        if (!array_filter($filhos, fn($f) => $f->needs_shipping() && !aesfm_medidas($f))) unset($s[$id]);
    }
    if ($s !== $antes) update_option('aesfm_sem_medidas', $s, false);
    if ($produto) {
        if (isset($s[$produto])) echo '<div class="notice notice-warning"><p><strong>' . esc_html__('Mandaê is not quoting shipping', 'ae-shipping-for-mandae-and-woocommerce') . '</strong> ' . esc_html__('for carts with this product: weight or dimensions are missing in the Shipping tab.', 'ae-shipping-for-mandae-and-woocommerce') . '</p></div>';
        return;
    }
    if (!$s) return;
    $links = array_map(fn($id, $n) => '<a href="' . esc_url((string) get_edit_post_link($id)) . '">' . esc_html($n) . '</a>', array_keys($s), $s);
    /* translators: %d: number of other products */
    $mais = count($s) > 12 ? ' ' . sprintf(__('and %d more', 'ae-shipping-for-mandae-and-woocommerce'), count($s) - 12) : '';
    echo '<div class="notice notice-warning"><p><strong>' . esc_html__('Mandaê is not quoting shipping', 'ae-shipping-for-mandae-and-woocommerce') . '</strong> '
        . esc_html__('for carts with these products, because weight or dimensions are missing (Shipping tab of the product):', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . wp_kses_post(implode(', ', array_slice($links, 0, 12))) . esc_html($mais) . '.</p></div>';
});

// Prazo previsto para outros plugins AEPress (Omie lê "Entrega prevista" da linha de frete)
add_filter('ae_omie_transportadora', function ($t, $o, $sh) {
    if ($sh instanceof WC_Order_Item_Shipping && $sh->get_method_id() === 'aesfm' && ($v = (string) $sh->get_meta('_aesfm_previsao')) && ($d = date_create($v))) $t['prevista'] = $d->format('d/m/Y');
    return $t;
}, 5, 3);
