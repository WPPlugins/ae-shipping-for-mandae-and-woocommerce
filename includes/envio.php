<?php
/**
 * Envio do pedido para a Mandaê (API v2 add-parcel), etiqueta em PDF (v1/labels) e gatilhos.
 *
 * - O código de rastreio é da loja: prefixo da conta + número do pedido. Ele já existe antes da coleta.
 * - Sai sozinho conforme a configuração: ao entrar num status (padrão: Processando), quando a NF-e é
 *   autorizada na Omie (plugin AE Omie) ou só pelo botão. Só pedidos com frete Mandaê saem sozinhos.
 * - Falha de rede ou da Mandaê: nova tentativa na fila (5 min, 30 min, 2 h, 6 h). Dado faltando
 *   (CPF, número, bairro...): para, anota no pedido e avisa a equipe, porque repetir não resolve.
 * - A API não cancela envio: pedido cancelado depois de enviado gera aviso para cancelar no app da Mandaê.
 */
defined('ABSPATH') || exit;

const AESFM_ESPERAS = [5 * MINUTE_IN_SECONDS, 30 * MINUTE_IN_SECONDS, 2 * HOUR_IN_SECONDS, 6 * HOUR_IN_SECONDS];
const AESFM_FORA = ['cancelled', 'refunded', 'failed', 'pending', 'checkout-draft'];

/**
 * Quando o pedido sai sozinho: 'status' | 'omie_nf' (quando a NF-e sai, de qualquer fonte: includes/nota.php) | 'manual'.
 * O id 'omie_nf' ficou do tempo em que só a Omie era lida. Sem nenhuma fonte de nota, vira "status".
 */
function aesfm_modo(): string {
    $m = (string) aesfm_cfg('envio_auto');
    if ($m === 'omie_nf' && aesfm_fonte_nf() === '') return 'status';
    return in_array($m, ['status', 'omie_nf', 'manual'], true) ? $m : 'status';
}

function aesfm_codigo(WC_Order $o): string {
    $c = strtoupper((string) aesfm_cfg('prefixo')) . str_pad((string) $o->get_id(), 8, '0', STR_PAD_LEFT);
    return (string) apply_filters('aesfm_codigo_rastreio', $c, $o);
}
/** Serviço da Mandaê escolhido no checkout. */
function aesfm_servico(WC_Order $o): string {
    $sh = aesfm_linha_frete($o);
    if ($sh && isset(aesfm_servicos()[$s = (string) $sh->get_meta('_aesfm_servico')])) return $s;
    if ($sh) {
        $c = get_option('woocommerce_aesfm_' . (int) $sh->get_instance_id() . '_settings', []);
        if (is_array($c) && isset(aesfm_servicos()[$c['servico'] ?? ''])) return (string) $c['servico'];
    }
    return (string) apply_filters('aesfm_servico_padrao', 'Econômico', $o);
}
/** Estado do envio gravado no pedido: ['codigo','id','quando','ambiente','servico','nf'] ou []. */
function aesfm_envio(WC_Order $o): array {
    $e = $o->get_meta('_aesfm_envio');
    return is_array($e) ? $e : [];
}
/**
 * Corpo do add-parcel. Retorna ['corpo' => array, 'falta' => string[]].
 * Destinatário: nome, CPF/CNPJ, e-mail e endereço completo (campos dos plugins brasileiros: _billing_cpf, _billing_cnpj,
 * _shipping_number, _shipping_neighborhood). Outro formato de cadastro: filtro aesfm_destinatario.
 */
