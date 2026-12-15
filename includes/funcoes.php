<?php
/**
 * Configuração, ambiente (sandbox/produção), cliente HTTP da API da Mandaê (sem o token no log),
 * log circular, avisos para a equipe e utilitários (documento, telefone, status).
 */
defined('ABSPATH') || exit;

/* ================================================================ Configuração */

/** Serviços da Mandaê: nome que a API usa => rótulo. */
/**
 * Serviços para escolher no método de entrega: nome exato da Mandaê => rótulo. Primeiro os que a conta devolveu
 * (teste de conexão e cotações reais, por ambiente); depois os da documentação, que nem toda conta tem.
 */
function aesfm_servicos(): array {
    $doc = [
        'Econômico' => __('Economy', 'ae-shipping-for-mandae-and-woocommerce'),
        'Rápido' => __('Express', 'ae-shipping-for-mandae-and-woocommerce'),
        'Super-Rápido' => __('Super express', 'ae-shipping-for-mandae-and-woocommerce'),
        'Same-Day' => __('Same day', 'ae-shipping-for-mandae-and-woocommerce'),
    ];
    $vistos = aesfm_servicos_vistos();
    $lista = [];
    foreach ($vistos as $n) $lista[$n] = $doc[$n] ?? $n;
    foreach ($doc as $n => $rotulo) {
        /* translators: %s: Mandaê service name */
        if (!isset($lista[$n])) $lista[$n] = $vistos ? sprintf(__('%s (not returned for your account so far)', 'ae-shipping-for-mandae-and-woocommerce'), $rotulo) : $rotulo;
    }
    return (array) apply_filters('aesfm_servicos', $lista);
}
/** Nomes de serviço que a Mandaê já devolveu para esta conta no ambiente atual. */
function aesfm_servicos_vistos(): array {
    return array_values(array_filter(array_map('strval', (array) get_option('aesfm_servicos_' . aesfm_ambiente(), []))));
}
/** Guarda nomes novos devolvidos pela Mandaê (só grava quando aparece um que ainda não estava). */
function aesfm_guardar_servicos(array $nomes): void {
    $atual = aesfm_servicos_vistos();
    $novos = array_values(array_unique(array_merge($atual, array_filter(array_map(fn($n) => sanitize_text_field((string) $n), $nomes)))));
    if (count($novos) !== count($atual)) update_option('aesfm_servicos_' . aesfm_ambiente(), array_slice($novos, 0, 20), false);
}

/** Valores padrão (WooCommerce → Configurações → Integração → Mandaê). */
function aesfm_padroes(): array {
    return [
        'ativa' => 0, 'ambiente' => 'sandbox', 'token' => '', 'token_sandbox' => '', 'customer_id' => '', 'customer_id_sandbox' => '', 'prefixo' => '', 'prefixo_sandbox' => '',
        'cep_origem' => aesfm_cep_formatado((string) get_option('woocommerce_store_postcode')), 'seguro' => 1, 'sem_medidas' => 'bloquear', 'peso_padrao' => '0.3', 'altura_padrao' => '10', 'largura_padrao' => '15', 'comprimento_padrao' => '20', 'peso_embalagem' => '0', 'cache_min' => '30',
        'envio_auto' => 'status', 'status_enviar' => ['processing'], 'enviar_nf' => 1, 'nf_campo' => '', 'nf_cnpj' => '', 'observacao' => '', 'loja_nome' => '', 'etiqueta' => 'loja', 'canal' => 'ecommerce',
        'status_cadastrado' => '', 'aguardar_omie' => 0, 'status_enviado' => '', 'status_entregue' => 'completed',
        'status_saiu' => '', 'status_problema' => '', 'status_devolucao' => '', 'status_devolvido' => '',
        'email_enviado' => 1, 'email_saiu' => 0, 'email_problema' => 0, 'email_devolucao' => 0, 'email_devolvido' => 0,
        'equipe_problema' => 1, 'equipe_devolucao' => 1, 'equipe_devolvido' => 1, 'mostrar_problema' => 1, 'mostrar_devolucao' => 1, 'mostrar_devolvido' => 1,
        'intervalo' => '3', 'dias_rastreio' => '60', 'exibir_conta' => 1, 'exibir_emails' => 1, 'link_rastreio' => 'https://rastreae.com.br/resultado/{codigo}',
        'alertar' => 1, 'email_avisos' => (string) get_option('admin_email'), 'log_detalhado' => 0,
    ];
}
/** Credenciais que mudam com o ambiente: em sandbox a chave é nome + "_sandbox". */
const AESFM_POR_AMBIENTE = ['token', 'customer_id', 'prefixo'];

