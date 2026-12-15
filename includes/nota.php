<?php
/**
 * NF-e do pedido: vai com a encomenda (a Mandaê exige para a maioria dos produtos) e pode ser o gatilho do envio
 * ("Quando a NF-e for emitida"). De onde a nota vem, nesta ordem:
 *  1. Plugin AE Omie e plugins de nota reconhecidos (aesfm_fontes_nf), sem configurar nada.
 *  2. Campo do pedido escolhido nas configurações (o botão "Detectar" acha o campo nos últimos pedidos).
 *  3. Filtro aesfm_nota, para qualquer sistema por código.
 * Aviso de nota emitida: do_action('aesfm_nf_pronta', $pedido). Exemplos no readme, em "For developers".
 *
 * A chave só é aceita se for de NF-e de verdade: 44 posições, modelo 55, dígito verificador certo e, se a loja
 * informar o CNPJ emissor, com esse CNPJ. O número da nota sai da própria chave quando a fonte não manda.
 */
defined('ABSPATH') || exit;

/**
 * Chave de acesso de NF-e válida: modelo 55 e dígito verificador módulo 11. Já aceita o CNPJ alfanumérico
 * (NT 2025.001, desde 07/2026): as posições 7 a 20 podem ter letras, que valem código ASCII menos 48 na conta.
 */
function aesfm_chave_nfe_valida(string $chave, string $cnpj = ''): bool {
    if (!preg_match('/^\d{6}[0-9A-Z]{14}\d{24}$/', $chave) || substr($chave, 20, 2) !== '55') return false;
    if (aesfm_mod11(substr($chave, 0, 43)) !== (int) $chave[43]) return false;
    $cnpj = aesfm_doc_limpo($cnpj);
    return $cnpj === '' || substr($chave, 6, 14) === $cnpj;
}
/** Dígito módulo 11 (pesos 2 a 9 da direita para a esquerda; resto 0 ou 1 dá 0), como na chave e no CNPJ. */
function aesfm_mod11(string $base): int {
    $soma = 0; $peso = 2;
    for ($i = strlen($base) - 1; $i >= 0; $i--) { $soma += (ord($base[$i]) - 48) * $peso; $peso = $peso === 9 ? 2 : $peso + 1; }
    $r = $soma % 11;
    return $r < 2 ? 0 : 11 - $r;
}
/** CNPJ válido, numérico ou alfanumérico. */
function aesfm_cnpj_valido(string $cnpj): bool {
    $c = aesfm_doc_limpo($cnpj);
    if (!preg_match('/^[0-9A-Z]{12}\d{2}$/', $c) || preg_match('/^(\d)\1{13}$/', $c)) return false;
    $d1 = aesfm_mod11(substr($c, 0, 12));
    return (int) $c[12] === $d1 && (int) $c[13] === aesfm_mod11(substr($c, 0, 12) . $d1);
}
/** Primeira chave de NF-e válida dentro de um valor: texto (com ou sem espaços e pontos), array ou JSON. */
function aesfm_achar_chave($v, string $cnpj = '', int $nivel = 0): string {
    if ($nivel > 4) return '';
    if (is_object($v)) $v = get_object_vars($v);
    if (is_array($v)) {
        foreach ($v as $x) if (($c = aesfm_achar_chave($x, $cnpj, $nivel + 1)) !== '') return $c;
        return '';
    }
    if (!is_scalar($v)) return '';
    $v = (string) $v;
    if (strlen($v) < 44) return '';
    if (($v[0] === '{' || $v[0] === '[') && is_array($j = json_decode($v, true))) return aesfm_achar_chave($j, $cnpj, $nivel + 1);
    $v = (string) preg_replace('/(?<=[0-9A-Za-z])[ .\-\/](?=[0-9A-Za-z])/', '', strtoupper($v));
    if (preg_match_all('/(?<![0-9A-Z])\d{6}[0-9A-Z]{14}\d{24}(?![0-9A-Z])/', $v, $m)) foreach ($m[0] as $c) if (aesfm_chave_nfe_valida($c, $cnpj)) return $c;
    return '';
}
/** Número da nota guardado dentro da chave (posições 26 a 34). */
function aesfm_numero_da_chave(string $chave): string { return strlen($chave) === 44 ? ltrim(substr($chave, 25, 9), '0') : ''; }

/**
 * Plugins de nota que o plugin lê sem configurar: id => ['nome', 'ativa' (bool), 'campos' (metas onde
 * pode estar a chave), 'numero' (meta do número, opcional), 'ler' (callable WC_Order => ['numero','chave'], para
 * meta com formato próprio, opcional), 'gancho' (action de nota autorizada, opcional)].
 * Filtro aesfm_fontes_nf para incluir outro plugin.
 */
