<?php
/**
 * E-mail ao cliente "Seu pedido foi enviado" (WooCommerce → Configurações → E-mails), com código e link de rastreio
 * e a entrega prevista. Assunto, título, texto e ligar/desligar ficam na tela padrão do WooCommerce.
 * Modelo sobrescrevível no tema: woocommerce/emails/aesfm-pedido-enviado.php (e plain/).
 */
defined('ABSPATH') || exit;

class AESFM_Email_Enviado extends WC_Email {

    public function __construct() {
        $this->id = 'aesfm_pedido_enviado';
        $this->customer_email = true;
        $this->title = __('Order shipped (Mandaê)', 'ae-shipping-for-mandae-and-woocommerce');
        $this->description = __('Sent to the customer once, when the parcel leaves with Mandaê, with the tracking code and link.', 'ae-shipping-for-mandae-and-woocommerce');
        $this->template_html = 'emails/aesfm-pedido-enviado.php';
        $this->template_plain = 'emails/plain/aesfm-pedido-enviado.php';
        $this->template_base = AESFM_DIR . 'templates/';
        $this->placeholders = ['{order_date}' => '', '{order_number}' => '', '{tracking_code}' => ''];
        add_action('aesfm_email_enviado_notification', [$this, 'trigger'], 10, 2);
        parent::__construct();
    }

    public function get_default_subject() { return __('Your order #{order_number} has shipped', 'ae-shipping-for-mandae-and-woocommerce'); }
    public function get_default_heading() { return __('Your order is on its way', 'ae-shipping-for-mandae-and-woocommerce'); }
    public function get_default_additional_content() { return __('You can follow every step through the link above or in My account → Orders.', 'ae-shipping-for-mandae-and-woocommerce'); }

    public function trigger($order_id, $order = false) {
        $this->setup_locale();
        if ($order_id && !is_a($order, 'WC_Order')) $order = wc_get_order($order_id);
        if (is_a($order, 'WC_Order')) {
            $this->object = $order;
            $this->recipient = $order->get_billing_email();
            $r = aesfm_rastreio($order);
            $this->placeholders['{order_date}'] = wc_format_datetime($order->get_date_created());
            $this->placeholders['{order_number}'] = $order->get_order_number();
            $this->placeholders['{tracking_code}'] = $r['codigo'] ?? '';
        }
        if ($this->is_enabled() && $this->get_recipient() && $this->object) {
            $ok = $this->send($this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments());
            /* translators: %s: customer email */
            if ($ok) $this->object->add_order_note(sprintf(__('"Order shipped" email sent to %s.', 'ae-shipping-for-mandae-and-woocommerce'), $this->get_recipient()));
        }
        $this->restore_locale();
    }

    private function dados(): array {
        $r = $this->object ? aesfm_rastreio($this->object) : [];
        $sh = $this->object ? aesfm_linha_frete($this->object) : null;
        $prev = $sh && ($v = (string) $sh->get_meta('_aesfm_previsao')) && ($d = date_create($v)) ? date_i18n(get_option('date_format'), $d->getTimestamp()) : '';
        return ['codigo' => $r['codigo'] ?? '', 'link' => !empty($r['codigo']) ? aesfm_link($r['codigo']) : '', 'previsao' => $prev, 'servico' => $sh ? $sh->get_name() : ''];
    }

    public function get_content_html() {
        return wc_get_template_html($this->template_html, ['order' => $this->object, 'email_heading' => $this->get_heading(), 'additional_content' => $this->get_additional_content(),
            'rastreio' => $this->dados(), 'sent_to_admin' => false, 'plain_text' => false, 'email' => $this], '', $this->template_base);
    }
    public function get_content_plain() {
        return wc_get_template_html($this->template_plain, ['order' => $this->object, 'email_heading' => $this->get_heading(), 'additional_content' => $this->get_additional_content(),
            'rastreio' => $this->dados(), 'sent_to_admin' => false, 'plain_text' => true, 'email' => $this], '', $this->template_base);
    }
}
