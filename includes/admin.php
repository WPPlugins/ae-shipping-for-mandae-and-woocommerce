<?php
/**
 * Painel: passo a passo e log na configuração, caixa "Mandaê" no pedido (envio, etiqueta, rastreio),
 * coluna na lista de pedidos e ações em massa (enviar e imprimir etiquetas).
 */
defined('ABSPATH') || exit;

/* ================================================================ Arquivos do painel */

add_action('admin_enqueue_scripts', function () {
    $t = get_current_screen();
    if (!$t) return;
    $pedidos = function_exists('wc_get_page_screen_id') ? wc_get_page_screen_id('shop-order') : 'shop_order';
    $telas = ['woocommerce_page_wc-settings', $pedidos, 'shop_order', 'edit-shop_order', 'woocommerce_page_wc-orders'];
    if (!in_array($t->id, $telas, true)) return;
    $ver = fn($f) => AESFM_VERSAO . '.' . (int) filemtime(AESFM_DIR . 'assets/' . $f);
    wp_enqueue_style('aesfm-historico', AESFM_URL . 'assets/historico.css', [], $ver('historico.css'));
    wp_enqueue_style('aesfm-admin', AESFM_URL . 'assets/admin.css', ['aesfm-historico'], $ver('admin.css'));
    wp_enqueue_script('aesfm-admin', AESFM_URL . 'assets/admin.js', [], $ver('admin.js'), true);
});

/* ================================================================ Avisos de uma vez (depois de redirecionar) */

function aesfm_aviso(string $tipo, string $html): void { set_transient('aesfm_aviso_' . get_current_user_id(), [$tipo, $html], 120); }
add_action('admin_notices', function () {
    $a = get_transient('aesfm_aviso_' . get_current_user_id());
    if (!is_array($a)) return;
    delete_transient('aesfm_aviso_' . get_current_user_id());
    echo '<div class="notice notice-' . esc_attr($a[0]) . ' is-dismissible"><p>' . wp_kses($a[1], ['a' => ['href' => [], 'target' => [], 'rel' => [], 'class' => []], 'strong' => [], 'br' => []]) . '</p></div>';
});

// Site copiado com a produção da Mandaê: aviso no Painel, na configuração e nos pedidos até alguém confirmar
add_action('admin_notices', function () {
    $t = get_current_screen();
    if (!$t || !current_user_can('manage_woocommerce') || !aesfm_ativa() || aesfm_site_liberado()) return;
    if (!in_array($t->id, ['dashboard', 'woocommerce_page_wc-settings', 'woocommerce_page_wc-orders', 'edit-shop_order'], true)) return;
    echo '<div class="notice notice-error"><p><strong>Mandaê</strong> · ' . esc_html(aesfm_msg_site()) . ' <a href="' . esc_url(aesfm_url_config()) . '">' . esc_html__('Mandaê settings', 'ae-shipping-for-mandae-and-woocommerce') . '</a></p></div>';
});

/* ================================================================ Configuração: passo a passo e log */

/** Algum método "Mandaê" ligado numa zona de entrega. */
function aesfm_tem_metodo(): bool {
    foreach (array_merge([['zone_id' => 0]], WC_Shipping_Zones::get_zones()) as $z) {
        foreach ((new WC_Shipping_Zone((int) $z['zone_id']))->get_shipping_methods(true) as $m) if ($m->id === 'aesfm') return true;
    }
    return false;
}

