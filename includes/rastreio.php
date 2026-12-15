<?php
/**
 * Rastreio da Mandaê: webhook (na hora) e consulta periódica (v3/trackings) como garantia.
 *
 * Cada ocorrência da Mandaê (código em "id" do evento) vira uma situação: aguardando coleta, postado,
 * em trânsito, saiu para entrega, entregue, ocorrência, em devolução ou devolvido.
 * O que acontece em cada situação (status do pedido, e-mail ao cliente, alerta à equipe, o que o cliente vê)
 * vem da tabela de situações nas configurações. O e-mail "pedido enviado" sai uma vez, quando a encomenda deixa a loja.
 * Ganchos: aesfm_rastreio_atualizado, aesfm_pedido_enviado, aesfm_pedido_entregue, aesfm_ocorrencia.
 */
defined('ABSPATH') || exit;

/** Ocorrências da Mandaê agrupadas por situação (filtro aesfm_mapa_ocorrencias para ajustar). */
function aesfm_mapa(): array {
    return (array) apply_filters('aesfm_mapa_ocorrencias', [
        'aguardando' => [109, 128], // cadastro recebido pela API, ainda não coletado
        'postado' => [0, 101, 110, 158],
        'transito' => [19, 33, 52, 118, 119, 120, 121, 122, 123, 124, 131, 145, 146, 160, 162],
        'saiu' => [31],
        'entregue' => [1],
        'devolucao' => [4, 9, 11, 66, 88, 106, 112, 114, 116, 117, 136, 140, 141, 156, 157],
        'devolvido' => [139, 142, 143],
        'problema' => [6, 13, 21, 29, 30, 41, 42, 46, 47, 58, 64, 74, 75, 77, 78, 79, 80, 81, 102, 103, 104, 105, 107, 108, 111, 113, 115, 125, 126, 127,
            129, 130, 132, 134, 135, 137, 138, 144, 147, 148, 149, 150, 151, 152, 154, 155, 159, 161, 163, 164, 165, 167, 168, 169, 170, 171,
            166, 172, 173, 174, 176, 177],
    ]);
}
function aesfm_situacoes(): array {
    return [
        'aguardando' => __('Waiting for pickup', 'ae-shipping-for-mandae-and-woocommerce'), 'postado' => __('Shipped', 'ae-shipping-for-mandae-and-woocommerce'),
        'transito' => __('In transit', 'ae-shipping-for-mandae-and-woocommerce'), 'saiu' => __('Out for delivery', 'ae-shipping-for-mandae-and-woocommerce'),
        'entregue' => __('Delivered', 'ae-shipping-for-mandae-and-woocommerce'), 'problema' => __('Delivery issue', 'ae-shipping-for-mandae-and-woocommerce'),
        'devolucao' => __('Being returned', 'ae-shipping-for-mandae-and-woocommerce'), 'devolvido' => __('Returned to the store', 'ae-shipping-for-mandae-and-woocommerce'),
    ];
}
function aesfm_situacao(?int $cod, string $desc = ''): string {
    if ($cod === null) return preg_match('/entregue|delivered/i', $desc) ? 'entregue' : 'transito'; // "Enviado", "Expedido": já saiu
    foreach (aesfm_mapa() as $sit => $cods) if (in_array($cod, $cods, true)) return $sit;
    return 'transito';
}
/** A encomenda já saiu da loja (postagem, ou pulou direto para trânsito / saiu para entrega / entregue). */
function aesfm_saiu(string $sit): bool { return in_array($sit, ['postado', 'transito', 'saiu', 'entregue'], true); }

/** Link público de rastreio do código. */
function aesfm_link(string $codigo): string {
    $m = (string) aesfm_cfg('link_rastreio');
    $url = str_contains($m, '{codigo}') ? str_replace('{codigo}', rawurlencode($codigo), $m) : '';
    return (string) apply_filters('aesfm_link_rastreio', $url, $codigo);
}

/* ================================================================ Dados do rastreio no pedido */