/** Lê uma configuração. Caixas de seleção voltam como 1/0. Vazio cai no padrão. */
function aesfm_cfg(string $k, $padrao = null) {
    if ($padrao === null) $padrao = aesfm_padroes()[$k] ?? '';
    if (in_array($k, AESFM_POR_AMBIENTE, true) && aesfm_em_sandbox()) $k .= '_sandbox';
    if ($k === 'token' || $k === 'token_sandbox') return aesfm_token_lido($k);
    $s = get_option('woocommerce_aesfm_settings', []);
    $v = is_array($s) ? ($s[$k] ?? null) : null;
    if ($v === 'yes') $v = 1; elseif ($v === 'no') $v = 0;
    return $v === null || $v === '' ? $padrao : $v;
}

/* ================================================================ Token cifrado */

const AESFM_CIFRA = 'aem1:';
/** Chave de 32 bytes: AESFM_KEY do wp-config quando definida, senão os salts do WordPress. */
function aesfm_chave_cifra(): string {
    $base = defined('AESFM_KEY') && (string) AESFM_KEY !== '' ? (string) AESFM_KEY : wp_salt('auth');
    return sodium_crypto_generichash('aepress-mandae|' . $base, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
}
function aesfm_cifrar(string $v): string {
    if ($v === '') return '';
    $n = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    return AESFM_CIFRA . sodium_bin2hex($n . sodium_crypto_secretbox($v, $n, aesfm_chave_cifra()));
}
/** Null quando o valor não abre com a chave atual (salts trocados ou AESFM_KEY diferente). */
function aesfm_decifrar(string $v): ?string {
    $h = substr($v, strlen(AESFM_CIFRA));
    if (!ctype_xdigit($h) || strlen($h) % 2) return null;
    $b = sodium_hex2bin($h);
    if (strlen($b) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) return null;
    $r = sodium_crypto_secretbox_open(substr($b, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($b, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), aesfm_chave_cifra());
    return $r === false ? null : $r;
}
/** Grava um campo da configuração pela Settings API do WooCommerce, dona da option da integração. */
function aesfm_salvar_cfg(string $campo, string $v): void {
    $i = function_exists('WC') && WC()->integrations ? (WC()->integrations->get_integrations()['aesfm'] ?? null) : null;
    if ($i instanceof WC_Settings_API) $i->update_option($campo, $v);
}
/** Valor como está gravado (cifrado, ou texto puro de versões antigas). */
function aesfm_token_gravado(string $campo): string {
    $s = get_option('woocommerce_aesfm_settings', []);
    return is_array($s) ? (string) ($s[$campo] ?? '') : '';
}
/**
 * Token em texto puro, só para a chamada à API. Texto puro antigo é regravado cifrado na primeira leitura.
 * Se não abrir, conta como não configurado e marca o campo para a tela do plugin avisar.
 */
function aesfm_token_lido(string $campo): string {
    $v = aesfm_token_gravado($campo);
    if ($v === '') return '';
    if (!str_starts_with($v, AESFM_CIFRA)) {
        // Configuração forçada por código (pre_option): não regrava, senão o valor forçado vira o salvo
        if (has_filter('pre_option_woocommerce_aesfm_settings')) return $v;
        aesfm_salvar_cfg($campo, aesfm_cifrar($v));
        return $v;
    }
    $r = aesfm_decifrar($v);
    $ruins = (array) get_option('aesfm_token_ilegivel', []);
    if ($r === null && !in_array($campo, $ruins, true)) update_option('aesfm_token_ilegivel', array_merge($ruins, [$campo]), false);
    elseif ($r !== null && in_array($campo, $ruins, true)) update_option('aesfm_token_ilegivel', array_values(array_diff($ruins, [$campo])), false);
    return $r ?? '';
}
function aesfm_ambiente(): string {
    $s = get_option('woocommerce_aesfm_settings', []);
    return is_array($s) && ($s['ambiente'] ?? '') === 'producao' ? 'producao' : 'sandbox';
}
/** CEP de origem da cotação: o da configuração (vem do WooCommerce na instalação); vazio, cai no CEP da loja. */
function aesfm_cep_origem(): string {
    return aesfm_cep((string) aesfm_cfg('cep_origem')) ?: aesfm_cep((string) get_option('woocommerce_store_postcode'));
}
function aesfm_cep_formatado(string $cep): string { $d = aesfm_cep($cep); return $d ? substr($d, 0, 5) . '-' . substr($d, 5) : ''; }
function aesfm_em_sandbox(): bool { return aesfm_ambiente() === 'sandbox'; }
function aesfm_nome_ambiente(?string $a = null): string {
    return ($a ?? aesfm_ambiente()) === 'sandbox' ? __('Sandbox', 'ae-shipping-for-mandae-and-woocommerce') : __('Production', 'ae-shipping-for-mandae-and-woocommerce');
}
function aesfm_base(): string { return aesfm_em_sandbox() ? 'https://sandbox.api.mandae.com.br/' : 'https://api.mandae.com.br/'; }
/** Integração ligada e com token: cota frete e rastreia. */
function aesfm_ativa(): bool { return (bool) aesfm_cfg('ativa') && aesfm_cfg('token') !== ''; }
/** Pode enviar pedidos: além do token, ID do cliente e prefixo do rastreio. */
function aesfm_pronta_envio(): bool { return aesfm_ativa() && aesfm_cfg('customer_id') !== '' && aesfm_cfg('prefixo') !== '' && aesfm_site_liberado(); }
function aesfm_url_config(): string { return admin_url('admin.php?page=wc-settings&tab=integration&section=aesfm'); }

/* ================================================================ Cliente HTTP */

/**
 * Chama a API. $corpo null = GET. Retorna ['code', 'body', 'erro']. O token nunca vai para log.
 * Erros da Mandaê vêm como {"error":{"code","message"}} ou listas de mensagens por campo.
 */
function aesfm_req(string $rota, ?array $corpo = null, int $timeout = 30, string $ref = ''): array {
    $token = (string) aesfm_cfg('token');
    if ($token === '') return ['code' => 0, 'body' => [], 'erro' => __('Mandaê API token missing.', 'ae-shipping-for-mandae-and-woocommerce')];
    $args = ['timeout' => $timeout, 'headers' => ['Authorization' => $token, 'Accept' => 'application/json']];
    if ($corpo !== null) {
        $args['headers']['Content-Type'] = 'application/json; charset=utf-8';
        $args['body'] = wp_json_encode($corpo);
        $r = wp_remote_post(aesfm_base() . $rota, $args);
    } else {
        $r = wp_remote_get(aesfm_base() . $rota, $args);
    }
    if (is_wp_error($r)) {
        /* translators: %s: connection error */
        $erro = sprintf(__('Mandaê did not answer: %s', 'ae-shipping-for-mandae-and-woocommerce'), $r->get_error_message());
        aesfm_log($rota, 'erro', $erro, $ref);
        return ['code' => 0, 'body' => [], 'erro' => $erro];
    }
    $code = (int) wp_remote_retrieve_response_code($r);
    $body = json_decode((string) wp_remote_retrieve_body($r), true);
    $body = is_array($body) ? $body : [];
    $erro = '';
    if ($code < 200 || $code >= 300) {
        $msgs = [];
        array_walk_recursive($body, function ($v, $k) use (&$msgs) { if (is_string($v) && $v !== '' && in_array($k, ['message', 'messages', 'description', 'error', 'field'], true)) $msgs[] = $v; });
        if ($code === 401 || $code === 403) $erro = __('Mandaê refused the token. Check that it is the token of the selected environment.', 'ae-shipping-for-mandae-and-woocommerce');
        /* translators: 1: HTTP status code, 2: messages from Mandaê */
        else $erro = sprintf(__('Mandaê answered %1$d%2$s', 'ae-shipping-for-mandae-and-woocommerce'), $code, $msgs ? ': ' . implode(' · ', array_unique($msgs)) : '.');
    }
    if (aesfm_cfg('log_detalhado') && function_exists('wc_get_logger')) {
        // Dados do cliente (nome, CPF, e-mail, telefone, endereço) não vão para o log; cidade e UF ajudam a entender erro de CEP
        $log = $corpo;
        if (isset($log['items']) && is_array($log['items'])) foreach ($log['items'] as $i => $it) {
            if (!isset($it['recipient'])) continue;
            $ad = (array) ($it['recipient']['address'] ?? []);
            $log['items'][$i]['recipient'] = ['oculto' => true, 'city' => $ad['city'] ?? '', 'state' => $ad['state'] ?? '', 'postalCode' => substr((string) ($ad['postalCode'] ?? ''), 0, 5) . '***'];
        }
        wc_get_logger()->debug(wp_json_encode(['rota' => $rota, 'ref' => $ref, 'http' => $code, 'envio' => $log, 'resposta' => mb_substr((string) wp_json_encode($body, JSON_UNESCAPED_UNICODE), 0, 6000)], JSON_UNESCAPED_UNICODE), ['source' => 'aesfm']);
    }
    // Cotação que deu certo não entra no log (seria uma linha por carrinho); falhas e envios entram
    if ($erro || ($corpo !== null && $ref !== 'rates')) aesfm_log($rota, $erro ? 'erro' : 'ok', $erro ?: 'OK', $ref);
    return ['code' => $code, 'body' => $body, 'erro' => $erro];
}
/**
 * Trava atômica entre processos (pagamento, webhook e rotina chegando juntos). add_option não serve: o core grava
 * com ON DUPLICATE KEY UPDATE e dois processos "ganham" ao mesmo tempo. INSERT IGNORE só insere para um deles.
 * Trava com mais de $validade segundos é de um processo que morreu e pode ser tomada.
 */
function aesfm_travar(string $nome, int $validade = 120): bool {
    global $wpdb;
    $op = 'aesfm_trava_' . $nome;
    $valor = time() . ':' . wp_generate_password(8, false); // único: a troca da trava vencida sempre muda a linha
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- trava precisa ir direto ao banco, sem cache
    if ($wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $op, $valor)) === 1) return true;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- idem: troca a trava vencida só se ainda for a mesma
    $velha = (string) $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $op));
    if ($velha !== '' && time() - (int) $velha < $validade) return false;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- idem
    return $wpdb->query($wpdb->prepare("UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $valor, $op, $velha)) === 1;
}
function aesfm_destravar(string $nome): void {
    global $wpdb;
    $wpdb->delete($wpdb->options, ['option_name' => 'aesfm_trava_' . $nome]); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
}

/**
 * Trava de site copiado: o envio em produção fica preso ao endereço do site onde a produção foi configurada.
 * Banco copiado para staging/homologação (ou de volta) não cria encomenda de verdade nem pega o código de outro
 * pedido: o envio para até alguém salvar as configurações da Mandaê naquele site. Filtro aesfm_site_liberado.
 */
function aesfm_site_atual(): string { return (string) preg_replace('#^https?://#i', '', untrailingslashit(home_url())); }
function aesfm_site_liberado(): bool {
    if (aesfm_em_sandbox()) return true;
    $dono = (string) get_option('aesfm_site_producao');
    if ($dono === '') { update_option('aesfm_site_producao', aesfm_site_atual(), false); $dono = aesfm_site_atual(); }
    return (bool) apply_filters('aesfm_site_liberado', $dono === aesfm_site_atual(), $dono);
}

/** Falha que vale repetir mais tarde (rede, limite, instabilidade da Mandaê). */
function aesfm_temporario(int $code): bool { return $code === 0 || $code === 408 || $code === 429 || $code >= 500; }

/** Log circular (últimas 300 chamadas de envio e falhas), sem token e sem dados pessoais. */
function aesfm_log(string $acao, string $status, string $msg, string $ref = ''): void {
    $l = get_option('aesfm_log', []);
    if (!is_array($l)) $l = [];
    array_unshift($l, ['em' => current_time('mysql'), 'acao' => $acao, 'status' => $status, 'msg' => mb_substr($msg, 0, 300), 'ref' => $ref, 'amb' => aesfm_ambiente()]);
    update_option('aesfm_log', array_slice($l, 0, 300), false);
}

/* ================================================================ Avisos para a equipe */

/** E-mail para a equipe, uma vez por pedido e por assunto. Dispara aesfm_aviso (o tema pode registrar em outro lugar). */
function aesfm_avisar(WC_Order $o, string $titulo, string $txt): void {
    do_action('aesfm_aviso', $o, $titulo, $txt);
    $chave = '_aesfm_aviso_' . md5($titulo . (string) preg_replace('/\d+/', 'N', $txt));
    if (!aesfm_cfg('alertar') || $o->get_meta($chave)) return;
    $para = array_filter(array_map('trim', explode(',', (string) aesfm_cfg('email_avisos'))), 'is_email');
    if (!$para) return;
    /* translators: 1: subject, 2: order number, 3: store name */
    $assunto = sprintf(__('[Mandaê] %1$s · order #%2$s · %3$s', 'ae-shipping-for-mandae-and-woocommerce'), $titulo, $o->get_order_number(), wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES));
    /* translators: 1: order number, 2: customer name, 3: message, 4: order edit link */
    $corpo = sprintf(__("Order #%1\$s (%2\$s)\n\n%3\$s\n\nOpen the order:\n%4\$s", 'ae-shipping-for-mandae-and-woocommerce'), $o->get_order_number(), $o->get_formatted_billing_full_name(), $txt, $o->get_edit_order_url());
    if (wp_mail($para, $assunto, $corpo)) { $o->update_meta_data($chave, time()); $o->save_meta_data(); }
}