/** Etapas da tela de configuração: título, resumo e o que precisa estar feito em cada uma. */
function aesfm_etapas(): array {
    $con = (array) get_option('aesfm_conexao_' . aesfm_ambiente(), []);
    $medidas = aesfm_cfg('sem_medidas') === 'padrao' || !get_option('aesfm_sem_medidas');
    $cli = aesfm_campos_cliente();
    return [
        'conexao' => [__('Account and environment', 'ae-shipping-for-mandae-and-woocommerce'), __('Token, IDs and tracking notice', 'ae-shipping-for-mandae-and-woocommerce'), [
            [aesfm_ativa(), __('Paste the token and enable', 'ae-shipping-for-mandae-and-woocommerce'), __('Mandaê app → Account settings → API. Each environment has its own token.', 'ae-shipping-for-mandae-and-woocommerce')],
            [!empty($con['ok']), __('Test the connection', 'ae-shipping-for-mandae-and-woocommerce'), $con ? (string) $con['msg'] : __('Save, then use the "Test connection" button at the top.', 'ae-shipping-for-mandae-and-woocommerce')],
            [aesfm_pronta_envio(), __('Fill in customer ID and tracking prefix', 'ae-shipping-for-mandae-and-woocommerce'), __('Needed to send orders and print labels. Both are in the Mandaê app.', 'ae-shipping-for-mandae-and-woocommerce')],
            [(bool) get_option('aesfm_ultimo_webhook'), __('Register the webhook', 'ae-shipping-for-mandae-and-woocommerce'), __('Copy the values in "Tracking notice (webhook)" below into the Mandaê app. The step is marked done on the first notice.', 'ae-shipping-for-mandae-and-woocommerce')],
        ]],
        'cotacao' => [__('Shipping at checkout', 'ae-shipping-for-mandae-and-woocommerce'), __('Services, pickup postcode and sizes', 'ae-shipping-for-mandae-and-woocommerce'), [
            [aesfm_tem_metodo(), __('Add the services to a shipping zone', 'ae-shipping-for-mandae-and-woocommerce'), __('WooCommerce → Settings → Shipping → your zone → Add shipping method → Mandaê. One per service.', 'ae-shipping-for-mandae-and-woocommerce')],
            [$medidas, __('Products with weight and dimensions', 'ae-shipping-for-mandae-and-woocommerce'), __('Products without them do not get a quote. The dashboard lists the ones missing.', 'ae-shipping-for-mandae-and-woocommerce')],
        ]],
        'envio' => [__('Sending orders', 'ae-shipping-for-mandae-and-woocommerce'), __('When it goes, NF-e and label', 'ae-shipping-for-mandae-and-woocommerce'), [
            [$cli[0], __('CPF/CNPJ and neighbourhood at checkout', 'ae-shipping-for-mandae-and-woocommerce'), $cli[1]],
        ]],
        'rastreio' => [__('Tracking and statuses', 'ae-shipping-for-mandae-and-woocommerce'), __('Order status and what the customer sees', 'ae-shipping-for-mandae-and-woocommerce'), []],
        'avisos' => [__('Alerts and log', 'ae-shipping-for-mandae-and-woocommerce'), __('Who is warned and the call history', 'ae-shipping-for-mandae-and-woocommerce'), []],
    ];
}

/** Abas das etapas, com o andamento de cada uma. Sem JS, todas as etapas aparecem em sequência. */
function aesfm_etapas_nav_html(): string {
    $etapas = aesfm_etapas();
    $todos = array_merge(...array_column($etapas, 2));
    $feitos = count(array_filter(array_column($todos, 0)));
    /* translators: 1: steps done, 2: total steps */
    $h = '<p class="aesfm-etapas-resumo"><strong>' . esc_html__('Setup', 'ae-shipping-for-mandae-and-woocommerce') . '</strong> ' . esc_html(sprintf(__('%1$d of %2$d done', 'ae-shipping-for-mandae-and-woocommerce'), $feitos, count($todos)))
        . ' <span class="aesfm-amb aesfm-amb--' . esc_attr(aesfm_ambiente()) . '">' . esc_html(aesfm_nome_ambiente()) . '</span></p><nav class="nav-tab-wrapper aesfm-etapas" aria-label="' . esc_attr__('Setup steps', 'ae-shipping-for-mandae-and-woocommerce') . '">';
    $n = 0;
    foreach ($etapas as $k => [$tit, $sub, $itens]) {
        $falta = count($itens) - count(array_filter(array_column($itens, 0)));
        /* translators: %d: number of pending items */
        $st = !$itens ? __('Optional', 'ae-shipping-for-mandae-and-woocommerce') : ($falta ? sprintf(_n('%d pending', '%d pending', $falta, 'ae-shipping-for-mandae-and-woocommerce'), $falta) : __('Done', 'ae-shipping-for-mandae-and-woocommerce'));
        $h .= '<a href="#aesfm-etapa-' . esc_attr($k) . '" class="nav-tab aesfm-etapa' . ($itens && $falta ? ' is-pendente' : ($itens ? ' is-feita' : '')) . '" data-etapa="' . esc_attr($k) . '">'
            . '<span class="aesfm-etapa-n">' . (++$n) . '</span><span class="aesfm-etapa-txt"><span class="aesfm-etapa-tit">' . esc_html($tit) . '</span><span class="aesfm-etapa-st">' . esc_html($st) . '</span></span></a>';
    }
    return $h . '</nav>';
}