/**
 * ['codigo','situacao','desc','eventos','atualizado','entregue','erro','transportadora','codigo_transportadora'] ou [].
 * Cada evento: ['data' (Y-m-d H:i:s, fuso do site), 'cod', 'desc' (nome da Mandaê), 'detalhe' (descrição da Mandaê), 'local'],
 * ou ['chave' => 'cadastrado'|'expedido'] nos eventos que o plugin cria. Texto amigável: aesfm_evento().
 */
function aesfm_rastreio(WC_Order $o): array {
    $r = $o->get_meta('_aesfm_rastreio');
    return is_array($r) && !empty($r['codigo']) ? $r : [];
}
function aesfm_rastreio_iniciar(WC_Order $o, string $codigo): void {
    $o->update_meta_data('_aesfm_rastreio', ['codigo' => $codigo, 'situacao' => 'aguardando', 'desc' => '', 'atualizado' => 0, 'entregue' => '', 'erro' => '',
        'eventos' => [['data' => current_time('Y-m-d H:i:s'), 'chave' => 'cadastrado', 'cod' => null, 'desc' => '', 'detalhe' => '', 'local' => '']]]);
    $o->update_meta_data('_aesfm_rastreio_ativo', '1');
}

/**
 * Eventos da Mandaê (consulta e webhook têm o mesmo formato: id, date, timestamp, name, description).
 * O código da ocorrência vem em "id". "date" é horário de Brasília sem fuso; "timestamp" só vale com fuso
 * explícito (no exemplo da documentação ele vem sem fuso e diferente de "date").
 */
function aesfm_ler_eventos(array $j): array {
    $ev = [];
    $br = new DateTimeZone('America/Sao_Paulo');
    foreach ((array) ($j['events'] ?? []) as $e) {
        if (!is_array($e)) continue;
        $cod = null;
        foreach (['id', 'code', 'status'] as $k) if (isset($e[$k]) && is_numeric($e[$k])) { $cod = (int) $e[$k]; break; }
        $ts = 0;
        $st = (string) ($e['timestamp'] ?? '');
        if ($st !== '' && preg_match('/(Z|[+-]\d{2}:?\d{2})$/', $st)) $ts = (int) strtotime($st);
        if (!$ts && ($dt = (string) ($e['date'] ?? ($e['createdAt'] ?? ''))) !== '') {
            if (is_numeric($dt)) $ts = (int) ((float) $dt > 9999999999 ? (float) $dt / 1000 : $dt);
            else { try { $ts = (new DateTimeImmutable($dt, $br))->getTimestamp(); } catch (Exception $x) { $ts = 0; } }
        }
        $ev[] = ['ts' => $ts, 'cod' => $cod, 'desc' => trim((string) ($e['name'] ?? ($e['message'] ?? ''))), 'detalhe' => trim((string) ($e['description'] ?? '')),
            'local' => trim((string) ($e['location'] ?? ($e['city'] ?? '')))];
    }
    return $ev;
}
/** Consulta a Mandaê: ['ok', 'eventos', 'erro']. Código ainda não coletado responde 404 (sem eventos). */
function aesfm_consultar(string $codigo): array {
    $r = aesfm_req('v3/trackings/' . rawurlencode($codigo), null, 15);
    if ($r['code'] === 404) return ['ok' => true, 'eventos' => [], 'erro' => ''];
    if ($r['code'] !== 200) return ['ok' => false, 'eventos' => [], 'erro' => $r['erro']];
    return ['ok' => true, 'eventos' => aesfm_ler_eventos($r['body']), 'erro' => '', 'extra' => array_intersect_key((array) $r['body'], ['carrierName' => 1, 'carrierCode' => 1])];
}

/**
 * Junta eventos novos ao histórico do pedido (webhook manda só o evento novo; a consulta manda todos) e faz o
 * que a mudança pede (nota, status, e-mail, aviso). $extra: dados do envio vindos da Mandaê (transportadora).
 */