/* ================================================================ Status do pedido */

/** Status configurado (sem "wc-"), ou '' se não muda / não existe na loja. */
function aesfm_status_cfg(string $k): string {
    $s = (string) aesfm_cfg($k);
    $s = str_starts_with($s, 'wc-') ? substr($s, 3) : $s;
    return $s !== '' && $s !== 'none' && array_key_exists('wc-' . $s, wc_get_order_statuses()) ? $s : '';
}
/** Etapas em sequência (o status só avança) e situações laterais (ocorrência e devolução, de qualquer ponto do fluxo). */
const AESFM_ETAPAS = ['cadastrado', 'enviado', 'saiu', 'entregue'];
const AESFM_LATERAIS = ['problema', 'devolucao', 'devolvido'];

/**
 * Muda o status do pedido conforme a etapa, só para frente: pago → cadastrado → enviado → saiu para entrega → entregue.
 * Ocorrência e devolução (se tiverem status escolhido) valem de qualquer ponto do fluxo, menos depois de entregue;
 * quando a entrega volta a andar, o pedido volta ao status da etapa em que estava (ou à seguinte).
 * Pedido fora do fluxo (cancelado, reembolsado, pendente...) não é tocado.
 */
function aesfm_avancar(WC_Order $o, string $etapa, string $nota): bool {
    $alvo = aesfm_status_cfg('status_' . $etapa);
    if ($alvo === '') return false;
    $seq = []; $lat = [];
    foreach (AESFM_ETAPAS as $e) if (($x = aesfm_status_cfg('status_' . $e)) !== '' && !in_array($x, $seq, true)) $seq[] = $x;
    foreach (AESFM_LATERAIS as $e) if (($x = aesfm_status_cfg('status_' . $e)) !== '' && !in_array($x, $seq, true)) $lat[] = $x;
    $base = array_values(array_diff(array_unique(array_merge(['processing', 'on-hold'], aesfm_status_enviar(), wc_get_is_paid_statuses())), $seq, $lat, ['completed', 'cancelled', 'refunded', 'failed', 'pending', 'checkout-draft']));
    $atual = $o->get_status();
    if ($atual === $alvo) return false;
    $pos = fn($s) => in_array($s, $base, true) ? 0 : ((($i = array_search($s, $seq, true)) !== false) ? $i + 1 : -1);
    $em_lateral = in_array($atual, $lat, true);
    if (in_array($etapa, AESFM_LATERAIS, true)) {
        $entregue = aesfm_status_cfg('status_entregue');
        if (!$em_lateral && ($pos($atual) < 0 || ($entregue !== '' && $atual === $entregue))) return false;
    } else {
        $de = $em_lateral ? (int) $o->get_meta('_aesfm_etapa_pos') - 1 : $pos($atual);
        if ((!$em_lateral && $de < 0) || $pos($alvo) <= $de) return false;
        $o->update_meta_data('_aesfm_etapa_pos', $pos($alvo));
    }
    if (!apply_filters('aesfm_mudar_status', true, $o, $alvo, $etapa)) return false;
    $o->update_status($alvo, $nota);
    return true;
}