function aesfm_montar(WC_Order $o): array {
    $falta = [];
    $end = [];
    foreach (['first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode'] as $k) {
        $end[$k] = trim((string) $o->{'get_shipping_' . $k}()) ?: trim((string) $o->{'get_billing_' . $k}());
    }
    $dest = [
        'documento' => aesfm_doc_limpo(aesfm_campo_br($o, 'documento')),
        'nome' => trim($end['first_name'] . ' ' . $end['last_name']),
        'empresa' => $end['company'],
        'email' => (string) $o->get_billing_email(),
        'telefone' => (string) ($o->get_shipping_phone() ?: $o->get_billing_phone()),
        'cep' => aesfm_cep($end['postcode']),
        'rua' => $end['address_1'],
        'numero' => aesfm_campo_br($o, 'numero'),
        'complemento' => $end['address_2'],
        'bairro' => aesfm_campo_br($o, 'bairro'),
        'cidade' => $end['city'],
        'uf' => strtoupper($end['state']),
    ];
    // Sem campo de número no checkout: o cliente costuma digitar junto com a rua
    if ($dest['numero'] === '') [$dest['rua'], $dest['numero']] = aesfm_separar_numero($dest['rua']);
    $dest = (array) apply_filters('aesfm_destinatario', $dest, $o);
    $pj = strlen($dest['documento']) === 14;
    if (!in_array(strlen($dest['documento']), [11, 14], true)) $falta[] = __('CPF or CNPJ', 'ae-shipping-for-mandae-and-woocommerce');
    $nome = $pj && $dest['empresa'] !== '' ? $dest['empresa'] : $dest['nome'];
    if ($nome === '') $falta[] = __('recipient name', 'ae-shipping-for-mandae-and-woocommerce');
    if ($dest['cep'] === '') $falta[] = __('postcode', 'ae-shipping-for-mandae-and-woocommerce');
    if ($dest['rua'] === '') $falta[] = __('street', 'ae-shipping-for-mandae-and-woocommerce');
    if ($dest['bairro'] === '') $falta[] = __('neighbourhood', 'ae-shipping-for-mandae-and-woocommerce');
    if ($dest['cidade'] === '') $falta[] = __('city', 'ae-shipping-for-mandae-and-woocommerce');
    if (strlen($dest['uf']) !== 2) $falta[] = __('state', 'ae-shipping-for-mandae-and-woocommerce');
    if (!is_email($dest['email'])) $falta[] = __('email', 'ae-shipping-for-mandae-and-woocommerce');

    $tel = (string) preg_replace('/\D/', '', $dest['telefone']);
    $tel = (string) preg_replace('/^55(?=\d{10,11}$)/', '', $tel);

    $skus = []; $peso = 0.0; $valor = 0.0;
    foreach ($o->get_items() as $it) {
        $p = $it->get_product();
        if (!$p || !$p->needs_shipping()) continue;
        $q = max(1, (int) $it->get_quantity());
        $med = aesfm_medidas($p);
        $peso += (float) ($med['weight'] ?? wc_get_weight((float) $p->get_weight(), 'kg')) * $q;
        $valor += (float) $it->get_total();
        $sku = ['skuId' => (string) ($p->get_sku() ?: $p->get_id()), 'description' => mb_substr($it->get_name(), 0, 120), 'price' => round((float) $it->get_total() / $q, 2), 'quantity' => $q];
        $ean = method_exists($p, 'get_global_unique_id') ? (string) $p->get_global_unique_id() : '';
        if ($ean !== '') $sku['ean'] = $ean;
        $skus[] = $sku;
    }
    if (!$skus) $falta[] = __('product that needs shipping', 'ae-shipping-for-mandae-and-woocommerce');
    $peso += max(0, (float) aesfm_cfg('peso_embalagem'));

    $item = [
        'trackingId' => aesfm_codigo($o),
        'partnerItemId' => (string) $o->get_order_number(),
        'recipient' => array_filter([
            'fullName' => mb_substr($nome, 0, 100),
            'document' => $dest['documento'],
            'email' => mb_substr($dest['email'], 0, 100),
            'phone' => strlen($tel) >= 10 ? substr($tel, 0, 14) : '',
            'address' => array_filter([
                'postalCode' => $dest['cep'], 'street' => $dest['rua'], 'number' => mb_substr($dest['numero'] !== '' ? $dest['numero'] : 'S/N', 0, 10),
                'addressLine2' => $dest['complemento'], 'neighborhood' => $dest['bairro'], 'city' => $dest['cidade'], 'state' => $dest['uf'], 'country' => 'BR',
            ], 'strlen'),
        ], fn($v) => $v !== '' && $v !== []),
        'shippingService' => aesfm_servico($o),
        // A Mandaê mede na coleta; sem caixa definida vai só o peso (a doc pede medidas zeradas quando não há)
        'dimensions' => ['height' => 0, 'width' => 0, 'length' => 0, 'weight' => round($peso, 3)],
        'skus' => $skus,
        'channel' => (string) aesfm_cfg('canal') ?: 'ecommerce',
        'store' => mb_substr((string) aesfm_cfg('loja_nome') ?: wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES), 0, 60),
        'totalFreight' => round((float) $o->get_shipping_total(), 2),
    ];
    if (aesfm_cfg('seguro') && $valor > 0) $item['valueAddedServices'] = [['name' => 'ValorDeclarado', 'value' => round($valor, 2)]];
    if (aesfm_cfg('enviar_nf') && ($nf = aesfm_nota($o)) && $nf['chave'] !== '') {
        $item['invoice'] = ['id' => $nf['numero'], 'key' => $nf['chave'], 'type' => 'NFe'];
        $item['totalValue'] = round((float) $o->get_total(), 2);
    }
    $corpo = ['customerId' => (string) aesfm_cfg('customer_id'), 'items' => [$item]];
    if (($obs = trim((string) aesfm_cfg('observacao'))) !== '') $corpo['observation'] = mb_substr($obs, 0, 255);
    return ['corpo' => (array) apply_filters('aesfm_corpo_envio', $corpo, $o), 'falta' => $falta];
}