function aesfm_aplicar(WC_Order $o, array $res, array $extra = []): array {
    $r = aesfm_rastreio($o);
    if (!$r) return [];
    $antes = $r;
    $r['atualizado'] = time();
    if (!$res['ok']) {
        $r['erro'] = (string) $res['erro'];
        $o->update_meta_data('_aesfm_rastreio', $r);
        $o->save();
        return $r;
    }
    $r['erro'] = '';
    foreach (['carrierName' => 'transportadora', 'carrierCode' => 'codigo_transportadora'] as $de => $para) if (!empty($extra[$de])) $r[$para] = sanitize_text_field((string) $extra[$de]);
    if ($res['eventos']) {
        $todos = [];
        $tz = wp_timezone();
        foreach ((array) $r['eventos'] as $x) {
            $x['ts'] = 0;
            if (!empty($x['data'])) { try { $x['ts'] = (new DateTimeImmutable((string) $x['data'], $tz))->getTimestamp(); } catch (Exception $e) { $x['ts'] = 0; } }
            $todos[aesfm_chave_evento($x)] = $x;
        }
        foreach ((array) $res['eventos'] as $x) $todos[aesfm_chave_evento($x)] = $x; // o da Mandaê vale mais (pode trazer descrição nova)
        $eventos = array_values($todos);
        usort($eventos, fn($a, $b) => $b['ts'] <=> $a['ts']); // mais recente primeiro
        $eventos = array_slice($eventos, 0, 100);
        $r['eventos'] = array_map(fn($x) => array_filter(['data' => $x['ts'] ? wp_date('Y-m-d H:i:s', $x['ts']) : '', 'cod' => $x['cod'] ?? null, 'desc' => (string) ($x['desc'] ?? ''),
            'detalhe' => (string) ($x['detalhe'] ?? ''), 'local' => (string) ($x['local'] ?? ''), 'chave' => $x['chave'] ?? null], fn($v, $k) => $k !== 'chave' || $v !== null, ARRAY_FILTER_USE_BOTH), $eventos);
        // A situação vem do evento mais recente da Mandaê (os criados pelo plugin não mudam a situação)
        foreach ($eventos as $ult) {
            if (isset($ult['chave'])) continue;
            $r['situacao'] = aesfm_situacao($ult['cod'], $ult['desc']);
            $r['desc'] = aesfm_evento(['cod' => $ult['cod'], 'desc' => $ult['desc'], 'detalhe' => $ult['detalhe'] ?? ''])['titulo'];
            if ($r['situacao'] === 'entregue' && !$r['entregue']) $r['entregue'] = $ult['ts'] ? wp_date('Y-m-d H:i', $ult['ts']) : current_time('Y-m-d H:i');
            break;
        }
    }
    return aesfm_gravar($o, $r, $antes);
}
/** Mesmo evento visto pelo webhook e pela consulta: mesmo minuto + mesmo código (ou nome). */
function aesfm_chave_evento(array $x): string {
    return ($x['ts'] ? wp_date('Y-m-d H:i', $x['ts']) : '') . '|' . ($x['chave'] ?? ($x['cod'] ?? mb_strtolower((string) ($x['desc'] ?? ''))));
}

/** Chave do evento mais recente vindo da Mandaê ('' se ainda não há). */
function aesfm_ultimo_real(array $r): string {
    foreach ((array) ($r['eventos'] ?? []) as $ev) if (!isset($ev['chave'])) return ($ev['data'] ?? '') . '|' . ($ev['cod'] ?? '') . '|' . ($ev['desc'] ?? '');
    return '';
}

/**
 * Grava o rastreio e reage conforme a tabela de situações (status do pedido, e-mail ao cliente, alerta à equipe).
 * Reage quando a situação muda e também a cada nova ocorrência (ex.: "ninguém no endereço" e depois "local fechado").
 */