function aesfm_fontes_nf(): array {
    $f = [
        'omie' => ['nome' => 'AE Omie', 'ativa' => aesfm_omie_ativa(), 'campos' => ['_omie_nf_chave'], 'numero' => '_omie_nf_numero', 'gancho' => 'ae_omie_nf_autorizada'],
        // Webmania guarda na meta "nfe" a lista de notas do pedido (NF-e e NFS-e, inclusive canceladas) e não avisa
        // quando o retorno da Sefaz aprova a nota: vale só a NF-e aprovada, e a meta é vigiada ao ser gravada
        'webmania' => ['nome' => 'Nota Fiscal Eletrônica Webmania', 'ativa' => class_exists('WooCommerceNFe'), 'campos' => ['nfe'], 'ler' => 'aesfm_nota_webmania'],
    ];
    return (array) apply_filters('aesfm_fontes_nf', $f);
}

/** Campos do pedido onde procurar a chave: os das fontes reconhecidas (ligadas ou não: pedido antigo guarda a nota) e o configurado. */
function aesfm_campos_nf(): array {
    $c = [];
    foreach (aesfm_fontes_nf() as $f) foreach ((array) ($f['campos'] ?? []) as $k) $c[] = (string) $k;
    if (($k = trim((string) aesfm_cfg('nf_campo'))) !== '') $c[] = $k;
    return array_values(array_unique(array_filter($c)));
}

function aesfm_nota_webmania(WC_Order $o): array {
    foreach (array_reverse((array) $o->get_meta('nfe')) as $n) {
        $n = (array) $n;
        if (($n['modelo'] ?? 'nfe') !== 'nfe' || ($n['status'] ?? '') !== 'aprovado') continue;
        return ['numero' => (string) ($n['n_nfe'] ?? ''), 'chave' => (string) ($n['chave_acesso'] ?? '')];
    }
    return ['numero' => '', 'chave' => ''];
}

/** De onde vem a nota nesta loja (para a tela). '' = nenhuma fonte. */
function aesfm_fonte_nf(): string {
    $nomes = [];
    foreach (aesfm_fontes_nf() as $f) if (!empty($f['ativa'])) $nomes[] = (string) $f['nome'];
    /* translators: %s: order field (meta key) */
    if (($k = trim((string) aesfm_cfg('nf_campo'))) !== '') $nomes[] = sprintf(__('order field %s', 'ae-shipping-for-mandae-and-woocommerce'), $k);
    if (has_filter('aesfm_nota')) $nomes[] = __('custom code (aesfm_nota filter)', 'ae-shipping-for-mandae-and-woocommerce');
    return (string) apply_filters('aesfm_fonte_nf', implode(', ', $nomes));
}

/** NF-e do pedido: ['numero','chave'] ou vazios. */
function aesfm_nota(WC_Order $o): array {
    $cnpj = aesfm_nf_cnpj();
    $nf = ['numero' => '', 'chave' => ''];
    $numero = []; $proprio = [];
    foreach (aesfm_fontes_nf() as $f) {
        $campos = (array) ($f['campos'] ?? []);
        if (!empty($f['ler']) && is_callable($f['ler'])) {
            $proprio = array_merge($proprio, $campos);
            $lida = (array) call_user_func($f['ler'], $o);
            if (aesfm_chave_nfe_valida($c = aesfm_doc_limpo((string) ($lida['chave'] ?? '')), $cnpj)) { $nf = ['numero' => (string) ($lida['numero'] ?? ''), 'chave' => $c]; break; }
            continue;
        }
        if (!empty($f['numero'])) foreach ($campos as $k) $numero[$k] = (string) $f['numero'];
    }
    foreach ($nf['chave'] !== '' ? [] : array_diff(aesfm_campos_nf(), $proprio) as $k) {
        $v = $o->get_meta($k);
        // Plugin antigo que grava com update_post_meta numa loja com HPOS: a meta fica só na tabela de posts
        if (($v === '' || $v === null) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()) $v = get_post_meta($o->get_id(), $k, true);
        if (($c = aesfm_achar_chave($v, $cnpj)) === '') continue;
        $nf = ['numero' => isset($numero[$k]) ? (string) $o->get_meta($numero[$k]) : '', 'chave' => $c];
        break;
    }
    $nf = (array) apply_filters('aesfm_nota', $nf, $o);
    $chave = aesfm_doc_limpo((string) ($nf['chave'] ?? ''));
    if (!aesfm_chave_nfe_valida($chave, $cnpj)) return ['numero' => '', 'chave' => ''];
    return ['numero' => trim((string) ($nf['numero'] ?? '')) ?: aesfm_numero_da_chave($chave), 'chave' => $chave];
}

/* ================================================================ Nota emitida: entra na fila */

/** Nota saiu: se o envio espera a nota e o pedido está pronto, vai para a fila. Aceita pedido ou ID. */
function aesfm_nf_pronta($pedido): void {
    $o = $pedido instanceof WC_Order ? wc_get_order($pedido->get_id()) : wc_get_order(absint($pedido));
    if ($o && aesfm_elegivel($o)) aesfm_enfileirar($o->get_id(), 30);
}
add_action('aesfm_nf_pronta', 'aesfm_nf_pronta');
add_action('init', function () {
    foreach (aesfm_fontes_nf() as $f) if (!empty($f['ativa']) && !empty($f['gancho'])) add_action((string) $f['gancho'], 'aesfm_nf_pronta', 30);
});