/**
 * Envia o pedido. $manual = clique no painel (aceita frete que não é Mandaê e tenta na hora, sem fila).
 * Retorna ['ok' => bool, 'msg' => string].
 */
function aesfm_enviar(WC_Order $o, bool $manual = false): array {
    if ($e = aesfm_envio($o)) {
        /* translators: %s: tracking code */
        return ['ok' => true, 'msg' => sprintf(__('Order already sent to Mandaê (%s).', 'ae-shipping-for-mandae-and-woocommerce'), $e['codigo'])];
    }
    if (!aesfm_site_liberado()) return ['ok' => false, 'msg' => aesfm_msg_site()];
    if (!aesfm_pronta_envio()) return ['ok' => false, 'msg' => __('Mandaê is not set up to send orders: token, customer ID or tracking prefix missing.', 'ae-shipping-for-mandae-and-woocommerce')];
    if ($o->has_status(AESFM_FORA)) return ['ok' => false, 'msg' => __('Order not paid or cancelled: it does not go to Mandaê.', 'ae-shipping-for-mandae-and-woocommerce')];
    if (!$manual && !aesfm_eh_mandae($o)) return ['ok' => false, 'msg' => __('The shipping method of the order is not Mandaê.', 'ae-shipping-for-mandae-and-woocommerce')];

    // Trava contra envio em dobro (pagamento, NF e rotina chegando juntos)
    $trava = 'envio_' . $o->get_id();
    if (!aesfm_travar($trava)) return ['ok' => false, 'msg' => __('This order is already being sent.', 'ae-shipping-for-mandae-and-woocommerce')];
    try {
        $o = wc_get_order($o->get_id()); // relê: outro processo pode ter enviado
        if ($e = aesfm_envio($o)) {
            /* translators: %s: tracking code */
            return ['ok' => true, 'msg' => sprintf(__('Order already sent to Mandaê (%s).', 'ae-shipping-for-mandae-and-woocommerce'), $e['codigo'])];
        }
        $m = aesfm_montar($o);
        if ($m['falta']) {
            /* translators: %s: missing fields */
            return aesfm_falhou($o, sprintf(__('Data missing to send to Mandaê: %s. Fix it in the order and click "Send to Mandaê".', 'ae-shipping-for-mandae-and-woocommerce'), implode(', ', $m['falta'])), false);
        }
        $r = aesfm_req('v2/orders/add-parcel', $m['corpo'], 30, '#' . $o->get_order_number());
        $item = $m['corpo']['items'][0];
        $codigo = (string) $item['trackingId'];
        // Tentativa anterior pode ter chegado lá mesmo com erro de rede: código repetido = já está na Mandaê
        $dup = $r['code'] >= 400 && $r['code'] < 500 && preg_match('/duplic|j[aá] (existe|cadastrad)|already/i', $r['erro']);
        if (($r['code'] >= 200 && $r['code'] < 300) || $dup) {
            $o->update_meta_data('_aesfm_envio', ['codigo' => $codigo, 'id' => (string) ($r['body']['id'] ?? ''), 'quando' => current_time('mysql'), 'ambiente' => aesfm_ambiente(), 'servico' => (string) $item['shippingService'], 'nf' => isset($item['invoice'])]);
            aesfm_contar_uso();
            $o->update_meta_data('_aesfm_codigo', $codigo);
            $o->delete_meta_data('_aesfm_erro');
            $o->delete_meta_data('_aesfm_tentativas');
            $o->delete_meta_data('_aesfm_manual');
            aesfm_rastreio_iniciar($o, $codigo);
            /* translators: 1: Mandaê service, 2: tracking code */
            $o->add_order_note(sprintf(__('Sent to Mandaê (%1$s). Tracking code: %2$s. Print the label in the "Mandaê" box of the order.', 'ae-shipping-for-mandae-and-woocommerce'), $item['shippingService'], $codigo));
            $o->save();
            do_action('aesfm_pedido_cadastrado', $o, $codigo);
            aesfm_preparar($o);
            /* translators: %s: tracking code */
            return ['ok' => true, 'msg' => sprintf(__('Order sent to Mandaê. Tracking code: %s.', 'ae-shipping-for-mandae-and-woocommerce'), $codigo)];
        }
        return aesfm_falhou($o, $r['erro'], aesfm_temporario($r['code']) && !$manual);
    } finally {
        aesfm_destravar($trava);
    }
}
function aesfm_msg_site(): string {
    /* translators: 1: site address where production was set up, 2: current site address */
    return sprintf(__('Sending is paused: Mandaê production was set up on %1$s and this site is %2$s (copied database?). If this is the real store, open the Mandaê settings and save them to confirm.', 'ae-shipping-for-mandae-and-woocommerce'), (string) get_option('aesfm_site_producao'), aesfm_site_atual());
}