/** O cliente vê esta situação (Minha conta, histórico)? Coleta, trânsito e entrega sempre; ocorrência e devolução conforme a tabela. */
function aesfm_visivel(string $sit): bool {
    $v = in_array($sit, AESFM_LATERAIS, true) ? (bool) aesfm_cfg('mostrar_' . $sit) : true;
    return (bool) apply_filters('aesfm_situacao_visivel', $v, $sit);
}
/** Situação para mostrar ao cliente: a atual, ou a do último evento visível quando a atual está escondida. */
function aesfm_situacao_cliente(array $r): string {
    $sit = (string) ($r['situacao'] ?? '');
    if ($sit === '' || aesfm_visivel($sit)) return $sit;
    foreach ((array) ($r['eventos'] ?? []) as $ev) {
        $x = aesfm_evento((array) $ev)['situacao'];
        if (aesfm_visivel($x)) return $x;
    }
    return 'transito';
}
/** Status que enviam o pedido para a Mandaê (modo "status"). */
function aesfm_status_enviar(): array {
    $l = array_map(fn($s) => str_starts_with((string) $s, 'wc-') ? substr((string) $s, 3) : (string) $s, (array) aesfm_cfg('status_enviar'));
    return array_values(array_filter($l)) ?: ['processing'];
}