function aesfm_gravar(WC_Order $o, array $r, array $antes): array {
    $nomes = aesfm_situacoes();
    $sit = $r['situacao'];
    $mudou = $sit !== ($antes['situacao'] ?? '');
    $nova_ocorrencia = !$mudou && $sit === 'problema' && aesfm_ultimo_real($r) !== aesfm_ultimo_real($antes);
    if ($mudou || $nova_ocorrencia) $o->add_order_note(sprintf('Mandaê (%s): %s%s', $r['codigo'], $nomes[$sit] ?? $sit, $r['desc'] ? ' · ' . $r['desc'] : ''));
    $o->update_meta_data('_aesfm_rastreio', $r);
    in_array($sit, ['entregue', 'devolvido'], true) ? $o->delete_meta_data('_aesfm_rastreio_ativo') : $o->update_meta_data('_aesfm_rastreio_ativo', '1');
    $o->save();
    do_action('aesfm_rastreio_atualizado', $o, $r, $antes);
    if (!$mudou && !$nova_ocorrencia) return $r;

    if ($mudou && aesfm_saiu($sit)) aesfm_pedido_enviado($o, $r);
    // Depois de uma ocorrência com status próprio, a entrega voltou a andar: o pedido volta para "enviado"
    /* translators: 1: tracking code, 2: Mandaê description */
    if ($mudou && in_array($sit, ['postado', 'transito'], true) && in_array($antes['situacao'] ?? '', AESFM_LATERAIS, true)) aesfm_avancar($o, 'enviado', sprintf(__('Delivery moving again with Mandaê (%1$s)%2$s.', 'ae-shipping-for-mandae-and-woocommerce'), $r['codigo'], $r['desc'] ? ': ' . $r['desc'] : ''));
    /* translators: 1: tracking code, 2: Mandaê description */
    if ($mudou && $sit === 'saiu') aesfm_avancar($o, 'saiu', sprintf(__('Out for delivery with Mandaê (%1$s)%2$s.', 'ae-shipping-for-mandae-and-woocommerce'), $r['codigo'], $r['desc'] ? ': ' . $r['desc'] : ''));
    if ($mudou && $sit === 'entregue') {
        $quando = $r['entregue'] ? date_i18n(get_option('date_format') . ' H:i', (int) strtotime($r['entregue'])) : '';
        /* translators: %s: delivery date */
        aesfm_avancar($o, 'entregue', $quando ? sprintf(__('Delivered by Mandaê on %s (automatic tracking).', 'ae-shipping-for-mandae-and-woocommerce'), $quando) : __('Delivered by Mandaê (automatic tracking).', 'ae-shipping-for-mandae-and-woocommerce'));
        do_action('aesfm_pedido_entregue', $o, $r);
    }
    if (in_array($sit, AESFM_LATERAIS, true)) {
        /* translators: 1: situation, 2: Mandaê description */
        if ($mudou) aesfm_avancar($o, $sit, sprintf(__('Mandaê: %1$s%2$s.', 'ae-shipping-for-mandae-and-woocommerce'), $nomes[$sit], $r['desc'] ? ' · ' . $r['desc'] : ''));
        do_action('aesfm_ocorrencia', $o, $r);
        if (aesfm_cfg('equipe_' . $sit)) {
            $orig = '';
            foreach ((array) $r['eventos'] as $ev) if (!isset($ev['chave'])) { $orig = aesfm_evento((array) $ev)['mandae']; break; }
            /* translators: 1: situation, 2: Mandaê description, 3: tracking code */
            aesfm_avisar($o, $nomes[$sit], sprintf(__("%1\$s: %2\$s\nTracking code: %3\$s\n\nIt is worth talking to the customer and, if needed, to Mandaê.", 'ae-shipping-for-mandae-and-woocommerce'), $nomes[$sit], ($r['desc'] ?: '—') . ($orig !== '' ? ' (' . $orig . ')' : ''), $r['codigo']));
        }
    }
    if (in_array($sit, ['saiu', 'problema', 'devolucao', 'devolvido'], true) && aesfm_cfg('email_' . $sit)) aesfm_email_atualizacao($o, $r);
    return $r;
}