/** Falha temporária: agenda nova tentativa. Definitiva: anota no pedido e avisa a equipe uma vez. */
function aesfm_falhou(WC_Order $o, string $erro, bool $temporario): array {
    $n = (int) $o->get_meta('_aesfm_tentativas');
    if ($temporario && $n < count(AESFM_ESPERAS) && function_exists('as_schedule_single_action')) {
        $o->update_meta_data('_aesfm_tentativas', $n + 1);
        $o->save();
        as_schedule_single_action(time() + AESFM_ESPERAS[$n], 'aesfm_enviar_fila', [$o->get_id(), (int) $o->get_meta('_aesfm_manual')], AESFM_GRUPO);
        /* translators: %s: time until the next attempt */
        return ['ok' => false, 'msg' => $erro . ' ' . sprintf(__('New automatic attempt in %s.', 'ae-shipping-for-mandae-and-woocommerce'), human_time_diff(time(), time() + AESFM_ESPERAS[$n]))];
    }
    $repetido = $o->get_meta('_aesfm_erro') === $erro;
    $o->update_meta_data('_aesfm_erro', $erro);
    $o->delete_meta_data('_aesfm_tentativas');
    if (!$repetido) $o->add_order_note('Mandaê: ' . $erro);
    $o->save();
    if (!$repetido) aesfm_avisar($o, __('Order did not go to Mandaê', 'ae-shipping-for-mandae-and-woocommerce'), $erro);
    return ['ok' => false, 'msg' => $erro];
}

/* ================================================================ Gatilhos */

