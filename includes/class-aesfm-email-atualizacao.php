<?php
/**
 * E-mail ao cliente "Atualização da entrega" (WooCommerce → Configurações → E-mails): saiu para entrega,
 * ocorrência e devolução, conforme a tabela de situações do plugin. Leva o texto amigável da ocorrência,
 * o código e o link de rastreio. Modelo sobrescrevível no tema: woocommerce/emails/aesfm-atualizacao.php (e plain/).
 */
defined('ABSPATH') || exit;

class AESFM_Email_Atualizacao extends WC_Email {

    public function __construct() {
        $this->id = 'aesfm_atualizacao';
        $this->customer_email = true;
        $this->title = __('Delivery update (Mandaê)', 'ae-shipping-for-mandae-and-woocommerce');
        $this->description = __('Sent to the customer when the parcel is out for delivery, has a delivery issue or is being returned, for the situations switched on in the Mandaê settings.', 'ae-shipping-for-mandae-and-woocommerce');
        $this->template_html = 'emails/aesfm-atualizacao.php';
        $this->template_plain = 'emails/plain/aesfm-atualizacao.php';
        $this->template_base = AESFM_DIR . 'templates/';
        $this->placeholders = ['{order_date}' => '', '{order_number}' => '', '{tracking_code}' => '', '{situation}' => ''];
        add_action('aesfm_email_atualizacao_notification', [$this, 'trigger'], 10, 2);
        parent::__construct();
    }

    public function get_default_subject() { return __('Order #{order_number}: {situation}', 'ae-shipping-for-mandae-and-woocommerce'); }
    public function get_default_heading() { return __('Update on your delivery', 'ae-shipping-for-mandae-and-woocommerce'); }
    public function get_default_additional_content() { return __('If you have any questions, just reply to this email.', 'ae-shipping-for-mandae-and-woocommerce'); }

    public function trigger($order_id, $order = false) {
        $this->setup_locale();
        if ($order_id && !is_a($order, 'WC_Order')) $order = wc_get_order($order_id);
        if (is_a($order, 'WC_Order')) {
            $this->object = $order;
            $this->recipient = $order->get_billing_email();
            $d = $this->dados();
            $this->placeholders['{order_date}'] = wc_format_datetime($order->get_date_created());
            $this->placeholders['{order_number}'] = $order->get_order_number();
            $this->placeholders['{tracking_code}'] = $d['codigo'];
            $this->placeholders['{situation}'] = $d['titulo'];
        }
        if ($this->is_enabled() && $this->get_recipient() && $this->object) {
            $ok = $this->send($this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments());
            /* translators: 1: situation, 2: customer email */
            if ($ok) $this->object->add_order_note(sprintf(__('"Delivery update" email (%1$s) sent to %2$s.', 'ae-shipping-for-mandae-and-woocommerce'), $this->placeholders['{situation}'], $this->get_recipient()));
        }
        $this->restore_locale();
    }

    /** Ocorrência mais recente da Mandaê, com o texto amigável. */
    private function dados(): array {
        $r = $this->object ? aesfm_rastreio($this->object) : [];
        $e = ['titulo' => '', 'texto' => ''];
        foreach ((array) ($r['eventos'] ?? []) as $ev) if (!isset($ev['chave'])) { $e = aesfm_evento((array) $ev); break; }
        $nomes = aesfm_situacoes();
        return ['codigo' => $r['codigo'] ?? '', 'link' => !empty($r['codigo']) ? aesfm_link($r['codigo']) : '',
            'titulo' => $e['titulo'] ?: ($nomes[$r['situacao'] ?? ''] ?? ''), 'texto' => $e['texto'], 'situacao' => $r['situacao'] ?? ''];
    }

    public function get_content_html() {
        return wc_get_template_html($this->template_html, ['order' => $this->object, 'email_heading' => $this->get_heading(), 'additional_content' => $this->get_additional_content(),
            'rastreio' => $this->dados(), 'sent_to_admin' => false, 'plain_text' => false, 'email' => $this], '', $this->template_base);
    }
    public function get_content_plain() {
        return wc_get_template_html($this->template_plain, ['order' => $this->object, 'email_heading' => $this->get_heading(), 'additional_content' => $this->get_additional_content(),
            'rastreio' => $this->dados(), 'sent_to_admin' => false, 'plain_text' => true, 'email' => $this], '', $this->template_base);
    }

    public function init_form_fields() {
        parent::init_form_fields();
        /* translators: %s: list of placeholders */
        $this->form_fields['subject']['description'] = sprintf(__('Available placeholders: %s', 'ae-shipping-for-mandae-and-woocommerce'), '<code>{order_number}, {situation}, {tracking_code}, {site_title}</code>');
    }
}