/** Lista do que falta na etapa (some quando tudo está feito, para não ocupar espaço). */
function aesfm_etapa_lista_html(string $k): string {
    $etapas = aesfm_etapas();
    [$tit, $sub, $itens] = $etapas[$k] ?? ['', '', []];
    $h = '';
    if ($itens && in_array(false, array_column($itens, 0), true)) {
        $h .= '<ol class="aesfm-passos">';
        foreach ($itens as [$ok, $t, $txt]) $h .= '<li class="' . ($ok ? 'is-feito' : '') . '"><span class="aesfm-passo-st"></span><div><span class="aesfm-passo-tit">' . esc_html($t) . '</span><p>' . esc_html($txt) . '</p></div></li>';
        $h .= '</ol>';
    }
    $rot = (array) get_option('aesfm_ultima_rotina', []);
    if ($k === 'rastreio' && $rot) {
        /* translators: 1: date and time, 2: number of open parcels, 3: number of parcels checked */
        $h .= '<p class="aesfm-passos-rodape">' . esc_html(sprintf(__('Last tracking check: %1$s · %2$d open parcel(s), %3$d checked with Mandaê.', 'ae-shipping-for-mandae-and-woocommerce'), date_i18n(get_option('date_format') . ' H:i', (int) strtotime($rot['quando'])), (int) $rot['n'], (int) ($rot['consultados'] ?? $rot['n']))) . ' '
            . esc_html(!empty($rot['webhook']) ? __('The webhook is arriving, so each parcel is checked at most once a day as a backup.', 'ae-shipping-for-mandae-and-woocommerce') : __('No webhook in the last 48 hours: parcels are checked at the configured interval.', 'ae-shipping-for-mandae-and-woocommerce')) . '</p>';
    }
    return $h;
}

function aesfm_log_html(): string {
    $l = array_slice((array) get_option('aesfm_log', []), 0, 30);
    if (!$l) return '';
    $h = '<h4 class="aesfm-log-tit">' . esc_html__('Last calls to Mandaê', 'ae-shipping-for-mandae-and-woocommerce') . '</h4><table class="widefat striped aesfm-log"><thead><tr><th>' . esc_html__('When', 'ae-shipping-for-mandae-and-woocommerce') . '</th><th>' . esc_html__('Call', 'ae-shipping-for-mandae-and-woocommerce') . '</th><th>' . esc_html__('Reference', 'ae-shipping-for-mandae-and-woocommerce') . '</th><th>' . esc_html__('Result', 'ae-shipping-for-mandae-and-woocommerce') . '</th></tr></thead><tbody>';
    foreach ($l as $x) {
        $h .= '<tr><td>' . esc_html(date_i18n('d/m H:i', (int) strtotime($x['em']))) . ($x['amb'] === 'sandbox' ? ' <span class="aesfm-amb aesfm-amb--sandbox">sandbox</span>' : '') . '</td><td><code>' . esc_html($x['acao']) . '</code></td><td>' . esc_html($x['ref']) . '</td>'
            . '<td><span class="aesfm-st aesfm-st--' . ($x['status'] === 'ok' ? 'ok' : 'erro') . '">' . esc_html($x['status'] === 'ok' ? 'OK' : __('Error', 'ae-shipping-for-mandae-and-woocommerce')) . '</span> ' . esc_html($x['status'] === 'ok' ? '' : $x['msg']) . '</td></tr>';
    }
    return $h . '</tbody></table>';
}

