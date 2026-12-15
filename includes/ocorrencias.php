<?php
/**
 * Histórico de rastreio: cada ocorrência da Mandaê (tabela do webhook de rastreamento) ganha um título e um
 * texto amigáveis para o cliente. O nome e a descrição originais da Mandaê ficam guardados e aparecem
 * só para a equipe, no painel. Código fora da tabela usa o nome e a descrição que a Mandaê mandou.
 */
defined('ABSPATH') || exit;

/** [código => [título, texto]]. Filtro aesfm_textos_ocorrencias para trocar ou completar. */
function aesfm_textos(): array {
    static $t = null;
    if ($t !== null) return $t;
    $nova = __('A new delivery attempt will be made.', 'ae-shipping-for-mandae-and-woocommerce');
    $contato = __('The store will get in touch with you if needed.', 'ae-shipping-for-mandae-and-woocommerce');
    $cuidando = __('The store is already taking care of it.', 'ae-shipping-for-mandae-and-woocommerce');
    $volta = __('The parcel will return to the store, which will get in touch with you.', 'ae-shipping-for-mandae-and-woocommerce');
    $recusada = __('Delivery refused', 'ae-shipping-for-mandae-and-woocommerce');
    $nao_achou = __('Address not found', 'ae-shipping-for-mandae-and-woocommerce');
    $endereco = __('Address needs checking', 'ae-shipping-for-mandae-and-woocommerce');
    $ausente = __('Recipient not at home', 'ae-shipping-for-mandae-and-woocommerce');
    $fechado = __('Place closed', 'ae-shipping-for-mandae-and-woocommerce');
    $retirada = __('Ready for pickup', 'ae-shipping-for-mandae-and-woocommerce');
    $rota = __('On the route', 'ae-shipping-for-mandae-and-woocommerce');
    $unidade = __('Arrived at a carrier unit', 'ae-shipping-for-mandae-and-woocommerce');
    $fiscal = __('Under tax inspection', 'ae-shipping-for-mandae-and-woocommerce');
    $nota = __('Invoice being checked', 'ae-shipping-for-mandae-and-woocommerce');
    $nao_atende = __('Location not served', 'ae-shipping-for-mandae-and-woocommerce');
    $nao_retirou = __('Not picked up', 'ae-shipping-for-mandae-and-woocommerce');
    $devolucao = __('Being returned', 'ae-shipping-for-mandae-and-woocommerce');
    $t = [
        'cadastrado' => [__('Order sent to the carrier', 'ae-shipping-for-mandae-and-woocommerce'), __('The order was registered with Mandaê, the carrier responsible for the delivery.', 'ae-shipping-for-mandae-and-woocommerce')],
        'expedido' => [__('Dispatched', 'ae-shipping-for-mandae-and-woocommerce'), __('The parcel left the Mandaê distribution center and is on its way.', 'ae-shipping-for-mandae-and-woocommerce')],
        0 => [__('Handling started', 'ae-shipping-for-mandae-and-woocommerce'), __('The carrier has started handling the parcel.', 'ae-shipping-for-mandae-and-woocommerce')],
        1 => [__('Delivered', 'ae-shipping-for-mandae-and-woocommerce'), __('The order was delivered. Enjoy!', 'ae-shipping-for-mandae-and-woocommerce')],
        4 => [$recusada, __('The parcel was refused at delivery because the purchase was cancelled.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $volta],
        6 => [$nao_achou, __('The carrier could not find the delivery address.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $contato],
        9 => [$recusada, __('The parcel was refused at delivery due to a difference in the order.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $volta],
        11 => [$recusada, __('The parcel was refused at delivery because it was damaged.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $volta],
        13 => [$nao_atende, __('The carrier does not deliver to this postcode.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $contato],
        19 => [__('Delivery rescheduled', 'ae-shipping-for-mandae-and-woocommerce'), __('The delivery was moved to a new date.', 'ae-shipping-for-mandae-and-woocommerce')],
        21 => [$fechado, __('The place was closed at the time of delivery.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $nova],
        29 => [$retirada, __('The parcel is waiting to be picked up at the carrier unit.', 'ae-shipping-for-mandae-and-woocommerce')],
        30 => [$fiscal, __('The parcel is going through a tax inspection, which may take a few extra days.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $cuidando],
        31 => [__('Out for delivery', 'ae-shipping-for-mandae-and-woocommerce'), __('The parcel is on its way to the delivery address.', 'ae-shipping-for-mandae-and-woocommerce')],
        33 => [__('In transit', 'ae-shipping-for-mandae-and-woocommerce'), __('The parcel is on its way.', 'ae-shipping-for-mandae-and-woocommerce')],
        41 => [__('Parcel being located', 'ae-shipping-for-mandae-and-woocommerce'), __('The carrier is locating the parcel in its system.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $cuidando],
        42 => [$nota, __('The carrier found a problem with the invoice.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $cuidando],
        43 => [__('Local holiday', 'ae-shipping-for-mandae-and-woocommerce'), __('A local holiday may delay the delivery by a day.', 'ae-shipping-for-mandae-and-woocommerce')],
        46 => [$ausente, __('Nobody was at the address at the time of delivery.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $nova],
        47 => [$fechado, __('The place was closed at the time of delivery.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $nova],
        52 => [__('Handed over to Correios', 'ae-shipping-for-mandae-and-woocommerce'), __('The parcel was handed over to Correios, who will finish the delivery.', 'ae-shipping-for-mandae-and-woocommerce')],
        58 => [__('Delay on the route', 'ae-shipping-for-mandae-and-woocommerce'), __('An incident with the delivery vehicle may delay the delivery.', 'ae-shipping-for-mandae-and-woocommerce')],
        64 => [__('Recipient not known at the address', 'ae-shipping-for-mandae-and-woocommerce'), __('Nobody at the address knew the recipient.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $contato],
        66 => [$devolucao, __('The parcel is on its way back to the store.', 'ae-shipping-for-mandae-and-woocommerce')],
        74 => [__('ID document required', 'ae-shipping-for-mandae-and-woocommerce'), __('The recipient needs to show an ID document to receive the parcel.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $nova],
        75 => [__('Delay on the route', 'ae-shipping-for-mandae-and-woocommerce'), __('An operational problem on the route may delay the delivery.', 'ae-shipping-for-mandae-and-woocommerce')],
        77 => [__('Recipient moved', 'ae-shipping-for-mandae-and-woocommerce'), __('The recipient no longer lives at the address.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $contato],
        78 => [__('Parcel damaged', 'ae-shipping-for-mandae-and-woocommerce'), __('The parcel was damaged in transport.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $cuidando],
        79 => [__('Parcel damaged', 'ae-shipping-for-mandae-and-woocommerce'), __('Part of the parcel was damaged in transport.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $cuidando],
        80 => [__('Parcel lost', 'ae-shipping-for-mandae-and-woocommerce'), __('The carrier reported that the parcel was lost.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $cuidando],
        81 => [__('Parcel partly lost', 'ae-shipping-for-mandae-and-woocommerce'), __('Part of the parcel was lost in transport.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $cuidando],
        84 => [__('Parcel under review', 'ae-shipping-for-mandae-and-woocommerce'), __('The carrier is reviewing the parcel.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $cuidando],
        85 => [$fiscal, __('The parcel is going through a tax inspection, which may take a few extra days.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $cuidando],
        88 => [$recusada, __('The parcel was refused at delivery.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $volta],
        99 => [__('Tracking update', 'ae-shipping-for-mandae-and-woocommerce'), __('The carrier added an update about the parcel.', 'ae-shipping-for-mandae-and-woocommerce')],
        101 => [__('Parcel checked', 'ae-shipping-for-mandae-and-woocommerce'), __('The parcel was checked by the carrier.', 'ae-shipping-for-mandae-and-woocommerce')],
        102 => [$nao_achou, __('The carrier could not find the house number.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $contato],
        103 => [$nao_achou, __('The carrier could not find the street.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $contato],
        104 => [$nao_achou, __('The carrier could not find the address complement (flat, block, unit).', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $contato],
        105 => [__('Incomplete address', 'ae-shipping-for-mandae-and-woocommerce'), __('Some address details are missing.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $contato],
        106 => [$nao_achou, __('The carrier could not find the delivery address.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $volta],
        107 => [$nao_achou, __('Correios could not find the delivery address.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $contato],
        108 => [$endereco, __('The postcode does not match the address.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $contato],
        109 => [__('Waiting for pickup', 'ae-shipping-for-mandae-and-woocommerce'), __('The carrier received the parcel details and will pick it up at the store.', 'ae-shipping-for-mandae-and-woocommerce')],
        110 => [__('Parcel processed', 'ae-shipping-for-mandae-and-woocommerce'), __('The parcel was processed at the distribution center.', 'ae-shipping-for-mandae-and-woocommerce')],
        111 => [$retirada, __('Nobody was at the address, so the parcel is waiting to be picked up at the carrier unit.', 'ae-shipping-for-mandae-and-woocommerce')],
        112 => [$ausente, __('Nobody was at the address at the time of delivery.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $volta],
        113 => [$ausente, __('Nobody was at the address at the time of delivery.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $nova],
        114 => [__('Recipient not known at the address', 'ae-shipping-for-mandae-and-woocommerce'), __('Nobody at the address knew the recipient.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $volta],
        115 => [__('Delivery not completed', 'ae-shipping-for-mandae-and-woocommerce'), __('The delivery could not be completed.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $contato],
        116 => [__('Recipient moved', 'ae-shipping-for-mandae-and-woocommerce'), __('The recipient no longer lives at the address.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $volta],
        117 => [$nao_achou, __('The carrier could not find the delivery address.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $volta],
        118 => [$rota, __('The parcel is on its way to the next stop.', 'ae-shipping-for-mandae-and-woocommerce')],
        119 => [$rota, __('The parcel is on its way to the next stop.', 'ae-shipping-for-mandae-and-woocommerce')],
        120 => [$rota, __('The parcel is on its way to the next stop.', 'ae-shipping-for-mandae-and-woocommerce')],
        121 => [__('Parcel forwarded', 'ae-shipping-for-mandae-and-woocommerce'), __('The parcel was forwarded to the next carrier unit.', 'ae-shipping-for-mandae-and-woocommerce')],
        122 => [$unidade, __('The parcel arrived at one of the carrier units.', 'ae-shipping-for-mandae-and-woocommerce')],
        123 => [$unidade, __('The parcel arrived at one of the carrier units.', 'ae-shipping-for-mandae-and-woocommerce')],
        124 => [$unidade, __('The parcel arrived at one of the carrier units.', 'ae-shipping-for-mandae-and-woocommerce')],
        125 => [__('Possible delay', 'ae-shipping-for-mandae-and-woocommerce'), __('The carrier warned that the delivery may take a little longer.', 'ae-shipping-for-mandae-and-woocommerce')],
        126 => [__('Bad weather', 'ae-shipping-for-mandae-and-woocommerce'), __('Bad weather may delay the delivery.', 'ae-shipping-for-mandae-and-woocommerce')],
        127 => [__('Delivery not completed', 'ae-shipping-for-mandae-and-woocommerce'), __('The delivery could not be completed.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $contato],
        128 => [__('Order received by the carrier', 'ae-shipping-for-mandae-and-woocommerce'), __('Mandaê received the order details. The parcel is being prepared for pickup.', 'ae-shipping-for-mandae-and-woocommerce')],
        129 => [__('Parcel held by the carrier', 'ae-shipping-for-mandae-and-woocommerce'), __('The carrier reported a problem with the parcel.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $cuidando],
        130 => [__('Parcel held by the carrier', 'ae-shipping-for-mandae-and-woocommerce'), __('The carrier reported a problem with the parcel.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $cuidando],
        131 => [__('Tax inspection completed', 'ae-shipping-for-mandae-and-woocommerce'), __('The parcel was cleared and is on its way again.', 'ae-shipping-for-mandae-and-woocommerce')],
        132 => [__('Delivery on hold', 'ae-shipping-for-mandae-and-woocommerce'), __('The delivery is on hold for now.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $cuidando],
        133 => [__('Tracking update', 'ae-shipping-for-mandae-and-woocommerce'), __('The carrier could not update the tracking right now. New updates will appear here.', 'ae-shipping-for-mandae-and-woocommerce')],
        134 => [$nao_retirou, __('The parcel was not picked up at the carrier unit in time.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $contato],
        135 => [__('Pickup at the carrier unit', 'ae-shipping-for-mandae-and-woocommerce'), __('The recipient asked to pick up the parcel at the carrier unit.', 'ae-shipping-for-mandae-and-woocommerce')],
        136 => [$recusada, __('The parcel was refused at delivery.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $volta],
        137 => [$recusada, __('The parcel was refused by someone at the address.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $volta],
        138 => [__('Delivery on hold', 'ae-shipping-for-mandae-and-woocommerce'), __('The parcel is held by the carrier.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $cuidando],
        139 => [__('Return received by Mandaê', 'ae-shipping-for-mandae-and-woocommerce'), __('The returned parcel arrived at the Mandaê distribution center.', 'ae-shipping-for-mandae-and-woocommerce')],
        140 => [__('Return in progress', 'ae-shipping-for-mandae-and-woocommerce'), __('The return is being processed.', 'ae-shipping-for-mandae-and-woocommerce')],
        141 => [__('Return requested by the store', 'ae-shipping-for-mandae-and-woocommerce'), __('The store asked for the parcel to come back.', 'ae-shipping-for-mandae-and-woocommerce')],
        142 => [__('Returned to Mandaê', 'ae-shipping-for-mandae-and-woocommerce'), __('The parcel is back at the Mandaê distribution center.', 'ae-shipping-for-mandae-and-woocommerce')],
        143 => [__('Returned to the store', 'ae-shipping-for-mandae-and-woocommerce'), __('The parcel is back at the store.', 'ae-shipping-for-mandae-and-woocommerce')],
        144 => [__('Delivery pending', 'ae-shipping-for-mandae-and-woocommerce'), __('The delivery has a pending issue.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $cuidando],
        145 => [__('Pending issue answered', 'ae-shipping-for-mandae-and-woocommerce'), __('The pending issue with the carrier was answered.', 'ae-shipping-for-mandae-and-woocommerce')],
        146 => [__('Pending issue solved', 'ae-shipping-for-mandae-and-woocommerce'), __('The pending issue was solved and the delivery continues.', 'ae-shipping-for-mandae-and-woocommerce')],
        147 => [$retirada, __('The parcel is waiting to be picked up at the carrier unit.', 'ae-shipping-for-mandae-and-woocommerce')],
        148 => [$fechado, __('The place was closed at the time of delivery.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $nova],
        149 => [$nao_atende, __('The carrier does not deliver to this location.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $contato],
        150 => [$nao_atende, __('The carrier cannot deliver to this location for safety reasons.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $contato],
        151 => [$nao_atende, __('The carrier does not deliver to this rural area.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $contato],
        152 => [__('Delivery not completed', 'ae-shipping-for-mandae-and-woocommerce'), __('The courier could not wait any longer at the address.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $nova],
        153 => [__('Delivery restrictions', 'ae-shipping-for-mandae-and-woocommerce'), __('There are delivery restrictions in the area, which may delay the delivery.', 'ae-shipping-for-mandae-and-woocommerce')],
        154 => [$nao_retirou, __('The parcel was not picked up at the carrier unit in time.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $contato],
        155 => [__('Parcel above the size limit', 'ae-shipping-for-mandae-and-woocommerce'), __('The parcel is larger than the carrier accepts.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $cuidando],
        156 => [$devolucao, __('The parcel is on its way back to the store.', 'ae-shipping-for-mandae-and-woocommerce')],
        157 => [$devolucao, __('The parcel was sent back to the store.', 'ae-shipping-for-mandae-and-woocommerce')],
        158 => [__('Picked up', 'ae-shipping-for-mandae-and-woocommerce'), __('The carrier picked up the parcel at the store and checked it.', 'ae-shipping-for-mandae-and-woocommerce')],
        159 => [__('Duplicate record', 'ae-shipping-for-mandae-and-woocommerce'), __('The carrier found a duplicate record of the parcel.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $cuidando],
        160 => [$rota, __('The parcel is on its way to the next stop.', 'ae-shipping-for-mandae-and-woocommerce')],
        161 => [__('Label being replaced', 'ae-shipping-for-mandae-and-woocommerce'), __('The parcel needs a new label.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $cuidando],
        162 => [$unidade, __('The parcel arrived at one of the carrier units.', 'ae-shipping-for-mandae-and-woocommerce')],
        163 => [$endereco, __('The neighbourhood in the address seems to be wrong.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $contato],
        164 => [$endereco, __('The street in the address seems to be wrong.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $contato],
        165 => [$endereco, __('The house number seems to be wrong.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $contato],
        166 => [$endereco, __('The state in the address seems to be wrong.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $contato],
        167 => [__('Shipment cancelled', 'ae-shipping-for-mandae-and-woocommerce'), __('The shipment was cancelled.', 'ae-shipping-for-mandae-and-woocommerce')],
        168 => [__('Label being replaced', 'ae-shipping-for-mandae-and-woocommerce'), __('The carrier could not read the label.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $cuidando],
        169 => [$nota, __('The carrier could not read the invoice.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $cuidando],
        170 => [__('Delay at the carrier', 'ae-shipping-for-mandae-and-woocommerce'), __('The carrier had a processing problem.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $cuidando],
        171 => [$endereco, __('The recipient name needs to be corrected.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $contato],
        172 => [$nota, __('The invoice needs to be attached again.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $cuidando],
        173 => [$nota, __('The invoice needs to be replaced.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $cuidando],
        174 => [$nota, __('The invoice is still being registered.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $cuidando],
        175 => [__('Pending issue answered', 'ae-shipping-for-mandae-and-woocommerce'), __('The pending issue with the carrier was answered.', 'ae-shipping-for-mandae-and-woocommerce')],
        176 => [__('Pickup being rescheduled', 'ae-shipping-for-mandae-and-woocommerce'), __('The pickup window at the store expired and is being rescheduled.', 'ae-shipping-for-mandae-and-woocommerce')],
        177 => [$nota, __('The printed invoice is missing.', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . $cuidando],
        178 => [__('Parcels split', 'ae-shipping-for-mandae-and-woocommerce'), __('The parcels of this order were separated and may arrive at different times.', 'ae-shipping-for-mandae-and-woocommerce')],
    ];
    $t = (array) apply_filters('aesfm_textos_ocorrencias', $t);
    return $t;
}

/**
 * Evento do rastreio pronto para mostrar: ['titulo', 'texto', 'quando' (timestamp), 'local', 'situacao', 'mandae' (texto original)].
 * Evento guardado: ['data' => 'Y-m-d H:i:s', 'cod', 'desc' (nome da Mandaê), 'detalhe' (descrição da Mandaê), 'local', 'chave'].
 */
function aesfm_evento(array $ev): array {
    $chave = $ev['chave'] ?? ($ev['cod'] ?? null);
    $txt = $chave !== null ? (aesfm_textos()[$chave] ?? null) : null;
    $nome = trim((string) ($ev['desc'] ?? ''));
    $det = trim((string) ($ev['detalhe'] ?? ''));
    if (!$txt) $txt = [$nome !== '' ? $nome : __('Tracking update', 'ae-shipping-for-mandae-and-woocommerce'), $det !== '' && $det !== $nome ? $det : ''];
    $quando = 0;
    if (!empty($ev['data'])) {
        try { $quando = (new DateTimeImmutable((string) $ev['data'], wp_timezone()))->getTimestamp(); } catch (Exception $e) { $quando = 0; }
    }
    $sit = isset($ev['chave']) ? ($ev['chave'] === 'cadastrado' ? 'aguardando' : 'postado') : aesfm_situacao(isset($ev['cod']) ? (int) $ev['cod'] : null, $nome);
    $orig = isset($ev['chave']) ? '' : trim($nome . ($det !== '' && $det !== $nome ? ' · ' . $det : '') . (isset($ev['cod']) ? ' · ' . sprintf(/* translators: %d: Mandaê event code */ __('code %d', 'ae-shipping-for-mandae-and-woocommerce'), (int) $ev['cod']) : ''), ' ·');
    return (array) apply_filters('aesfm_evento_amigavel', ['titulo' => $txt[0], 'texto' => $txt[1], 'quando' => $quando, 'local' => trim((string) ($ev['local'] ?? '')), 'situacao' => $sit, 'mandae' => $orig], $ev);
}

/**
 * Linha do tempo do rastreio (mais recente em cima). $equipe = true mostra também o texto original da Mandaê.
 * O tema pode usar esta função no layout dele; o CSS fica em assets/historico.css.
 */
function aesfm_historico_html(array $r, bool $equipe = false): string {
    wp_enqueue_style('aesfm-historico', AESFM_URL . 'assets/historico.css', [], AESFM_VERSAO);
    $eventos = (array) ($r['eventos'] ?? []);
    // Para o cliente, some o que a tabela de situações esconde (ex.: "Em devolução" antes da loja falar com ele)
    if (!$equipe) $eventos = array_values(array_filter($eventos, fn($ev) => aesfm_visivel(aesfm_evento((array) $ev)['situacao'])));
    if (!$eventos) return '<p class="aesfm-historico-vazio">' . esc_html__('No movement yet. The history appears here as soon as the carrier records the first update.', 'ae-shipping-for-mandae-and-woocommerce') . '</p>';
    $h = '<ol class="aesfm-historico">';
    foreach ($eventos as $i => $ev) {
        $e = aesfm_evento((array) $ev);
        $classes = 'aesfm-historico-item aesfm-historico-item--' . $e['situacao'] . ($i === 0 ? ' is-atual' : '');
        $h .= '<li class="' . esc_attr($classes) . '"><span class="aesfm-historico-ponto" aria-hidden="true"></span>'
            . '<div class="aesfm-historico-cab"><strong>' . esc_html($e['titulo']) . '</strong>'
            . ($e['quando'] ? '<time datetime="' . esc_attr(wp_date('c', $e['quando'])) . '">' . esc_html(wp_date(get_option('date_format') . ', H:i', $e['quando'])) . '</time>' : '') . '</div>'
            . '<div class="aesfm-historico-txt">' . ($e['texto'] !== '' ? '<p>' . esc_html($e['texto']) . '</p>' : '')
            . ($e['local'] !== '' ? '<p class="aesfm-historico-local">' . esc_html($e['local']) . '</p>' : '')
            . ($equipe && $e['mandae'] !== '' ? '<p class="aesfm-historico-orig">' . esc_html__('Mandaê:', 'ae-shipping-for-mandae-and-woocommerce') . ' ' . esc_html($e['mandae']) . '</p>' : '')
            . '</div></li>';
    }
    return $h . '</ol>';
}