/* ================================================================ Utilitários */

function aesfm_doc_limpo(string $doc): string { return strtoupper((string) preg_replace('/[^0-9A-Za-z]/', '', $doc)); }
/** CEP com 8 números ou ''. */
function aesfm_cep(string $cep): string { $d = (string) preg_replace('/\D/', '', $cep); return strlen($d) === 8 ? $d : ''; }
/** Data depois de N dias úteis a partir de hoje, no fuso da loja (sábado e domingo não contam). */
function aesfm_previsao(int $dias): DateTimeImmutable {
    $d = new DateTimeImmutable('now', wp_timezone());
    while ($dias > 0) { $d = $d->modify('+1 day'); if ((int) $d->format('N') < 6) $dias--; }
    return $d;
}
/** Pedido com frete Mandaê. */
function aesfm_eh_mandae(WC_Order $o): bool {
    foreach ($o->get_shipping_methods() as $m) if ($m->get_method_id() === 'aesfm') return true;
    return false;
}
/** Linha de frete Mandaê do pedido (ou null). */
function aesfm_linha_frete(WC_Order $o): ?WC_Order_Item_Shipping {
    foreach ($o->get_shipping_methods() as $m) if ($m->get_method_id() === 'aesfm') return $m;
    return null;
}
/** Omie (plugin AE Omie) ligada. */
function aesfm_omie_ativa(): bool { return function_exists('ae_omie_ativa') && ae_omie_ativa(); }