add_action('admin_post_aesfm_testar', function () {
    check_admin_referer('aesfm_testar');
    if (!current_user_can('manage_woocommerce')) wp_die(esc_html__('You do not have permission to do this.', 'ae-shipping-for-mandae-and-woocommerce'), 403);
    $r = aesfm_cfg('token') !== '' ? aesfm_testar_conexao() : ['ok' => false, 'msg' => __('Paste the token of the selected environment and save first.', 'ae-shipping-for-mandae-and-woocommerce')];
    /* translators: 1: environment, 2: result */
    aesfm_aviso($r['ok'] ? 'success' : 'error', esc_html(sprintf(__('Mandaê (%1$s): %2$s', 'ae-shipping-for-mandae-and-woocommerce'), aesfm_nome_ambiente(), $r['msg'])));
    wp_safe_redirect(aesfm_url_config());
    exit;
});

/* ================================================================ Pedido: caixa lateral */

add_action('add_meta_boxes', function ($tipo = '', $obj = null) {
    if (!apply_filters('aesfm_metabox', true)) return;
    $tela = function_exists('wc_get_page_screen_id') ? wc_get_page_screen_id('shop-order') : 'shop_order';
    add_meta_box('aesfm', 'Mandaê', 'aesfm_caixa', $tela, 'side', 'high');
    $o = $obj instanceof WC_Order ? $obj : ($obj instanceof WP_Post ? wc_get_order($obj->ID) : null);
    if ($o && aesfm_rastreio($o)) add_meta_box('aesfm-historico', __('Tracking history', 'ae-shipping-for-mandae-and-woocommerce'), 'aesfm_caixa_historico', $tela, 'normal', 'default');
}, 41, 2);

/** Caixa larga: histórico completo do rastreio, com o texto amigável e o original da Mandaê. */
function aesfm_caixa_historico($obj): void {
    $o = $obj instanceof WC_Order ? $obj : wc_get_order($obj->ID ?? 0);
    $r = $o ? aesfm_rastreio($o) : [];
    if (!$r) return;
    $link = aesfm_link($r['codigo']);
    $partes = ['Mandaê · <code>' . esc_html($r['codigo']) . '</code>'];
    if (!empty($r['transportadora'])) $partes[] = esc_html($r['transportadora']) . (!empty($r['codigo_transportadora']) ? ' · <code>' . esc_html($r['codigo_transportadora']) . '</code>' : '');
    /* translators: %s: date and time */
    if (!empty($r['atualizado'])) $partes[] = esc_html(sprintf(__('checked %s', 'ae-shipping-for-mandae-and-woocommerce'), wp_date(get_option('date_format') . ' H:i', (int) $r['atualizado'])));
    echo '<div class="aesfm-historico-topo"><p>' . implode(' <span class="aesfm-sep">·</span> ', $partes) . '</p><p>' // phpcs:ignore WordPress.Security.EscapeOutput -- partes já escapadas
        . ($link ? '<a href="' . esc_url($link) . '" target="_blank" rel="noopener">' . esc_html__('Open on the carrier site', 'ae-shipping-for-mandae-and-woocommerce') . '</a> ' : '')
        . '<a class="button button-small" href="' . esc_url(aesfm_acao_url('aesfm_atualizar', $o)) . '">' . esc_html__('Refresh tracking', 'ae-shipping-for-mandae-and-woocommerce') . '</a></p></div>';
    echo aesfm_historico_html($r, true); // phpcs:ignore WordPress.Security.EscapeOutput -- HTML montado com escape
}

function aesfm_acao_url(string $acao, WC_Order $o): string {
    return wp_nonce_url(admin_url('admin-post.php?action=' . $acao . '&pedido=' . $o->get_id()), $acao . '_' . $o->get_id());
}

