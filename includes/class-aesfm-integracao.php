<?php
/**
 * Configurações em WooCommerce → Configurações → Integração → Mandaê (formulário nativo do WooCommerce),
 * com passo a passo no topo, teste de conexão, explicação de cada campo e o log das últimas chamadas.
 * Cada campo é validado aqui no servidor; a tela também trava a digitação (assets/admin.js).
 */
defined('ABSPATH') || exit;

class AESFM_Integracao extends WC_Integration {

    public function __construct() {
        $this->id = 'aesfm';
        $this->method_title = 'Mandaê';
        $this->method_description = __('Real-time shipping rates, orders sent to Mandaê with labels, tracking and automatic order statuses.', 'ae-shipping-for-mandae-and-woocommerce');
        $this->init_form_fields();
        $this->init_settings();
        add_action('woocommerce_update_options_integration_' . $this->id, [$this, 'process_admin_options']);
    }

    private function status_opcoes(string $vazio = ''): array {
        $o = $vazio !== '' ? ['' => $vazio] : [];
        foreach (wc_get_order_statuses() as $k => $n) $o[$k] = $n;
        return $o;
    }

    public function init_form_fields() {
        $padrao = aesfm_padroes();
        $emails = esc_url(admin_url('admin.php?page=wc-settings&tab=email&section=aesfm_email_enviado'));
        $omie = aesfm_omie_ativa();
        $this->form_fields = [
            /* ---------------------------------------------------------- Conexão */
            'conexao' => ['title' => __('Account and environment', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'title',
                'description' => __('Token, customer ID and tracking prefix are in the Mandaê app → Account settings → API. Sandbox and production have different values: each environment keeps its own.', 'ae-shipping-for-mandae-and-woocommerce')],
            'ativa' => ['title' => __('Enable', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'checkbox', 'label' => __('Quote shipping, send orders and track deliveries with Mandaê', 'ae-shipping-for-mandae-and-woocommerce'), 'default' => 'no'],
            'ambiente' => ['title' => __('Environment', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'select', 'default' => 'sandbox', 'options' => ['sandbox' => __('Sandbox (tests, nothing is collected)', 'ae-shipping-for-mandae-and-woocommerce'), 'producao' => __('Production', 'ae-shipping-for-mandae-and-woocommerce')],
                'description' => __('Use sandbox on test and staging sites. Orders sent in sandbox are not collected.', 'ae-shipping-for-mandae-and-woocommerce')],
            'token_sandbox' => ['title' => __('Sandbox token', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'password', 'default' => '', 'class' => 'aesfm-amb aesfm-amb--sandbox', 'custom_attributes' => ['autocomplete' => 'new-password']],
            'customer_id_sandbox' => ['title' => __('Sandbox customer ID', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'text', 'default' => '', 'class' => 'aesfm-amb aesfm-amb--sandbox', 'custom_attributes' => ['data-aesfm-mascara' => 'id']],
            'prefixo_sandbox' => ['title' => __('Sandbox tracking prefix', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'text', 'default' => '', 'placeholder' => 'ABCDE', 'class' => 'aesfm-amb aesfm-amb--sandbox', 'custom_attributes' => ['data-aesfm-mascara' => 'prefixo', 'maxlength' => 10]],
            'token' => ['title' => __('Production token', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'password', 'default' => '', 'class' => 'aesfm-amb aesfm-amb--producao', 'custom_attributes' => ['autocomplete' => 'new-password']],
            'customer_id' => ['title' => __('Production customer ID', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'text', 'default' => '', 'class' => 'aesfm-amb aesfm-amb--producao', 'custom_attributes' => ['data-aesfm-mascara' => 'id']],
            'prefixo' => ['title' => __('Production tracking prefix', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'text', 'default' => '', 'placeholder' => 'ABCDE', 'class' => 'aesfm-amb aesfm-amb--producao', 'custom_attributes' => ['data-aesfm-mascara' => 'prefixo', 'maxlength' => 10],
                'description' => __('Given by Mandaê for your account. The tracking code becomes prefix + order number (e.g. ABCDE00012345).', 'ae-shipping-for-mandae-and-woocommerce')],
            'webhook' => ['title' => __('Tracking notice (webhook)', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'aesfm_webhook'],

            /* ---------------------------------------------------------- Cotação */
            'cotacao' => ['title' => __('Shipping at checkout', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'title',
                /* translators: %s: shipping zones URL */
                'description' => sprintf(__('Each service (Economy, Express...) is a "Mandaê" shipping method in your <a href="%s">shipping zones</a>, with its own name, price adjustment, free shipping and rules.', 'ae-shipping-for-mandae-and-woocommerce'), esc_url(admin_url('admin.php?page=wc-settings&tab=shipping')))],
            'cep_origem' => ['title' => __('Pickup postcode', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'text', 'default' => $padrao['cep_origem'], 'placeholder' => '00000-000', 'custom_attributes' => ['data-aesfm-mascara' => 'cep', 'maxlength' => 9],
                'description' => __('Comes from the store postcode in WooCommerce → Settings → General when the plugin is installed. Change it if the parcels leave from another address. Used to calculate the shipping price; the pickup always happens at the address registered in your Mandaê account.', 'ae-shipping-for-mandae-and-woocommerce')],
            'seguro' => ['title' => __('Declared value (insurance)', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'checkbox', 'label' => __('Quote and send with the value of the products declared', 'ae-shipping-for-mandae-and-woocommerce'), 'default' => 'yes',
                'description' => __('Refund in case of loss or damage. Makes the shipping a little more expensive.', 'ae-shipping-for-mandae-and-woocommerce')],
            'sem_medidas' => ['title' => __('Product without weight or dimensions', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'select', 'default' => 'bloquear', 'options' => [
                'bloquear' => __('Do not quote (and warn in the dashboard)', 'ae-shipping-for-mandae-and-woocommerce'), 'padrao' => __('Use the default weight and dimensions below', 'ae-shipping-for-mandae-and-woocommerce')],
                'description' => __('Quoting with made-up data gives a wrong price. Prefer filling weight and dimensions in the Shipping tab of each product.', 'ae-shipping-for-mandae-and-woocommerce')],
            'peso_padrao' => ['title' => __('Default weight (kg)', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'text', 'default' => $padrao['peso_padrao'], 'class' => 'aesfm-padrao', 'custom_attributes' => ['data-aesfm-mascara' => 'decimal']],
            'altura_padrao' => ['title' => __('Default height (cm)', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'text', 'default' => $padrao['altura_padrao'], 'class' => 'aesfm-padrao', 'custom_attributes' => ['data-aesfm-mascara' => 'decimal']],
            'largura_padrao' => ['title' => __('Default width (cm)', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'text', 'default' => $padrao['largura_padrao'], 'class' => 'aesfm-padrao', 'custom_attributes' => ['data-aesfm-mascara' => 'decimal']],
            'comprimento_padrao' => ['title' => __('Default length (cm)', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'text', 'default' => $padrao['comprimento_padrao'], 'class' => 'aesfm-padrao', 'custom_attributes' => ['data-aesfm-mascara' => 'decimal']],
            'peso_embalagem' => ['title' => __('Packaging weight (kg)', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'text', 'default' => '0', 'custom_attributes' => ['data-aesfm-mascara' => 'decimal'],
                'description' => __('Box and filling, added to every quote and shipment.', 'ae-shipping-for-mandae-and-woocommerce')],
            'cache_min' => ['title' => __('Keep a quote for (minutes)', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'number', 'default' => '30', 'custom_attributes' => ['min' => 1, 'max' => 1440, 'step' => 1],
                'description' => __('The same cart to the same postcode reuses the price for this time, without asking Mandaê again.', 'ae-shipping-for-mandae-and-woocommerce')],

            /* ---------------------------------------------------------- Envio */
            'envio' => ['title' => __('Sending orders', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'title',
                'description' => __('The order goes to Mandaê with the tracking code ready; the label is printed in the "Mandaê" box of the order or by the bulk action of the orders list. Only orders with Mandaê shipping go automatically.', 'ae-shipping-for-mandae-and-woocommerce')],
            'envio_auto' => ['title' => __('Send automatically', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'select', 'default' => 'status', 'options' => [
                'status' => __('When the order reaches one of the statuses below', 'ae-shipping-for-mandae-and-woocommerce'),
                'omie_nf' => __('When the NF-e is issued (invoice source below)', 'ae-shipping-for-mandae-and-woocommerce'),
                'manual' => __('No: only with the button in the order', 'ae-shipping-for-mandae-and-woocommerce')],
                'description' => aesfm_fonte_nf() !== '' ? __('With the NF-e option, the order goes as soon as its NF-e key appears, and the key goes with the parcel (required by Mandaê for most products).', 'ae-shipping-for-mandae-and-woocommerce') : __('The NF-e option needs an invoice source (below); without one, the status rule is used.', 'ae-shipping-for-mandae-and-woocommerce')],
            'status_enviar' => ['title' => __('Statuses that send', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'multiselect', 'class' => 'wc-enhanced-select', 'default' => ['wc-processing'], 'options' => $this->status_opcoes()],
            'enviar_nf' => ['title' => __('Invoice (NF-e)', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'checkbox', 'label' => __('Send the NF-e number and key when the order has one', 'ae-shipping-for-mandae-and-woocommerce'), 'default' => 'yes',
                'description' => __('Read from the invoice source below.', 'ae-shipping-for-mandae-and-woocommerce')],
            'nf_campo' => ['title' => __('Invoice source', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'aesfm_nf', 'default' => ''],
            'observacao' => ['title' => __('Pickup note', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'text', 'default' => '', 'custom_attributes' => ['maxlength' => 255],
                'description' => __('Goes with every parcel (e.g. "Fragile"). Up to 255 characters.', 'ae-shipping-for-mandae-and-woocommerce')],
            'etiqueta' => ['title' => __('Label', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'select', 'default' => 'loja', 'options' => [
                'loja' => __('Store label: store logo, Code 128 barcode, printed from this panel', 'ae-shipping-for-mandae-and-woocommerce'),
                'mandae' => __('Mandaê label: PDF generated by Mandaê (link valid for 1 hour)', 'ae-shipping-for-mandae-and-woocommerce')],
                'description' => __('The store label follows the Mandaê rules for labels printed by the store (sender, recipient, Code 128 barcode with the tracking code and the code in full, 10 × 15 cm). The logo is the site logo (Appearance → Customise). The other model stays available in the order box.', 'ae-shipping-for-mandae-and-woocommerce')],
            'loja_nome' => ['title' => __('Store name at Mandaê', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'text', 'default' => '', 'placeholder' => wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES), 'custom_attributes' => ['maxlength' => 60]],
            'canal' => ['title' => __('Sales channel', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'text', 'default' => 'ecommerce', 'custom_attributes' => ['maxlength' => 30],
                'description' => __('Shown in the Mandaê reports to separate stores or channels.', 'ae-shipping-for-mandae-and-woocommerce')],

            /* ---------------------------------------------------------- Status e rastreio */
            'rastreio' => ['title' => __('Tracking and statuses', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'title',
                /* translators: %s: email settings URL */
                'description' => sprintf(__('What happens in each Mandaê situation. The status only moves forward (paid → registered → shipped → out for delivery → delivered); issue and return statuses apply from any point before delivery, and the order goes back to the flow when the delivery moves on. The texts of the customer emails are edited in <a href="%s">WooCommerce → Settings → Emails</a>.', 'ae-shipping-for-mandae-and-woocommerce'), $emails)],
            'situacoes' => ['title' => __('Situations', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'aesfm_situacoes'],
            'aguardar_omie' => ['title' => __('Wait for Omie', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'checkbox', 'label' => __('Only change to the "registered" status when the order is also in Omie', 'ae-shipping-for-mandae-and-woocommerce'), 'default' => 'no',
                'description' => $omie ? '' : __('Has effect only with the AE Omie plugin switched on.', 'ae-shipping-for-mandae-and-woocommerce')],
        ] + $this->celulas() + [
            'intervalo' => ['title' => __('Check tracking every (hours)', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'number', 'default' => '3', 'custom_attributes' => ['min' => 1, 'max' => 24, 'step' => 1],
                'description' => __('Used while the webhook is not arriving. With the webhook working, each open parcel is checked only once a day, as a backup.', 'ae-shipping-for-mandae-and-woocommerce')],
            'dias_rastreio' => ['title' => __('Stop tracking after (days)', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'number', 'default' => '60', 'custom_attributes' => ['min' => 7, 'max' => 365, 'step' => 1]],
            'link_rastreio' => ['title' => __('Tracking link', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'text', 'default' => $padrao['link_rastreio'],
                'description' => __('Public page where the customer follows the parcel. {codigo} is replaced by the tracking code.', 'ae-shipping-for-mandae-and-woocommerce')],
            'exibir_conta' => ['title' => __('My account', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'checkbox', 'label' => __('Show the tracking and its history in the order details', 'ae-shipping-for-mandae-and-woocommerce'), 'default' => 'yes'],
            'exibir_emails' => ['title' => __('Order emails', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'checkbox', 'label' => __('Add the tracking code and link to the customer order emails', 'ae-shipping-for-mandae-and-woocommerce'), 'default' => 'yes'],

            /* ---------------------------------------------------------- Avisos */
            'avisos' => ['title' => __('Alerts and log', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'title'],
            'alertar' => ['title' => __('Alert the team', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'checkbox', 'label' => __('Email when an order does not go to Mandaê, has a delivery issue, is being returned or was cancelled after sending', 'ae-shipping-for-mandae-and-woocommerce'), 'default' => 'yes'],
            'email_avisos' => ['title' => __('Alert emails', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'text', 'default' => $padrao['email_avisos'], 'description' => __('One or more, separated by commas.', 'ae-shipping-for-mandae-and-woocommerce')],
            'log_detalhado' => ['title' => __('Detailed log', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'checkbox', 'label' => __('Save requests and responses in WooCommerce → Status → Logs (source aesfm), without the token', 'ae-shipping-for-mandae-and-woocommerce'), 'default' => 'no'],
        ];
    }

    private function webhook_html(): string {
        $copiar = fn(string $v): string => '<span class="aesfm-copiar"><code class="aesfm-url">' . esc_html($v) . '</code> <button type="button" class="button button-small" data-aesfm-copiar="' . esc_attr($v) . '" data-ok="' . esc_attr__('Copied', 'ae-shipping-for-mandae-and-woocommerce') . '">' . esc_html__('Copy', 'ae-shipping-for-mandae-and-woocommerce') . '</button></span>';
        $ult = (string) get_option('aesfm_ultimo_webhook');
        $linhas = [
            __('Tracking', 'ae-shipping-for-mandae-and-woocommerce') => aesfm_url_webhook_header(),
            __('Authentication key (header)', 'ae-shipping-for-mandae-and-woocommerce') => AESFM_HEADER_WEBHOOK,
            __('Authentication value (header)', 'ae-shipping-for-mandae-and-woocommerce') => aesfm_token_webhook(),
            __('Item processed', 'ae-shipping-for-mandae-and-woocommerce') => aesfm_url_webhook(),
        ];
        $h = '<p>' . esc_html__('Tracking updates instantly and the shipping charged by Mandaê is noted in the order. In the Mandaê app → Settings → API → Webhooks, fill in:', 'ae-shipping-for-mandae-and-woocommerce') . '</p><dl class="aesfm-webhook-lista">';
        foreach ($linhas as $rot => $v) $h .= '<dt>' . esc_html($rot) . '</dt><dd>' . $copiar($v) . '</dd>';
        return $h . '</dl><p class="description">'
            /* translators: %s: date and time */
            . ($ult ? esc_html(sprintf(__('Last notice received on %s.', 'ae-shipping-for-mandae-and-woocommerce'), date_i18n(get_option('date_format') . ' H:i', (int) strtotime($ult)))) : esc_html__('No notice received yet.', 'ae-shipping-for-mandae-and-woocommerce'))
            . ' ' . esc_html__('The value and the "Item processed" URL carry the store key: do not share them. A notice only makes the plugin query Mandaê again; nothing in it is applied directly.', 'ae-shipping-for-mandae-and-woocommerce') . '</p>';
    }

    /* ---------------------------------------------------------------- Tela */

    private bool $etapa_aberta = false;

    public function admin_options() {
        $teste = wp_nonce_url(admin_url('admin-post.php?action=aesfm_testar'), 'aesfm_testar');
        echo wp_kses_post(aesfm_cabecalho(__('Mandaê settings', 'ae-shipping-for-mandae-and-woocommerce'), [[__('Test connection', 'ae-shipping-for-mandae-and-woocommerce'), $teste, false]], false));
        echo '<div><input type="hidden" name="section" value="' . esc_attr($this->id) . '"></div>';
        echo aesfm_etapas_nav_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- montado com esc_* em aesfm_etapas_nav_html
        // Cada título de seção abre uma etapa (generate_title_html); o registro de chamadas fecha a última
        echo '<div class="aesfm-etapas-corpo"><table class="form-table">' . $this->generate_settings_html($this->get_form_fields(), false) . '</table>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML dos campos do WooCommerce
            . aesfm_log_html() . ($this->etapa_aberta ? '</section>' : '') . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- montado com esc_* em aesfm_log_html
        echo wp_kses_post(aesfm_rodape());
    }

    /** Título de seção = início de uma etapa: fecha a anterior e abre a próxima com a lista do que falta nela. */
    public function generate_title_html($key, $data) {
        $h = '</table>' . ($this->etapa_aberta ? '</section>' : '') . '<section class="aesfm-etapa-painel" id="aesfm-etapa-' . esc_attr($key) . '" data-etapa="' . esc_attr($key) . '">'
            . '<h3 class="wc-settings-sub-title">' . wp_kses_post($data['title'] ?? '') . '</h3>' . (!empty($data['description']) ? '<p>' . wp_kses_post($data['description']) . '</p>' : '')
            . aesfm_etapa_lista_html((string) $key) . '<table class="form-table">';
        $this->etapa_aberta = true;
        return $h;
    }

    public function generate_aesfm_webhook_html($key, $data) {
        return '<tr valign="top"><th scope="row" class="titledesc">' . esc_html($data['title'] ?? '') . '</th><td class="forminp aesfm-webhook">' . $this->webhook_html() . '</td></tr>';
    }
    public function validate_webhook_field($k, $v) { return ''; }

    /** Salvar as configurações neste site confirma que ele é a loja de verdade (trava de site copiado). */
    public function process_admin_options() {
        $ok = parent::process_admin_options();
        if (aesfm_ambiente() === 'producao') update_option('aesfm_site_producao', aesfm_site_atual(), false);
        return $ok;
    }

    /** Linhas da tabela de situações: [chave, rótulo, ajuda, colunas que existem]. */
    private function linhas(): array {
        return [
            ['cadastrado', __('Registered in Mandaê', 'ae-shipping-for-mandae-and-woocommerce'), __('waiting for pickup', 'ae-shipping-for-mandae-and-woocommerce'), ['status']],
            ['enviado', __('Left the store', 'ae-shipping-for-mandae-and-woocommerce'), __('posted or in transit', 'ae-shipping-for-mandae-and-woocommerce'), ['status', 'email']],
            ['saiu', __('Out for delivery', 'ae-shipping-for-mandae-and-woocommerce'), '', ['status', 'email']],
            ['problema', __('Delivery issue', 'ae-shipping-for-mandae-and-woocommerce'), __('nobody home, address not found, refused...', 'ae-shipping-for-mandae-and-woocommerce'), ['status', 'email', 'equipe', 'mostrar']],
            ['devolucao', __('Being returned', 'ae-shipping-for-mandae-and-woocommerce'), '', ['status', 'email', 'equipe', 'mostrar']],
            ['devolvido', __('Returned to the store', 'ae-shipping-for-mandae-and-woocommerce'), '', ['status', 'email', 'equipe', 'mostrar']],
            ['entregue', __('Delivered', 'ae-shipping-for-mandae-and-woocommerce'), '', ['status']],
        ];
    }
    /** Cada célula da tabela é um campo salvo (status_x, email_x, equipe_x, mostrar_x), sem linha própria na tela. */
    private function celulas(): array {
        $p = aesfm_padroes();
        $c = [];
        foreach ($this->linhas() as [$k, , , $cols]) {
            foreach ($cols as $col) {
                $campo = $col . '_' . $k;
                $v = $p[$campo] ?? '';
                $c[$campo] = ['type' => 'aesfm_celula', 'default' => $col === 'status' ? ($v !== '' && !str_starts_with((string) $v, 'wc-') ? 'wc-' . $v : $v) : ($v ? 'yes' : 'no')];
            }
        }
        return $c;
    }
    public function generate_aesfm_celula_html($key, $data) { return ''; }
    public function validate_aesfm_celula_field($key, $value) {
        if (str_starts_with((string) $key, 'status_')) return $this->status($key, $value);
        return $value ? 'yes' : 'no';
    }
    public function validate_aesfm_situacoes_field($key, $value) { return ''; }

    /** Tabela de situações: status do pedido, e-mail ao cliente, alerta à equipe e o que o cliente vê. */
    public function generate_aesfm_situacoes_html($key, $data) {
        $status = $this->status_opcoes(__('Do not change', 'ae-shipping-for-mandae-and-woocommerce'));
        $fixo = fn(string $t) => '<span class="aesfm-sit-fixo">' . esc_html($t) . '</span>';
        $marca = function (string $campo, string $rotulo) {
            $f = $this->get_field_key($campo);
            return '<label class="aesfm-sit-marca"><input type="checkbox" name="' . esc_attr($f) . '" id="' . esc_attr($f) . '" value="1"' . checked($this->get_option($campo), 'yes', false) . '><span class="screen-reader-text">' . esc_html($rotulo) . '</span></label>';
        };
        $cab = [__('Mandaê situation', 'ae-shipping-for-mandae-and-woocommerce'), __('Order status', 'ae-shipping-for-mandae-and-woocommerce'), __('Email to the customer', 'ae-shipping-for-mandae-and-woocommerce'), __('Alert the team', 'ae-shipping-for-mandae-and-woocommerce'), __('Show to the customer', 'ae-shipping-for-mandae-and-woocommerce')];
        ob_start(); ?>
        <tr valign="top">
            <th scope="row" class="titledesc"><?php echo esc_html($data['title'] ?? ''); ?></th>
            <td class="forminp">
                <table class="widefat striped aesfm-situacoes">
                    <thead><tr><?php foreach ($cab as $c) echo '<th scope="col">' . esc_html($c) . '</th>'; ?></tr></thead>
                    <tbody>
                    <?php foreach ($this->linhas() as [$k, $rot, $ajuda, $cols]) :
                        $f = $this->get_field_key('status_' . $k);
                        $atual = (string) $this->get_option('status_' . $k);
                        if ($atual !== '' && !str_starts_with($atual, 'wc-')) $atual = 'wc-' . $atual; ?>
                        <tr>
                            <th scope="row"><?php echo esc_html($rot); ?><?php if ($ajuda !== '') : ?><span class="aesfm-sit-ajuda"><?php echo esc_html($ajuda); ?></span><?php endif; ?></th>
                            <td data-rot="<?php echo esc_attr($cab[1]); ?>"><label class="screen-reader-text" for="<?php echo esc_attr($f); ?>"><?php echo esc_html($cab[1] . ': ' . $rot); ?></label>
                                <select name="<?php echo esc_attr($f); ?>" id="<?php echo esc_attr($f); ?>"><?php foreach ($status as $v => $n) echo '<option value="' . esc_attr($v) . '"' . selected($atual, $v, false) . '>' . esc_html($n) . '</option>'; ?></select></td>
                            <td data-rot="<?php echo esc_attr($cab[2]); ?>"><?php
                                if (in_array('email', $cols, true)) echo $marca('email_' . $k, $cab[2] . ': ' . $rot) . ($k === 'enviado' ? $fixo(__('"Order shipped"', 'ae-shipping-for-mandae-and-woocommerce')) : $fixo(__('"Delivery update"', 'ae-shipping-for-mandae-and-woocommerce'))); // phpcs:ignore WordPress.Security.EscapeOutput -- montado com esc_*
                                elseif ($k === 'entregue') echo $fixo(__('WooCommerce "Completed order"', 'ae-shipping-for-mandae-and-woocommerce')); // phpcs:ignore WordPress.Security.EscapeOutput
                                else echo $fixo('—'); // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
                            <td data-rot="<?php echo esc_attr($cab[3]); ?>"><?php echo in_array('equipe', $cols, true) ? $marca('equipe_' . $k, $cab[3] . ': ' . $rot) : $fixo('—'); // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
                            <td data-rot="<?php echo esc_attr($cab[4]); ?>"><?php echo in_array('mostrar', $cols, true) ? $marca('mostrar_' . $k, $cab[4] . ': ' . $rot) : $fixo(__('Always', 'ae-shipping-for-mandae-and-woocommerce')); // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <p class="description"><?php esc_html_e('Team alerts go to the emails in "Alerts and log" (with "Alert the team" switched on there). Hidden situations do not appear in My account or in the history; the customer sees the last visible step.', 'ae-shipping-for-mandae-and-woocommerce'); ?></p>
            </td>
        </tr>
        <?php
        return (string) ob_get_clean();
    }

    /** Token salvo não volta para a tela: o campo vem preenchido com a máscara (só os 4 últimos); colar por cima troca. */
    public function generate_password_html($key, $data) {
        $data = wp_parse_args($data, ['title' => '', 'class' => '', 'desc_tip' => false, 'description' => '']);
        $salvo = aesfm_token_lido((string) $key);
        $tem = aesfm_token_gravado((string) $key) !== '';
        $field = $this->get_field_key($key);
        $mascara = $salvo !== '' ? AESFM_MASCARA . substr($salvo, -4) : '';
        ob_start(); ?>
        <tr valign="top">
            <th scope="row" class="titledesc"><label for="<?php echo esc_attr($field); ?>"><?php echo wp_kses_post($data['title'] ?? ''); ?></label></th>
            <td class="forminp"><fieldset>
                <input class="input-text regular-input aesfm-segredo <?php echo esc_attr($data['class'] ?? ''); ?>" type="<?php echo $mascara !== '' ? 'text' : 'password'; ?>" name="<?php echo esc_attr($field); ?>" id="<?php echo esc_attr($field); ?>" value="<?php echo esc_attr($mascara); ?>" autocomplete="off" spellcheck="false" data-1p-ignore data-lpignore="true">
                <?php if ($mascara !== '') { ?><p class="description"><?php esc_html_e('Saved. To change it, paste the new one over it.', 'ae-shipping-for-mandae-and-woocommerce'); ?></p><?php } ?>
                <?php if ($tem) { ?><p><label><input type="checkbox" name="<?php echo esc_attr($field . '_remover'); ?>" value="1"> <?php esc_html_e('Remove', 'ae-shipping-for-mandae-and-woocommerce'); ?></label></p><?php } ?>
                <?php if ($tem && $salvo === '') { ?><p class="description" style="color:#b32d2e"><?php esc_html_e('The saved token cannot be read: the WordPress security keys (salts) or AESFM_KEY changed. Paste it again.', 'ae-shipping-for-mandae-and-woocommerce'); ?></p><?php } ?>
                <?php echo $this->get_description_html($data); // phpcs:ignore WordPress.Security.EscapeOutput -- HTML do WooCommerce ?>
            </fieldset></td>
        </tr>
        <?php
        return (string) ob_get_clean();
    }

    /* ---------------------------------------------------------------- Travas no servidor */

    private function recusar(string $k, string $msg) {
        /* translators: 1: field name, 2: reason */
        WC_Admin_Settings::add_error(sprintf(__('Mandaê · %1$s: %2$s', 'ae-shipping-for-mandae-and-woocommerce'), $this->form_fields[$k]['title'] ?? $k, $msg));
        return $this->get_option($k);
    }
    /** Vazio ou máscara = mantém o atual (cifrando texto puro antigo); "Remove" apaga; preenchido valida e grava cifrado. */
    private function token($k, $v) {
        $k = (string) $k;
        $atual = aesfm_token_gravado($k);
        $manter = $atual === '' || str_starts_with($atual, AESFM_CIFRA) ? $atual : aesfm_cifrar($atual);
        if (!empty($this->get_post_data()[$this->get_field_key($k) . '_remover'])) return '';
        $v = trim((string) $v);
        // Vazio ou a própria máscara (campo não mexido) = mantém
        if ($v === '' || str_starts_with($v, AESFM_MASCARA)) return $manter;
        if (!preg_match('/^[A-Za-z0-9._\-]{16,200}$/', $v)) { $this->recusar($k, __('invalid token (letters, digits, dot, dash; at least 16 characters).', 'ae-shipping-for-mandae-and-woocommerce')); return $manter; }
        $ruins = (array) get_option('aesfm_token_ilegivel', []);
        if (in_array($k, $ruins, true)) update_option('aesfm_token_ilegivel', array_values(array_diff($ruins, [$k])), false);
        return aesfm_cifrar($v);
    }
    public function validate_token_field($k, $v) { return $this->token($k, $v); }
    public function validate_token_sandbox_field($k, $v) { return $this->token($k, $v); }
    private function cid($k, $v) { $v = trim((string) $v); return $v === '' || preg_match('/^[A-Za-z0-9\-]{6,64}$/', $v) ? $v : $this->recusar((string) $k, __('use only letters and digits, as shown in the Mandaê app.', 'ae-shipping-for-mandae-and-woocommerce')); }
    public function validate_customer_id_field($k, $v) { return $this->cid($k, $v); }
    public function validate_customer_id_sandbox_field($k, $v) { return $this->cid($k, $v); }
    private function prefixo($k, $v) { $v = strtoupper(trim((string) $v)); return $v === '' || preg_match('/^[A-Z0-9]{2,10}$/', $v) ? $v : $this->recusar((string) $k, __('2 to 10 letters or digits.', 'ae-shipping-for-mandae-and-woocommerce')); }
    public function validate_prefixo_field($k, $v) { return $this->prefixo($k, $v); }
    public function validate_prefixo_sandbox_field($k, $v) { return $this->prefixo($k, $v); }
    public function validate_ambiente_field($k, $v) { return $v === 'producao' ? 'producao' : 'sandbox'; }
    public function validate_cep_origem_field($k, $v) { if (trim((string) $v) === '') return ''; $d = aesfm_cep((string) $v); return $d ? substr($d, 0, 5) . '-' . substr($d, 5) : $this->recusar((string) $k, __('the postcode must have 8 digits.', 'ae-shipping-for-mandae-and-woocommerce')); }
    public function validate_sem_medidas_field($k, $v) { return $v === 'padrao' ? 'padrao' : 'bloquear'; }
    private function decimal($k, $v, float $min, float $max) {
        $v = trim((string) $v);
        $n = str_contains($v, ',') ? str_replace(',', '.', str_replace('.', '', $v)) : $v;
        /* translators: 1: minimum, 2: maximum */
        return is_numeric($n) && (float) $n >= $min && (float) $n <= $max ? (string) round((float) $n, 3) : $this->recusar((string) $k, sprintf(__('use a number between %1$s and %2$s.', 'ae-shipping-for-mandae-and-woocommerce'), wc_format_localized_decimal($min), wc_format_localized_decimal($max)));
    }
    public function validate_peso_padrao_field($k, $v) { return $this->decimal($k, $v, 0.001, 100); }
    public function validate_altura_padrao_field($k, $v) { return $this->decimal($k, $v, 0.1, 200); }
    public function validate_largura_padrao_field($k, $v) { return $this->decimal($k, $v, 0.1, 200); }
    public function validate_comprimento_padrao_field($k, $v) { return $this->decimal($k, $v, 0.1, 200); }
    public function validate_peso_embalagem_field($k, $v) { return trim((string) $v) === '' ? '0' : $this->decimal($k, $v, 0, 30); }
    public function validate_cache_min_field($k, $v) { return (string) min(1440, max(1, (int) $v)); }
    public function validate_intervalo_field($k, $v) { return (string) min(24, max(1, (int) $v)); }
    public function validate_dias_rastreio_field($k, $v) { return (string) min(365, max(7, (int) $v)); }
    public function validate_nf_campo_field($k, $v) {
        $v = trim(sanitize_text_field((string) $v));
        return $v === '' || preg_match('/^[A-Za-z0-9_\-:.]{1,100}$/', $v) ? $v : $this->recusar((string) $k, __('use only letters, digits, underscore, hyphen, colon and dot, as the field is saved in the order.', 'ae-shipping-for-mandae-and-woocommerce'));
    }
    public function generate_aesfm_nf_html($key, $data) {
        $f = $this->get_field_key($key);
        $fonte = aesfm_fonte_nf();
        $det = get_transient('aesfm_deteccao_nf_' . get_current_user_id());
        $proprio = [];
        foreach (aesfm_fontes_nf() as $x) if (!empty($x['ativa'])) foreach ((array) ($x['campos'] ?? []) as $c) $proprio[(string) $c] = (string) $x['nome'];
        $detectar = wp_nonce_url(admin_url('admin-post.php?action=aesfm_detectar_nf'), 'aesfm_detectar_nf');
        ob_start(); ?>
        <tr valign="top" id="aesfm-nf">
            <th scope="row" class="titledesc"><label for="<?php echo esc_attr($f); ?>"><?php echo esc_html($data['title'] ?? ''); ?></label></th>
            <td class="forminp">
                <p><?php
                    /* translators: %s: where the NF-e is read from */
                    echo $fonte !== '' ? esc_html(sprintf(__('In use: %s.', 'ae-shipping-for-mandae-and-woocommerce'), $fonte)) : esc_html__('No source yet: the orders have no NF-e to send.', 'ae-shipping-for-mandae-and-woocommerce'); ?></p>
                <p class="description"><?php esc_html_e('Read without setting up: AE Omie and Nota Fiscal Eletrônica Webmania. Any other system: type the order field (meta key) where it saves the NF-e key, or let the plugin find it.', 'ae-shipping-for-mandae-and-woocommerce'); ?></p>
                <p class="aesfm-nf-campo">
                    <input type="text" class="input-text regular-input" name="<?php echo esc_attr($f); ?>" id="<?php echo esc_attr($f); ?>" value="<?php echo esc_attr((string) $this->get_option($key)); ?>" placeholder="_nfe_chave" maxlength="100" data-aesfm-mascara="meta" autocomplete="off">
                    <a class="button" href="<?php echo esc_url($detectar); ?>"><?php esc_html_e('Detect in recent orders', 'ae-shipping-for-mandae-and-woocommerce'); ?></a>
                </p>
                <?php if (is_array($det)) : ?>
                    <div class="aesfm-nf-achados">
                        <?php if (!$det['campos']) : ?>
                            <p><?php
                                /* translators: %d: number of orders checked */
                                echo esc_html(sprintf(_n('No field with a valid NF-e key in the last %d order. Issue an NF-e for an order and detect again.', 'No field with a valid NF-e key in the last %d orders. Issue an NF-e for an order and detect again.', (int) $det['pedidos'], 'ae-shipping-for-mandae-and-woocommerce'), (int) $det['pedidos'])); ?></p>
                        <?php else : ?>
                            <p><?php
                                /* translators: %d: number of orders checked */
                                echo esc_html(sprintf(_n('Fields with a valid NF-e key in the last %d order:', 'Fields with a valid NF-e key in the last %d orders:', (int) $det['pedidos'], 'ae-shipping-for-mandae-and-woocommerce'), (int) $det['pedidos'])); ?></p>
                            <ul>
                                <?php foreach ($det['campos'] as $campo => $n) : ?>
                                    <li><code><?php echo esc_html((string) $campo); ?></code> &middot; <?php
                                        /* translators: %d: number of orders */
                                        echo esc_html(sprintf(_n('%d order', '%d orders', (int) $n, 'ae-shipping-for-mandae-and-woocommerce'), (int) $n)); ?>
                                        <?php if (isset($proprio[$campo])) : ?>
                                            &middot; <?php
                                            /* translators: %s: invoice plugin name */
                                            echo esc_html(sprintf(__('already read from %s', 'ae-shipping-for-mandae-and-woocommerce'), $proprio[$campo])); ?>
                                        <?php elseif ((string) $campo === (string) $this->get_option($key)) : ?>
                                            &middot; <?php esc_html_e('in use', 'ae-shipping-for-mandae-and-woocommerce'); ?>
                                        <?php else : ?>
                                            &middot; <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=aesfm_usar_campo_nf&campo=' . rawurlencode((string) $campo)), 'aesfm_usar_campo_nf')); ?>"><?php esc_html_e('Use this field', 'ae-shipping-for-mandae-and-woocommerce'); ?></a>
                                        <?php endif; ?></li>
                                <?php endforeach; ?>
                            </ul>
                            <?php if (count($det['cnpjs']) > 1) : ?>
                                <p class="description"><?php
                                    /* translators: %s: list of CNPJs */
                                    echo esc_html(sprintf(__('Keys from more than one issuer were found (%s). Fill in the issuer CNPJ below to accept only the store notes.', 'ae-shipping-for-mandae-and-woocommerce'), implode(', ', array_map(fn($c) => substr((string) $c, 0, 2) . '.' . substr((string) $c, 2, 3) . '.' . substr((string) $c, 5, 3) . '/' . substr((string) $c, 8, 4) . '-' . substr((string) $c, 12), array_keys($det['cnpjs']))))); ?></p>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <details class="aesfm-dev">
                    <summary><?php esc_html_e('For developers: sending the NF-e by code', 'ae-shipping-for-mandae-and-woocommerce'); ?></summary>
                    <p><?php esc_html_e('1. Save the NF-e access key (44 characters) in an order field and type it above. Or return it with the filter:', 'ae-shipping-for-mandae-and-woocommerce'); ?></p>
                    <pre><code>add_filter( 'aesfm_nota', function ( $nf, $order ) {
    $chave = $order->get_meta( '_minha_nfe_chave' );
    return $chave ? array( 'numero' => $order->get_meta( '_minha_nfe_numero' ), 'chave' => $chave ) : $nf;
}, 10, 2 );</code></pre>
                    <p><?php esc_html_e('2. When the NF-e is authorised, tell the plugin, so the order goes at once (without it, the hourly check picks it up):', 'ae-shipping-for-mandae-and-woocommerce'); ?></p>
                    <pre><code>do_action( 'aesfm_nf_pronta', $order ); // <?php esc_html_e('order object or ID', 'ae-shipping-for-mandae-and-woocommerce'); ?></code></pre>
                    <p><?php esc_html_e('3. Optional: the name shown in "In use":', 'ae-shipping-for-mandae-and-woocommerce'); ?></p>
                    <pre><code>add_filter( 'aesfm_fonte_nf', fn() => 'Meu ERP' );</code></pre>
                    <p class="description"><?php esc_html_e('Only NF-e (model 55) keys with a correct check digit are accepted, including the alphanumeric CNPJ; the number is taken from the key when not given. Through the WooCommerce REST API, an external system can write the key in the order meta_data and the plugin notices it when the order is saved.', 'ae-shipping-for-mandae-and-woocommerce'); ?></p>
                </details>
            </td>
        </tr>
        <?php
        return (string) ob_get_clean();
    }
    public function validate_envio_auto_field($k, $v) { return in_array($v, ['status', 'omie_nf', 'manual'], true) ? $v : 'status'; }
    public function validate_status_enviar_field($k, $v) {
        $l = array_values(array_intersect((array) $v, array_keys(wc_get_order_statuses())));
        return $l ?: $this->recusar((string) $k, __('choose at least one status.', 'ae-shipping-for-mandae-and-woocommerce'));
    }
    private function status($k, $v) { $v = (string) $v; return $v === '' || array_key_exists($v, wc_get_order_statuses()) ? $v : ''; }
    public function validate_status_cadastrado_field($k, $v) { return $this->status($k, $v); }
    public function validate_status_enviado_field($k, $v) { return $this->status($k, $v); }
    public function validate_status_entregue_field($k, $v) { return $this->status($k, $v); }
    public function validate_observacao_field($k, $v) { return mb_substr(sanitize_text_field((string) $v), 0, 255); }
    public function validate_loja_nome_field($k, $v) { return mb_substr(sanitize_text_field((string) $v), 0, 60); }
    public function validate_canal_field($k, $v) { return mb_substr(sanitize_text_field((string) $v), 0, 30) ?: 'ecommerce'; }
    public function validate_link_rastreio_field($k, $v) {
        // {codigo} sobrevive ao esc_url_raw trocado por um marcador neutro
        $v = trim(sanitize_text_field((string) $v));
        $v = $v === '' ? '' : str_replace('AEMANDAECODIGO', '{codigo}', esc_url_raw(str_replace('{codigo}', 'AEMANDAECODIGO', $v), ['https']));
        return $v === '' || (str_contains($v, '{codigo}') && wp_http_validate_url(str_replace('{codigo}', 'X', $v)) && str_starts_with($v, 'https://')) ? $v
            : $this->recusar((string) $k, __('use an https:// address with {codigo} where the code goes.', 'ae-shipping-for-mandae-and-woocommerce'));
    }
    public function validate_email_avisos_field($k, $v) {
        $l = array_filter(array_map('trim', explode(',', sanitize_text_field((string) $v))));
        $ruins = array_filter($l, fn($e) => !is_email($e));
        /* translators: %s: invalid emails */
        return $ruins ? $this->recusar((string) $k, sprintf(__('invalid email: %s.', 'ae-shipping-for-mandae-and-woocommerce'), implode(', ', $ruins))) : implode(', ', array_map('sanitize_email', $l));
    }
}