/* ================================================================ Marca AEPress */

function aesfm_cabecalho(string $titulo, array $acoes = [], bool $h1 = true): string {
    $tag = $h1 ? 'h1' : 'h2';
    $h = '<div class="aesfm-cab"><div class="aesfm-cab-marca"><img src="' . esc_url(AESFM_URL . 'assets/img/aesfm-icon.svg?ver=' . AESFM_VERSAO) . '" alt="" width="36" height="36">'
        . '<div><span class="aesfm-cab-produto">AE Shipping for Mandaê</span><' . $tag . ' class="aesfm-cab-tit">' . esc_html($titulo) . '</' . $tag . '></div></div><div class="aesfm-cab-acoes">';
    foreach ($acoes as [$rot, $url, $pri]) $h .= '<a class="button' . ($pri ? ' button-primary' : '') . '" href="' . esc_url($url) . '">' . esc_html($rot) . '</a>';
    $h .= '<a class="aesfm-cab-ajuda" href="' . esc_url(AESFM_SUPORTE) . '" target="_blank" rel="noopener">' . esc_html__('Support', 'ae-shipping-for-mandae-and-woocommerce') . '</a></div></div>';
    // Token gravado que não abre mais (salts trocados): só nas telas do plugin
    if (array_filter((array) get_option('aesfm_token_ilegivel', []), fn($c) => aesfm_token_gravado((string) $c) !== '')) {
        $h .= '<div class="notice notice-error inline"><p>' . esc_html__('A saved Mandaê token cannot be read because the WordPress security keys (salts) or AESFM_KEY changed. That environment is treated as not configured: paste the token again in the settings.', 'ae-shipping-for-mandae-and-woocommerce')
            . ' <a href="' . esc_url(aesfm_url_config()) . '">' . esc_html__('Settings', 'ae-shipping-for-mandae-and-woocommerce') . '</a></p></div>';
    }
    return $h;
}
function aesfm_rodape(): string {
    $h = '<p class="aesfm-rodape"><a href="' . esc_url(AESFM_SITE) . '" target="_blank" rel="noopener">AE Shipping for Mandaê and WooCommerce</a> · '
        /* translators: %s: plugin version */
        . esc_html(sprintf(__('version %s', 'ae-shipping-for-mandae-and-woocommerce'), AESFM_VERSAO)) . ' · <a href="https://aepress.com.br/" target="_blank" rel="noopener">AEPress</a>';
    if (aesfm_mostrar_avaliacao()) {
        $h .= ' · <span class="aesfm-avaliar">' . esc_html__('Is it working well for you?', 'ae-shipping-for-mandae-and-woocommerce')
            . ' <a href="' . esc_url('https://wordpress.org/support/plugin/ae-shipping-for-mandae-and-woocommerce/reviews/#new-post') . '" target="_blank" rel="noopener">' . esc_html__('Leave a review', 'ae-shipping-for-mandae-and-woocommerce') . '</a>'
            . ' · <a href="' . esc_url(wp_nonce_url(admin_url('admin-post.php?action=aesfm_avaliacao'), 'aesfm_avaliacao')) . '">' . esc_html__('Do not show again', 'ae-shipping-for-mandae-and-woocommerce') . '</a></span>';
    }
    return $h . '</p>';
}
/** Uso real = pedidos enviados em produção (sandbox não conta). ['desde' => timestamp do 1º envio, 'envios' => total]. */
function aesfm_contar_uso(): void {
    if (aesfm_em_sandbox()) return;
    $u = (array) get_option('aesfm_uso', []);
    update_option('aesfm_uso', ['desde' => (int) ($u['desde'] ?? time()), 'envios' => (int) ($u['envios'] ?? 0) + 1], false);
}
/** Convite para avaliar só depois de uso real: 20 pedidos enviados ou 30 dias desde o primeiro. Some de vez quando dispensado. */
function aesfm_mostrar_avaliacao(): bool {
    if (get_user_meta(get_current_user_id(), 'aesfm_avaliacao_off', true)) return false;
    $u = (array) get_option('aesfm_uso', []);
    $n = (int) ($u['envios'] ?? 0);
    return $n >= 20 || ($n > 0 && time() - (int) ($u['desde'] ?? time()) > 30 * DAY_IN_SECONDS);
}