function aesfm_caixa($obj): void {
    $o = $obj instanceof WC_Order ? $obj : wc_get_order($obj->ID ?? 0);
    if (!$o) return;
    $e = aesfm_envio($o);
    if ($e) {
        $r = aesfm_rastreio($o);
        $nomes = aesfm_situacoes();
        $sit = $r['situacao'] ?? 'aguardando';
        $tipo = in_array($sit, ['entregue'], true) ? 'ok' : (in_array($sit, ['problema', 'devolucao', 'devolvido'], true) ? 'erro' : 'info');
        echo '<p><span class="aesfm-st aesfm-st--' . esc_attr($tipo) . '">' . esc_html($nomes[$sit] ?? $sit) . '</span> <span class="aesfm-sub">' . esc_html(aesfm_servicos()[$e['servico']] ?? $e['servico']) . '</span></p>';
        $link = aesfm_link($e['codigo']);
        echo '<p class="aesfm-codigo"><code>' . esc_html($e['codigo']) . '</code>' . ($link ? ' <a href="' . esc_url($link) . '" target="_blank" rel="noopener">' . esc_html__('track', 'ae-shipping-for-mandae-and-woocommerce') . '</a>' : '') . '</p>';
        $sub = [date_i18n(get_option('date_format') . ' H:i', (int) strtotime($e['quando']))];
        if ($e['ambiente'] === 'sandbox') $sub[] = __('sandbox (test)', 'ae-shipping-for-mandae-and-woocommerce');
        $sub[] = $e['nf'] ? __('with NF-e', 'ae-shipping-for-mandae-and-woocommerce') : __('without NF-e', 'ae-shipping-for-mandae-and-woocommerce');
        echo '<p class="aesfm-sub">' . esc_html(implode(' · ', $sub)) . '</p>';
        /* translators: %s: price */
        if ($c = $o->get_meta('_aesfm_custo')) echo '<p class="aesfm-sub">' . wp_kses_post(sprintf(__('Shipping charged by Mandaê: %s', 'ae-shipping-for-mandae-and-woocommerce'), wc_price((float) $c))) . '</p>';
        if (!empty($r['eventos'])) {
            $ult = aesfm_evento((array) $r['eventos'][0]);
            echo '<p class="aesfm-ultimo"><strong>' . esc_html($ult['titulo']) . '</strong>' . ($ult['quando'] ? ' <time>' . esc_html(wp_date('d/m H:i', $ult['quando'])) . '</time>' : '')
                . '<br><a href="#aesfm-historico">' . esc_html(sprintf(/* translators: %d: number of tracking events */ _n('See history (%d update)', 'See history (%d updates)', count($r['eventos']), 'ae-shipping-for-mandae-and-woocommerce'), count($r['eventos']))) . '</a></p>';
        }
        if (!empty($r['erro'])) echo '<p class="aesfm-erro">' . esc_html($r['erro']) . '</p>';
        $loja = aesfm_etiquetas_url([$o->get_id()]);
        $pdf = aesfm_acao_url('aesfm_etiqueta', $o);
        $principal = aesfm_modelo_etiqueta() === 'loja' ? $loja : $pdf;
        echo '<p class="aesfm-acoes"><a class="button button-primary" href="' . esc_url($principal) . '" target="_blank" rel="noopener">' . esc_html__('Print label', 'ae-shipping-for-mandae-and-woocommerce') . '</a> '
            . '<a class="button" href="' . esc_url(aesfm_acao_url('aesfm_atualizar', $o)) . '">' . esc_html__('Refresh tracking', 'ae-shipping-for-mandae-and-woocommerce') . '</a></p>'
            . '<p class="aesfm-dica"><a href="' . esc_url($principal === $loja ? $pdf : $loja) . '" target="_blank" rel="noopener">' . esc_html($principal === $loja ? __('Open the Mandaê PDF label', 'ae-shipping-for-mandae-and-woocommerce') : __('Open the store label', 'ae-shipping-for-mandae-and-woocommerce')) . '</a></p>';
        if (!in_array($sit, ['entregue', 'devolvido'], true)) echo '<p class="aesfm-dica">' . esc_html__('Cancelling is done in the Mandaê app (the API does not cancel parcels).', 'ae-shipping-for-mandae-and-woocommerce') . '</p>';
        return;
    }
    if (!aesfm_site_liberado()) { echo '<p class="aesfm-erro">' . esc_html(aesfm_msg_site()) . '</p>'; return; }
    if (!aesfm_pronta_envio()) {
        echo '<p class="aesfm-sub">' . esc_html__('To send orders, fill in token, customer ID and tracking prefix in', 'ae-shipping-for-mandae-and-woocommerce') . ' <a href="' . esc_url(aesfm_url_config()) . '">' . esc_html__('Mandaê settings', 'ae-shipping-for-mandae-and-woocommerce') . '</a>.</p>';
        return;
    }
    $erro = (string) $o->get_meta('_aesfm_erro');
    $tent = (int) $o->get_meta('_aesfm_tentativas');
    if ($erro) echo '<p class="aesfm-erro">' . esc_html($erro) . '</p>';
    /* translators: 1: attempt, 2: maximum attempts */
    elseif ($tent) echo '<p class="aesfm-sub">' . esc_html(sprintf(__('Mandaê did not answer. New automatic attempt scheduled (%1$d of %2$d).', 'ae-shipping-for-mandae-and-woocommerce'), $tent, count(AESFM_ESPERAS))) . '</p>';
    elseif (!aesfm_eh_mandae($o)) echo '<p class="aesfm-sub">' . esc_html__('The shipping of this order is not Mandaê. To ship with Mandaê anyway, use the button.', 'ae-shipping-for-mandae-and-woocommerce') . '</p>';
    elseif (function_exists('as_has_scheduled_action') && (as_has_scheduled_action('aesfm_enviar_fila', [$o->get_id(), 0], AESFM_GRUPO) || as_has_scheduled_action('aesfm_enviar_fila', [$o->get_id(), 1], AESFM_GRUPO))) {
        echo '<p class="aesfm-sub">' . esc_html__('In the queue: goes to Mandaê in a moment.', 'ae-shipping-for-mandae-and-woocommerce') . '</p>';
    } else {
        $modo = aesfm_modo();
        /* translators: %s: order statuses */
        $txt = $modo === 'status' ? sprintf(__('Goes to Mandaê automatically when the status is %s.', 'ae-shipping-for-mandae-and-woocommerce'), implode(', ', array_map('wc_get_order_status_name', aesfm_status_enviar())))
            : ($modo === 'omie_nf' ? __('Goes to Mandaê automatically when the NF-e is issued.', 'ae-shipping-for-mandae-and-woocommerce') : __('Manual sending: use the button when the order is ready.', 'ae-shipping-for-mandae-and-woocommerce'));
        echo '<p class="aesfm-sub">' . esc_html($txt) . '</p>';
    }
    if (!$o->has_status(AESFM_FORA)) {
        echo '<p class="aesfm-acoes"><a class="button" href="' . esc_url(aesfm_acao_url('aesfm_enviar', $o)) . '">' . esc_html($erro ? __('Retry', 'ae-shipping-for-mandae-and-woocommerce') : __('Send to Mandaê', 'ae-shipping-for-mandae-and-woocommerce')) . '</a></p>';
        if (aesfm_cfg('enviar_nf') && aesfm_nota($o)['chave'] === '' && aesfm_omie_ativa()) echo '<p class="aesfm-dica">' . esc_html__('No NF-e yet: if you send now, the invoice does not go with it.', 'ae-shipping-for-mandae-and-woocommerce') . '</p>';
    }
}