/**
 * E-mail "Atualização da entrega" ao cliente: uma vez por ocorrência (a mesma ocorrência vista pelo webhook e
 * pela consulta não repete). O texto é o amigável do plugin; assunto e cabeçalho em WooCommerce → E-mails.
 */
function aesfm_email_atualizacao(WC_Order $o, array $r): void {
    $chave = $r['situacao'] . '|' . aesfm_ultimo_real($r);
    $ja = (array) $o->get_meta('_aesfm_emails_atualizacao');
    if (in_array($chave, $ja, true) || $o->has_status(['cancelled', 'refunded', 'failed'])) return;
    if (!aesfm_travar('atualizacao_' . $o->get_id(), 120)) return;
    try {
        $x = wc_get_order($o->get_id());
        $ja = $x ? (array) $x->get_meta('_aesfm_emails_atualizacao') : [];
        if (!$x || in_array($chave, $ja, true)) return;
        $ja[] = $chave;
        $o->update_meta_data('_aesfm_emails_atualizacao', array_slice($ja, -30));
        $o->save_meta_data();
    } finally {
        aesfm_destravar('atualizacao_' . $o->get_id());
    }
    do_action('aesfm_email_atualizacao', $o->get_id(), $o);
}

/** Saiu da loja: status "enviado" + e-mail ao cliente, uma vez por pedido. */
function aesfm_pedido_enviado(WC_Order $o, array $r): void {
    if ($o->get_meta('_aesfm_enviado_em') || $o->has_status(['cancelled', 'refunded', 'failed'])) return;
    // Dois webhooks juntos (item processado + rastreio) não mandam o e-mail duas vezes
    if (!aesfm_travar('enviado_' . $o->get_id(), 300)) return;
    try {
        $x = wc_get_order($o->get_id());
        if (!$x || $x->get_meta('_aesfm_enviado_em')) return;
        $o->update_meta_data('_aesfm_enviado_em', current_time('mysql'));
        $o->save();
    } finally {
        aesfm_destravar('enviado_' . $o->get_id());
    }
    /* translators: 1: tracking code, 2: Mandaê description */
    aesfm_avancar($o, 'enviado', sprintf(__('Parcel left with Mandaê (%1$s)%2$s.', 'ae-shipping-for-mandae-and-woocommerce'), $r['codigo'], $r['desc'] ? ': ' . $r['desc'] : ''));
    do_action('aesfm_pedido_enviado', $o, $r);
    if ($r['situacao'] !== 'entregue' && aesfm_cfg('email_enviado')) do_action('aesfm_email_enviado', $o->get_id(), $o); // entregue direto: vale o e-mail de concluído
}

/** Reconsulta pedida pelo webhook: uma por pedido na fila, então avisos repetidos não viram consultas repetidas. */
function aesfm_agendar_consulta(int $id): void {
    if (!function_exists('as_enqueue_async_action')) { aesfm_consulta_webhook($id); return; }
    if (as_has_scheduled_action('aesfm_consulta_webhook', [$id], AESFM_GRUPO)) return;
    as_enqueue_async_action('aesfm_consulta_webhook', [$id], AESFM_GRUPO);
}
add_action('aesfm_consulta_webhook', 'aesfm_consulta_webhook');
function aesfm_consulta_webhook($id): void {
    $o = wc_get_order(absint($id));
    if (!$o || !aesfm_rastreio($o)) return;
    $r = aesfm_atualizar($o);
    $custo = $o->get_meta('_aesfm_custo_aviso');
    if ($custo === '' || $o->get_meta('_aesfm_custo')) return;
    $real = false;
    foreach ((array) ($r['eventos'] ?? []) as $ev) if (!isset($ev['chave'])) { $real = true; break; }
    if (!$real) return; // a Mandaê ainda não mostra a encomenda; o próximo aviso de rastreio confirma
    $o->update_meta_data('_aesfm_custo', (float) $custo);
    $o->delete_meta_data('_aesfm_custo_aviso');
    /* translators: 1: tracking code, 2: price charged by Mandaê, 3: shipping paid by the customer */
    $o->add_order_note(sprintf(__('Mandaê dispatched parcel %1$s. Shipping charged by Mandaê: %2$s (customer paid %3$s).', 'ae-shipping-for-mandae-and-woocommerce'), $r['codigo'], wp_strip_all_tags(wc_price((float) $custo)), wp_strip_all_tags(wc_price((float) $o->get_shipping_total()))));
    $o->save();
}