// Sistema de nota que só grava a chave no pedido (sem avisar): confere quando o pedido é salvo ou a meta muda
$aesfm_conferir_nf = function ($id) {
    static $vistos = [];
    $id = absint($id);
    // Só marca como visto quando a nota já está lá: o pedido pode ser salvo antes da chave na mesma requisição
    if (!$id || isset($vistos[$id]) || aesfm_modo() !== 'omie_nf' || !($o = wc_get_order($id)) || aesfm_nota($o)['chave'] === '') return;
    $vistos[$id] = true;
    aesfm_nf_pronta($o);
};
add_action('woocommerce_update_order', $aesfm_conferir_nf, 50);
foreach (['added_post_meta', 'updated_post_meta'] as $aesfm_gancho) {
    add_action($aesfm_gancho, function ($meta_id, $post_id, $chave) use ($aesfm_conferir_nf) {
        if (in_array((string) $chave, aesfm_campos_nf(), true)) $aesfm_conferir_nf($post_id);
    }, 50, 3);
}
unset($aesfm_conferir_nf, $aesfm_gancho);

/* ================================================================ Detectar o campo da nota */

/**
 * Procura nos últimos pedidos os campos que guardam uma chave de NF-e válida.
 * ['pedidos' => n analisados, 'campos' => [meta => quantos pedidos], 'cnpjs' => [cnpj => quantos]].
 */
function aesfm_detectar_nf(int $limite = 60): array {
    $cnpj = aesfm_nf_cnpj();
    $campos = []; $cnpjs = []; $n = 0;
    foreach (wc_get_orders(['limit' => $limite, 'orderby' => 'date', 'order' => 'DESC', 'type' => 'shop_order']) as $o) {
        $n++;
        $metas = [];
        foreach ($o->get_meta_data() as $m) $metas[(string) $m->key] = $m->value;
        if (\Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()) {
            foreach ((array) get_post_meta($o->get_id()) as $k => $v) if (!isset($metas[$k])) $metas[$k] = maybe_unserialize($v[0] ?? '');
        }
        foreach ($metas as $k => $v) {
            if (str_starts_with($k, '_aesfm_') || ($c = aesfm_achar_chave($v, $cnpj)) === '') continue;
            $campos[$k] = ($campos[$k] ?? 0) + 1;
            $e = substr($c, 6, 14);
            $cnpjs[$e] = ($cnpjs[$e] ?? 0) + 1;
        }
    }
    arsort($campos);
    arsort($cnpjs);
    return ['pedidos' => $n, 'campos' => $campos, 'cnpjs' => $cnpjs];
}

add_action('admin_post_aesfm_detectar_nf', function () {
    check_admin_referer('aesfm_detectar_nf');
    if (!current_user_can('manage_woocommerce')) wp_die(esc_html__('You do not have permission to do this.', 'ae-shipping-for-mandae-and-woocommerce'), 403);
    set_transient('aesfm_deteccao_nf_' . get_current_user_id(), aesfm_detectar_nf(), 30 * MINUTE_IN_SECONDS);
    wp_safe_redirect(aesfm_url_config() . '#aesfm-nf');
    exit;
});
add_action('admin_post_aesfm_usar_campo_nf', function () {
    check_admin_referer('aesfm_usar_campo_nf');
    if (!current_user_can('manage_woocommerce')) wp_die(esc_html__('You do not have permission to do this.', 'ae-shipping-for-mandae-and-woocommerce'), 403);
    $campo = isset($_GET['campo']) ? sanitize_text_field(wp_unslash($_GET['campo'])) : '';
    $achados = (array) (get_transient('aesfm_deteccao_nf_' . get_current_user_id())['campos'] ?? []);
    if ($campo === '' || !isset($achados[$campo])) {
        aesfm_aviso('error', esc_html__('Run the detection again and choose one of the fields found.', 'ae-shipping-for-mandae-and-woocommerce'));
    } else {
        aesfm_salvar_cfg('nf_campo', $campo);
        /* translators: %s: order field (meta key) */
        aesfm_aviso('success', esc_html(sprintf(__('The NF-e will be read from the order field %s.', 'ae-shipping-for-mandae-and-woocommerce'), $campo)));
    }
    wp_safe_redirect(aesfm_url_config() . '#aesfm-nf');
    exit;
});

/**
 * Trava opcional para lojas com mais de um emitente: só aceita chaves deste CNPJ. Não fica na tela porque o CNPJ
 * já vem dentro da chave (posições 7 a 20); quem precisa usa o filtro aesfm_nf_cnpj.
 */
function aesfm_nf_cnpj(): string {
    return strtoupper(preg_replace('/[^0-9A-Za-z]/', '', (string) apply_filters('aesfm_nf_cnpj', (string) aesfm_cfg('nf_cnpj'))));
}