function aesfm_voltar(int $id): void {
    wp_safe_redirect(wp_get_referer() ?: admin_url('admin.php?page=wc-orders&action=edit&id=' . $id));
    exit;
}
add_action('admin_post_aesfm_enviar', function () {
    $id = absint(wp_unslash($_GET['pedido'] ?? 0));
    check_admin_referer('aesfm_enviar_' . $id);
    if (!current_user_can('edit_shop_orders')) wp_die(esc_html__('You do not have permission to do this.', 'ae-shipping-for-mandae-and-woocommerce'), 403);
    if ($o = wc_get_order($id)) {
        $o->delete_meta_data('_aesfm_erro'); // tentativa manual: começa do zero
        $o->save();
        $r = aesfm_enviar($o, true);
        aesfm_aviso($r['ok'] ? 'success' : 'error', esc_html('Mandaê: ' . $r['msg']));
    }
    aesfm_voltar($id);
});
add_action('admin_post_aesfm_atualizar', function () {
    $id = absint(wp_unslash($_GET['pedido'] ?? 0));
    check_admin_referer('aesfm_atualizar_' . $id);
    if (!current_user_can('edit_shop_orders')) wp_die(esc_html__('You do not have permission to do this.', 'ae-shipping-for-mandae-and-woocommerce'), 403);
    if (($o = wc_get_order($id)) && aesfm_rastreio($o)) {
        $r = aesfm_atualizar($o);
        $nomes = aesfm_situacoes();
        aesfm_aviso(!empty($r['erro']) ? 'error' : 'success', esc_html('Mandaê: ' . (($r['erro'] ?? '') ?: ($nomes[$r['situacao']] ?? $r['situacao']) . ($r['desc'] ? ' · ' . $r['desc'] : ''))));
    }
    aesfm_voltar($id);
});
function aesfm_abrir_etiqueta(string $url): void {
    $host = (string) wp_parse_url($url, PHP_URL_HOST);
    add_filter('allowed_redirect_hosts', fn($h) => array_merge((array) $h, [$host]));
    wp_safe_redirect($url);
    exit;
}
add_action('admin_post_aesfm_etiqueta', function () {
    $id = absint(wp_unslash($_GET['pedido'] ?? 0));
    check_admin_referer('aesfm_etiqueta_' . $id);
    if (!current_user_can('edit_shop_orders')) wp_die(esc_html__('You do not have permission to do this.', 'ae-shipping-for-mandae-and-woocommerce'), 403);
    $o = wc_get_order($id);
    $e = $o ? aesfm_envio($o) : [];
    $r = aesfm_etiquetas($e ? [$e['codigo']] : []);
    if ($r['ok']) aesfm_abrir_etiqueta($r['url']);
    /* translators: %s: error */
    wp_die(esc_html(sprintf(__('Could not generate the label: %s', 'ae-shipping-for-mandae-and-woocommerce'), $r['erro'])), esc_html__('Mandaê label', 'ae-shipping-for-mandae-and-woocommerce'), ['back_link' => true]);
});