/** Atualiza um pedido consultando a Mandaê. */
function aesfm_atualizar(WC_Order $o): array {
    $r = aesfm_rastreio($o);
    if (!$r) return [];
    $res = aesfm_consultar($r['codigo']);
    return aesfm_aplicar($o, $res, (array) ($res['extra'] ?? []));
}

/* ================================================================ Rotina */

add_action('init', function () {
    if (!function_exists('as_next_scheduled_action')) return;
    $h = min(24, max(1, (int) aesfm_cfg('intervalo')));
    if ((int) get_transient('aesfm_agenda_rastreio') === $h) return; // mudou o intervalo: confere na hora
    set_transient('aesfm_agenda_rastreio', $h, HOUR_IN_SECONDS);
    $tem = as_next_scheduled_action('aesfm_rotina_rastreio', [], AESFM_GRUPO);
    if ($tem && (int) get_option('aesfm_intervalo_agendado') !== $h) { as_unschedule_all_actions('aesfm_rotina_rastreio', [], AESFM_GRUPO); $tem = false; }
    if (!$tem) {
        as_schedule_recurring_action(time() + 300, $h * HOUR_IN_SECONDS, 'aesfm_rotina_rastreio', [], AESFM_GRUPO);
        update_option('aesfm_intervalo_agendado', $h, false);
    }
});
/** O webhook está chegando (algum aviso da Mandaê nas últimas 48 horas). */
function aesfm_webhook_ativo(): bool {
    $u = (string) get_option('aesfm_ultimo_webhook');
    return $u !== '' && (int) strtotime($u) > (int) current_time('timestamp') - 2 * DAY_IN_SECONDS; // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- comparação com horário local gravado por current_time('mysql')
}

/**
 * Rotina: só consulta a encomenda que está sem notícia há algum tempo. Com o webhook chegando, ele traz cada
 * evento na hora e a rotina vira uma conferência por encomenda a cada 24 horas (pega aviso perdido); sem
 * webhook, consulta no intervalo configurado. Encomenda entregue ou devolvida sai da rotina.
 */
add_action('aesfm_rotina_rastreio', function () {
    if (!aesfm_ativa()) return;
    $dias = max(7, (int) aesfm_cfg('dias_rastreio'));
    $webhook = aesfm_webhook_ativo();
    $janela = $webhook ? DAY_IN_SECONDS : min(24, max(1, (int) aesfm_cfg('intervalo'))) * HOUR_IN_SECONDS - 10 * MINUTE_IN_SECONDS; // folga para a rotina não pular uma volta
    $janela = (int) apply_filters('aesfm_janela_rastreio', $janela, $webhook);
    // Só os ids (leve, sem limite fixo: loja grande não deixa encomenda antiga sem conferir); os pedidos carregam um a um
    $ids = wc_get_orders(['limit' => -1, 'return' => 'ids', 'orderby' => 'date', 'order' => 'ASC', 'status' => array_diff(array_keys(wc_get_order_statuses()), ['wc-cancelled', 'wc-refunded', 'wc-failed']),
        'date_created' => '>' . (time() - $dias * DAY_IN_SECONDS), 'meta_query' => [['key' => '_aesfm_rastreio_ativo', 'value' => '1']]]); // phpcs:ignore WordPress.DB.SlowDBQuery -- rotina periódica, só pedidos com rastreio aberto
    // Teto por volta (consultas e tempo) e parada se a Mandaê cair: o que sobrar fica para a próxima volta, a mais antiga primeiro
    $max = (int) apply_filters('aesfm_consultas_por_rotina', 100);
    $fim = time() + (int) apply_filters('aesfm_tempo_rotina', 120);
    $n = 0; $falhas = 0;
    foreach ($ids as $id) {
        if ($n >= $max || time() > $fim || $falhas >= 3) break;
        $o = wc_get_order($id);
        $r = $o ? aesfm_rastreio($o) : [];
        if (!$r || (int) $r['atualizado'] > time() - $janela) continue; // teve notícia (webhook ou consulta) há pouco
        $res = aesfm_atualizar($o);
        $falhas = !empty($res['erro']) ? $falhas + 1 : 0;
        $n++;
    }
    update_option('aesfm_ultima_rotina', ['quando' => current_time('mysql'), 'n' => count($ids), 'consultados' => $n, 'webhook' => $webhook], false);
});