/** Põe o pedido na fila. $manual = pedido da equipe (ação em massa): vale também para frete que não é Mandaê. */
function aesfm_enfileirar(int $id, int $daqui = 0, bool $manual = false): void {
    if (!function_exists('as_schedule_single_action')) return;
    if (as_has_scheduled_action('aesfm_enviar_fila', [$id], AESFM_GRUPO) || as_has_scheduled_action('aesfm_enviar_fila', [$id, 0], AESFM_GRUPO) || as_has_scheduled_action('aesfm_enviar_fila', [$id, 1], AESFM_GRUPO)) return;
    as_schedule_single_action(time() + $daqui, 'aesfm_enviar_fila', [$id, (int) $manual], AESFM_GRUPO);
}
add_action('aesfm_enviar_fila', function ($id, $manual = 0) {
    $o = wc_get_order((int) $id);
    if (!$o || aesfm_envio($o)) return;
    if ($manual) { $o->update_meta_data('_aesfm_manual', 1); $o->save_meta_data(); }
    $r = aesfm_enviar($o, (bool) $manual);
    // Fila pedida pela equipe que não andou por regra (não pago, site copiado...): fica anotado no pedido
    if ($manual && !$r['ok'] && !$o->get_meta('_aesfm_tentativas') && !$o->get_meta('_aesfm_erro')) $o->add_order_note('Mandaê: ' . $r['msg']);
}, 10, 2);

/** Pronto para sair sozinho? */
function aesfm_elegivel(WC_Order $o): bool {
    $modo = aesfm_modo();
    $ok = $modo !== 'manual' && aesfm_pronta_envio() && !aesfm_envio($o) && !$o->get_meta('_aesfm_erro') && aesfm_eh_mandae($o) && !$o->has_status(AESFM_FORA);
    if ($ok && $modo === 'status') $ok = $o->has_status(aesfm_status_enviar());
    if ($ok && $modo === 'omie_nf') $ok = aesfm_nota($o)['chave'] !== '';
    return (bool) apply_filters('aesfm_elegivel', $ok, $o, $modo);
}
add_action('woocommerce_order_status_changed', function ($id, $de, $para) {
    if (in_array($para, aesfm_status_enviar(), true) && ($o = wc_get_order($id)) && aesfm_elegivel($o)) aesfm_enfileirar((int) $id, 30);
}, 20, 3);

/**
 * Status "cadastrado na Mandaê" (ex.: Em preparação). Com "aguardar a Omie", só quando o pedido também já está
 * na Omie (vale nas duas ordens: Mandaê antes ou depois da Omie).
 */
function aesfm_preparar(WC_Order $o): void {
    if (!aesfm_envio($o) || aesfm_status_cfg('status_cadastrado') === '') return;
    $omie = aesfm_cfg('aguardar_omie') && aesfm_omie_ativa();
    if ($omie && !in_array($o->get_meta('_omie_status'), ['integrado', 'faturado'], true) && !$o->get_meta('_omie_pedido')) return;
    aesfm_avancar($o, 'cadastrado', $omie ? __('Order in Omie and in Mandaê: being prepared for pickup.', 'ae-shipping-for-mandae-and-woocommerce') : __('Order registered in Mandaê: being prepared for pickup.', 'ae-shipping-for-mandae-and-woocommerce'));
}
add_action('ae_omie_pedido_integrado', function ($o) { if ($o instanceof WC_Order && ($x = wc_get_order($o->get_id()))) aesfm_preparar($x); }, 30);