/* ================================================================ Lista de pedidos: coluna e ações em massa */

foreach (['woocommerce_page_wc-orders', 'edit-shop_order'] as $aesfm_tela) {
    add_filter('manage_' . $aesfm_tela . '_columns', function ($c) {
        if (!apply_filters('aesfm_coluna', aesfm_ativa())) return $c;
        $n = [];
        foreach ($c as $k => $v) { $n[$k] = $v; if ($k === 'order_status') $n['aesfm'] = 'Mandaê'; }
        if (!isset($n['aesfm'])) $n['aesfm'] = 'Mandaê';
        return $n;
    });
    add_filter('bulk_actions-' . $aesfm_tela, fn($b) => $b + ['aesfm_enviar' => __('Send to Mandaê', 'ae-shipping-for-mandae-and-woocommerce'), 'aesfm_etiquetas' => __('Print Mandaê labels', 'ae-shipping-for-mandae-and-woocommerce')]);
    add_filter('handle_bulk_actions-' . $aesfm_tela, 'aesfm_acao_massa', 10, 3);
}
unset($aesfm_tela);
$aesfm_coluna = function ($col, $o) {
    if ($col !== 'aesfm') return;
    $o = $o instanceof WC_Order ? $o : wc_get_order($o);
    if (!$o) return;
    if ($e = aesfm_envio($o)) {
        $r = aesfm_rastreio($o);
        $sit = $r['situacao'] ?? 'aguardando';
        $tipo = $sit === 'entregue' ? 'ok' : (in_array($sit, ['problema', 'devolucao', 'devolvido'], true) ? 'erro' : 'info');
        echo '<span class="aesfm-st aesfm-st--' . esc_attr($tipo) . '" title="' . esc_attr($e['codigo'] . (!empty($r['desc']) ? ' · ' . $r['desc'] : '')) . '">' . esc_html(aesfm_situacoes()[$sit] ?? $sit) . '</span>';
    } elseif ($err = (string) $o->get_meta('_aesfm_erro')) {
        echo '<span class="aesfm-st aesfm-st--erro" title="' . esc_attr($err) . '">' . esc_html__('Error', 'ae-shipping-for-mandae-and-woocommerce') . '</span>';
    } elseif (aesfm_eh_mandae($o) && !$o->has_status(AESFM_FORA)) {
        echo '<span class="aesfm-st">' . esc_html__('Not sent', 'ae-shipping-for-mandae-and-woocommerce') . '</span>';
    } else {
        echo '<span aria-hidden="true">–</span>';
    }
};
add_action('manage_woocommerce_page_wc-orders_custom_column', $aesfm_coluna, 10, 2);
add_action('manage_shop_order_posts_custom_column', $aesfm_coluna, 10, 2);
unset($aesfm_coluna);