/* ================================================================ Webhooks (rastreamento e item processado) */

function aesfm_token_webhook(): string {
    $t = (string) get_option('aesfm_webhook_token');
    if ($t === '') { $t = wp_generate_password(32, false); update_option('aesfm_webhook_token', $t, false); }
    return $t;
}
function aesfm_url_webhook(): string { return add_query_arg('k', aesfm_token_webhook(), rest_url('aesfm/v1/webhook')); }
/** Rastreio pode mandar a chave no header (painel da Mandaê → API → Webhooks), então a URL vai sem ela e não fica em log. */
const AESFM_HEADER_WEBHOOK = 'X-AE-Mandae-Key';
function aesfm_url_webhook_header(): string { return rest_url('aesfm/v1/webhook'); }

add_action('rest_api_init', function () {
    register_rest_route('aesfm/v1', '/webhook', ['methods' => 'POST', 'permission_callback' => 'aesfm_webhook_autorizado', 'callback' => 'aesfm_webhook']);
});
/** A Mandaê não tem login no site: a permissão é a chave secreta do webhook, no header ou no parâmetro k. */
function aesfm_webhook_autorizado(WP_REST_Request $req) {
    $k = (string) get_option('aesfm_webhook_token');
    $veio = $req->get_header(AESFM_HEADER_WEBHOOK) ?: $req->get_param('k');
    $veio = is_string($veio) ? sanitize_text_field($veio) : '';
    return $k !== '' && hash_equals($k, $veio) ? true : new WP_Error('aesfm_chave', 'Invalid key.', ['status' => 403]);
}
function aesfm_webhook(WP_REST_Request $req): WP_REST_Response {
    $j = (array) $req->get_json_params();
    $codigo = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) ($j['trackingCode'] ?? '')));
    update_option('aesfm_ultimo_webhook', current_time('mysql'), false);
    if ($codigo === '') return new WP_REST_Response(['ok' => true], 200);
    $o = wc_get_orders(['limit' => 1, 'meta_query' => [['key' => '_aesfm_codigo', 'value' => $codigo]]])[0] ?? null; // phpcs:ignore WordPress.DB.SlowDBQuery -- um pedido pelo código
    if (!$o) return new WP_REST_Response(['ok' => true, 'pedido' => false], 200);
    // O corpo do aviso não é aplicado: quem tem a chave poderia marcar pedido como entregue. O aviso só faz o
    // plugin reconsultar a Mandaê (v3/trackings), como na Omie e no Pagar.me. O frete informado fica pendente e
    // só vale depois que a consulta confirmar que a encomenda existe na Mandaê.
    if (isset($j['price']) && is_numeric($j['price']) && !$o->get_meta('_aesfm_custo')) {
        $o->update_meta_data('_aesfm_custo_aviso', round((float) $j['price'], 2));
        $o->save();
    }
    aesfm_agendar_consulta($o->get_id());
    return new WP_REST_Response(['ok' => true], 200);
}