/* ================================================================ Campos brasileiros do cliente (CPF/CNPJ, número, bairro) */

/**
 * Nomes que os plugins de checkout brasileiro usam para cada dado. No checkout clássico o padrão é o do Brazilian
 * Market (_billing_cpf, _shipping_number...); no checkout em blocos cada plugin registra o campo pela API de campos
 * adicionais do WooCommerce, gravado como _wc_billing|_wc_shipping|_wc_other/<plugin>/<campo>, com o nome que quiser.
 */
const AESFM_CAMPOS_BR = [
    'documento' => ['cpf', 'cnpj', 'cpfcnpj', 'cnpjcpf', 'document', 'documento', 'taxid', 'vat', 'billingcpf', 'billingcnpj'],
    'numero' => ['number', 'numero', 'num', 'addressnumber', 'streetnumber', 'housenumber', 'nro'],
    'bairro' => ['neighborhood', 'neighbourhood', 'bairro', 'district'],
];
function aesfm_campo_br(WC_Order $o, string $tipo): string {
    $leg = ['documento' => ['_billing_cnpj', '_billing_cpf'], 'numero' => ['_shipping_number', '_billing_number'], 'bairro' => ['_shipping_neighborhood', '_billing_neighborhood']][$tipo] ?? [];
    $ok = fn(string $v) => $tipo !== 'documento' || in_array(strlen(aesfm_doc_limpo($v)), [11, 14], true);
    foreach ($leg as $k) if (($v = trim((string) $o->get_meta($k))) !== '' && $ok($v)) return $v;
    // Checkout em blocos: entrega antes de cobrança antes dos campos de contato
    $achados = [];
    foreach ($o->get_meta_data() as $m) {
        if (!preg_match('#^_wc_(shipping|billing|other)/[^/]+/(.+)$#', (string) $m->key, $x)) continue;
        $nome = (string) preg_replace('/[^a-z]/', '', strtolower($x[2]));
        if (!in_array($nome, AESFM_CAMPOS_BR[$tipo] ?? [], true) || !is_scalar($m->value) || ($v = trim((string) $m->value)) === '' || !$ok($v)) continue;
        $achados[['shipping' => 0, 'billing' => 1, 'other' => 2][$x[1]]][] = $v;
    }
    ksort($achados);
    if ($achados) return (string) reset($achados)[0];
    // Cliente com cadastro: o que ficou salvo no perfil (checkout clássico)
    if ($tipo === 'documento' && ($uid = (int) $o->get_customer_id())) {
        foreach (['billing_cnpj', 'billing_cpf'] as $k) if (($v = trim((string) get_user_meta($uid, $k, true))) !== '' && $ok($v)) return $v;
    }
    return '';
}
/** Número digitado junto com a rua ("Rua X, 132" ou "Rua X nº 132"): ['rua sem o número', 'número'] ou ['rua', '']. */
function aesfm_separar_numero(string $rua): array {
    if (preg_match('/^(.*?\S)\s*(?:,|\bn[º°o]?\.?)\s*(\d{1,6}[A-Za-z]?)\s*$/u', $rua, $m)) return [trim($m[1], " ,-"), $m[2]];
    return [$rua, ''];
}
/**
 * O checkout da loja entrega CPF/CNPJ e bairro? [bool, texto]. Olha os últimos pedidos e, sem pedido, os campos
 * registrados (Brazilian Market ou campo adicional do checkout em blocos com nome reconhecido).
 */