function aesfm_acao_massa($url, $acao, $ids) {
    if (!in_array($acao, ['aesfm_enviar', 'aesfm_etiquetas'], true) || !current_user_can('edit_shop_orders')) return $url;
    $pedidos = array_filter(array_map('wc_get_order', array_map('absint', (array) $ids)));
    if ($acao === 'aesfm_enviar') {
        if (!aesfm_site_liberado()) { aesfm_aviso('error', esc_html(aesfm_msg_site())); return $url; }
        if (!aesfm_pronta_envio()) { aesfm_aviso('error', esc_html__('Mandaê is not set up to send orders: token, customer ID or tracking prefix missing.', 'ae-shipping-for-mandae-and-woocommerce')); return $url; }
        $n = 0; $ja = 0;
        foreach ($pedidos as $o) {
            if (aesfm_envio($o)) { $ja++; continue; }
            if ($o->has_status(AESFM_FORA)) continue;
            $o->delete_meta_data('_aesfm_erro');
            $o->save();
            aesfm_enfileirar($o->get_id(), 0, true);
            $n++;
        }
        /* translators: %d: number of orders */
        $msg = $n ? sprintf(_n('%d order queued for Mandaê. The result shows in each order in a moment.', '%d orders queued for Mandaê. The result shows in each order in a moment.', $n, 'ae-shipping-for-mandae-and-woocommerce'), $n) : __('No order of the selection can go to Mandaê (already sent, not paid or cancelled).', 'ae-shipping-for-mandae-and-woocommerce');
        /* translators: %d: number of orders */
        if ($ja) $msg .= ' ' . sprintf(_n('%d had already been sent.', '%d had already been sent.', $ja, 'ae-shipping-for-mandae-and-woocommerce'), $ja);
        aesfm_aviso($n ? 'success' : 'warning', esc_html($msg));
        return $url;
    }
    if (aesfm_modelo_etiqueta() === 'loja') return aesfm_etiquetas_url(array_map(fn($o) => $o->get_id(), $pedidos));
    $cods = [];
    foreach ($pedidos as $o) if ($e = aesfm_envio($o)) $cods[] = $e['codigo'];
    $r = aesfm_etiquetas($cods);
    if (!$r['ok']) { aesfm_aviso('error', esc_html('Mandaê: ' . $r['erro'])); return $url; }
    /* translators: %d: number of labels */
    $msg = esc_html(sprintf(_n('%d label ready.', '%d labels ready.', count($cods), 'ae-shipping-for-mandae-and-woocommerce'), count($cods))) . ' <a class="button button-primary" href="' . esc_url($r['url']) . '" target="_blank" rel="noopener">' . esc_html__('Open PDF', 'ae-shipping-for-mandae-and-woocommerce') . '</a> ' . esc_html__('The link is valid for 1 hour.', 'ae-shipping-for-mandae-and-woocommerce');
    /* translators: %d: number of orders */
    if (count($cods) < count($pedidos)) $msg .= ' ' . esc_html(sprintf(_n('%d order of the selection was not sent to Mandaê yet.', '%d orders of the selection were not sent to Mandaê yet.', count($pedidos) - count($cods), 'ae-shipping-for-mandae-and-woocommerce'), count($pedidos) - count($cods)));
    aesfm_aviso('success', $msg);
    return $url;
}

// Previsão, prazo e serviço guardados no frete são para o plugin: não aparecem soltos no item do pedido
add_filter('woocommerce_hidden_order_itemmeta', fn($ocultas) => array_merge((array) $ocultas, ['_aesfm_previsao', '_aesfm_dias', '_aesfm_servico']));

add_action('admin_post_aesfm_avaliacao', function () {
    check_admin_referer('aesfm_avaliacao');
    if (!current_user_can('manage_woocommerce')) wp_die(esc_html__('You do not have permission to do this.', 'ae-shipping-for-mandae-and-woocommerce'), 403);
    update_user_meta(get_current_user_id(), 'aesfm_avaliacao_off', 1);
    wp_safe_redirect(wp_get_referer() ?: aesfm_url_config());
    exit;
});