// Rotina de segurança: pega o que escapou dos gatilhos (ex.: pedido pago antes de configurar a Mandaê)
// Confere a agenda no máximo uma vez por hora: a consulta ao Action Scheduler custava em toda visita
add_action('init', function () {
    if (!function_exists('as_next_scheduled_action') || get_transient('aesfm_agenda_envio')) return;
    if (!as_next_scheduled_action('aesfm_rotina_envio', [], AESFM_GRUPO)) as_schedule_recurring_action(time() + 600, HOUR_IN_SECONDS, 'aesfm_rotina_envio', [], AESFM_GRUPO);
    set_transient('aesfm_agenda_envio', 1, HOUR_IN_SECONDS);
});
add_action('aesfm_rotina_envio', function () {
    if (aesfm_modo() === 'manual' || !aesfm_pronta_envio()) return;
    $status = aesfm_modo() === 'status' ? aesfm_status_enviar() : array_diff(array_map(fn($s) => substr($s, 3), array_keys(wc_get_order_statuses())), AESFM_FORA, ['completed']);
    $q = ['status' => array_values($status), 'limit' => 50, 'date_created' => '>' . (time() - 15 * DAY_IN_SECONDS),
        'meta_query' => [['key' => '_aesfm_envio', 'compare' => 'NOT EXISTS'], ['key' => '_aesfm_erro', 'compare' => 'NOT EXISTS']]]; // phpcs:ignore WordPress.DB.SlowDBQuery -- rotina de hora em hora, 50 pedidos
    foreach (wc_get_orders($q) as $o) if (aesfm_elegivel($o)) aesfm_enfileirar($o->get_id());
});

// Cancelado depois de enviado: a API não cancela, a equipe precisa cancelar no app
add_action('woocommerce_order_status_changed', function ($id, $de, $para) {
    if (!in_array($para, ['cancelled', 'refunded'], true) || !($o = wc_get_order($id)) || !($e = aesfm_envio($o))) return;
    $txt = $para === 'cancelled'
        /* translators: %s: tracking code */
        ? sprintf(__('The order was cancelled after being sent to Mandaê (%s). If it has not been collected yet, cancel the parcel in the Mandaê app; if it has, ask for the return.', 'ae-shipping-for-mandae-and-woocommerce'), $e['codigo'])
        /* translators: %s: tracking code */
        : sprintf(__('The order was refunded after being sent to Mandaê (%s). If it has not been collected yet, cancel the parcel in the Mandaê app; if it has, ask for the return.', 'ae-shipping-for-mandae-and-woocommerce'), $e['codigo']);
    $o->add_order_note('Mandaê: ' . $txt);
    aesfm_avisar($o, __('Cancel the parcel in Mandaê', 'ae-shipping-for-mandae-and-woocommerce'), $txt);
}, 10, 3);

/* ================================================================ Etiqueta (PDF) */

/** PDF com as etiquetas dos códigos. O link da Mandaê vale 1 hora. */
function aesfm_etiquetas(array $codigos): array {
    $codigos = array_values(array_unique(array_filter(array_map('strval', $codigos))));
    if (!$codigos) return ['ok' => false, 'url' => '', 'erro' => __('No order of the selection was sent to Mandaê.', 'ae-shipping-for-mandae-and-woocommerce')];
    $r = aesfm_req('v1/labels', ['codigos' => $codigos], 45, 'etiquetas');
    $url = (string) ($r['body']['url'] ?? '');
    if ($r['erro'] || !preg_match('#^https://#i', $url)) return ['ok' => false, 'url' => '', 'erro' => $r['erro'] ?: __('Mandaê did not return the label link.', 'ae-shipping-for-mandae-and-woocommerce')];
    if (!aesfm_host_etiqueta($url)) {
        aesfm_log('etiqueta', 'erro', 'Host fora da lista: ' . wp_parse_url($url, PHP_URL_HOST));
        return ['ok' => false, 'url' => '', 'erro' => __('Mandaê returned a label link from an unexpected address.', 'ae-shipping-for-mandae-and-woocommerce')];
    }
    return ['ok' => true, 'url' => $url, 'erro' => ''];
}

/** O PDF da etiqueta só abre se vier da Mandaê ou do armazenamento dela (filtro aesfm_hosts_etiqueta). */
function aesfm_host_etiqueta(string $url): bool {
    $host = strtolower((string) wp_parse_url($url, PHP_URL_HOST));
    if ($host === '') return false;
    // Não carrega nada daqui: só confere o host do link que a API da Mandaê devolve (o PDF fica no S3 deles)
    foreach ((array) apply_filters('aesfm_hosts_etiqueta', ['mandae.com.br', 'amazonaws.com']) as $base) { // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent
        $base = strtolower((string) $base);
        if ($host === $base || str_ends_with($host, '.' . $base)) return true;
    }
    return false;
}