function aesfm_campos_cliente(): array {
    $n = 0; $com = 0;
    foreach (wc_get_orders(['limit' => 20, 'orderby' => 'date', 'order' => 'DESC', 'type' => 'shop_order', 'status' => ['processing', 'completed', 'on-hold']]) as $o) {
        if (!$o->needs_shipping_address() && !$o->get_shipping_postcode()) continue;
        $n++;
        if (aesfm_campo_br($o, 'documento') !== '' && aesfm_campo_br($o, 'bairro') !== '') $com++;
    }
    /* translators: 1: orders with the fields, 2: orders checked */
    if ($n) return [$com > 0, sprintf(__('%1$d of the last %2$d orders have CPF/CNPJ and neighbourhood.', 'ae-shipping-for-mandae-and-woocommerce'), $com, $n) . ($com ? '' : ' ' . aesfm_dica_campos())];
    $tem = class_exists('Extra_Checkout_Fields_For_Brazil');
    if (!$tem && class_exists('\Automattic\WooCommerce\Blocks\Package') && class_exists('\Automattic\WooCommerce\Blocks\Domain\Services\CheckoutFields')) {
        try {
            $f = \Automattic\WooCommerce\Blocks\Package::container()->get(\Automattic\WooCommerce\Blocks\Domain\Services\CheckoutFields::class);
            foreach (array_keys((array) $f->get_additional_fields()) as $id) {
                if (in_array((string) preg_replace('/[^a-z]/', '', strtolower((string) substr((string) strrchr('/' . $id, '/'), 1))), AESFM_CAMPOS_BR['bairro'], true)) { $tem = true; break; }
            }
        } catch (\Throwable $e) { $tem = false; }
    }
    return [$tem, $tem ? __('A Brazilian checkout fields plugin is active.', 'ae-shipping-for-mandae-and-woocommerce') : aesfm_dica_campos()];
}
function aesfm_dica_campos(): string {
    return __('Mandaê needs the recipient CPF/CNPJ and neighbourhood, which WooCommerce does not ask for. Install a Brazilian checkout fields plugin: Brazilian Market on WooCommerce for the classic checkout, or one built for the checkout blocks.', 'ae-shipping-for-mandae-and-woocommerce');
}

