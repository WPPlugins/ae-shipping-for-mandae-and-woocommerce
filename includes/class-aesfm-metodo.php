<?php
/**
 * Método de entrega "Mandaê" (um por serviço, dentro da zona de entrega), com as regras de cada um:
 * prazo exibido e dias a mais, ajuste no valor (fixo e %), frete grátis acima de um valor ou por cupom,
 * limites de valor e peso, classes de entrega e o que fazer quando a Mandaê não responde.
 */
defined('ABSPATH') || exit;

class AESFM_Metodo extends WC_Shipping_Method {

    public function __construct($instance_id = 0) {
        $this->id = 'aesfm';
        $this->instance_id = absint($instance_id);
        $this->method_title = 'Mandaê';
        $this->method_description = __('Real-time rate from Mandaê for one service. Add one per service you want to offer (Economy, Express...). Token and general rules: WooCommerce → Settings → Integration → Mandaê.', 'ae-shipping-for-mandae-and-woocommerce');
        $this->supports = ['shipping-zones', 'instance-settings', 'instance-settings-modal'];
        $this->init_instance_form_fields();
        $this->init_settings();
        $this->title = (string) $this->get_option('title', 'Mandaê');
        add_action('woocommerce_update_options_shipping_' . $this->id, [$this, 'process_admin_options']);
    }

    private function init_instance_form_fields(): void {
        $classes = [];
        foreach (WC()->shipping() ? WC()->shipping()->get_shipping_classes() : [] as $c) $classes[$c->slug] = $c->name;
        $cfg = esc_url(aesfm_url_config());
        $this->instance_form_fields = [
            'title' => ['title' => __('Name at checkout', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'text', 'default' => 'Mandaê', 'desc_tip' => __('What the customer sees, e.g. "Standard delivery".', 'ae-shipping-for-mandae-and-woocommerce')],
            'servico' => ['title' => __('Mandaê service', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'select', 'default' => 'Econômico', 'options' => aesfm_servicos(),
                /* translators: %s: settings URL */
                'description' => sprintf(__('The list shows first the services Mandaê returned for your account. Missing one? <a href="%s">Test the connection</a> to update it.', 'ae-shipping-for-mandae-and-woocommerce'), $cfg)],

            'prazo_titulo' => ['title' => __('Delivery time', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'title'],
            'mostrar_prazo' => ['title' => __('Show delivery time', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'checkbox', 'label' => __('Show "up to N business days" next to the name', 'ae-shipping-for-mandae-and-woocommerce'), 'default' => 'yes'],
            'dias_extras' => ['title' => __('Extra business days', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'number', 'default' => '0', 'custom_attributes' => ['min' => 0, 'max' => 30, 'step' => 1],
                'desc_tip' => __('Time to pick and pack before Mandaê collects. Added to the time Mandaê informs.', 'ae-shipping-for-mandae-and-woocommerce')],

            'valor_titulo' => ['title' => __('Price', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'title'],
            'taxa_fixa' => ['title' => __('Fixed adjustment (R$)', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'text', 'default' => '0', 'placeholder' => '0,00',
                'desc_tip' => __('Added to the Mandaê price (packaging, handling). Negative gives a discount.', 'ae-shipping-for-mandae-and-woocommerce'), 'custom_attributes' => ['data-aesfm-mascara' => 'decimal-sinal']],
            'taxa_percentual' => ['title' => __('Percentage adjustment (%)', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'text', 'default' => '0', 'placeholder' => '0',
                'desc_tip' => __('Percentage of the Mandaê price added (or subtracted, if negative).', 'ae-shipping-for-mandae-and-woocommerce'), 'custom_attributes' => ['data-aesfm-mascara' => 'decimal-sinal']],
            'arredondar' => ['title' => __('Rounding', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'select', 'default' => '', 'options' => [
                '' => __('Do not round', 'ae-shipping-for-mandae-and-woocommerce'), 'inteiro' => __('Round up to the next real (R$ 23,40 → R$ 24,00)', 'ae-shipping-for-mandae-and-woocommerce'), '90' => __('End in ,90 (R$ 23,40 → R$ 23,90)', 'ae-shipping-for-mandae-and-woocommerce')]],
            'gratis_acima' => ['title' => __('Free above (R$)', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'text', 'default' => '', 'placeholder' => __('off', 'ae-shipping-for-mandae-and-woocommerce'),
                'desc_tip' => __('Products subtotal (after coupons) from which this service is free. Empty = never.', 'ae-shipping-for-mandae-and-woocommerce'), 'custom_attributes' => ['data-aesfm-mascara' => 'decimal']],
            'gratis_cupom' => ['title' => __('Free shipping coupon', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'checkbox', 'label' => __('Free when the cart has a coupon that grants free shipping', 'ae-shipping-for-mandae-and-woocommerce'), 'default' => 'no'],

            'regras_titulo' => ['title' => __('When to offer', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'title'],
            'valor_min' => ['title' => __('Minimum order (R$)', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'text', 'default' => '', 'placeholder' => __('no minimum', 'ae-shipping-for-mandae-and-woocommerce'), 'custom_attributes' => ['data-aesfm-mascara' => 'decimal']],
            'valor_max' => ['title' => __('Maximum order (R$)', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'text', 'default' => '', 'placeholder' => __('no maximum', 'ae-shipping-for-mandae-and-woocommerce'), 'custom_attributes' => ['data-aesfm-mascara' => 'decimal']],
            'peso_max' => ['title' => __('Maximum weight (kg)', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'text', 'default' => '', 'placeholder' => __('no limit', 'ae-shipping-for-mandae-and-woocommerce'), 'custom_attributes' => ['data-aesfm-mascara' => 'decimal']],
            'classes_modo' => ['title' => __('Shipping classes', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'select', 'default' => '', 'options' => [
                '' => __('All products', 'ae-shipping-for-mandae-and-woocommerce'), 'somente' => __('Only when every product is in the classes below', 'ae-shipping-for-mandae-and-woocommerce'), 'exceto' => __('Hide when any product is in the classes below', 'ae-shipping-for-mandae-and-woocommerce')]],
            'classes' => ['title' => __('Classes', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'multiselect', 'class' => 'wc-enhanced-select', 'default' => [], 'options' => $classes,
                'description' => $classes ? '' : esc_html__('No shipping classes created in WooCommerce → Settings → Shipping → Classes.', 'ae-shipping-for-mandae-and-woocommerce')],

            'falha_titulo' => ['title' => __('If Mandaê does not answer', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'title'],
            'sem_resposta' => ['title' => __('Behaviour', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'select', 'default' => 'esconder', 'options' => [
                'esconder' => __('Hide this service', 'ae-shipping-for-mandae-and-woocommerce'), 'fixo' => __('Show a fixed price and time', 'ae-shipping-for-mandae-and-woocommerce')],
                'desc_tip' => __('Network failure or Mandaê out of the air. A postcode Mandaê does not serve is always hidden.', 'ae-shipping-for-mandae-and-woocommerce')],
            'fixo_valor' => ['title' => __('Fixed price (R$)', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'text', 'default' => '', 'custom_attributes' => ['data-aesfm-mascara' => 'decimal']],
            'fixo_dias' => ['title' => __('Fixed time (business days)', 'ae-shipping-for-mandae-and-woocommerce'), 'type' => 'number', 'default' => '10', 'custom_attributes' => ['min' => 1, 'max' => 60, 'step' => 1]],
        ];
    }

    /* ---------------------------------------------------------------- Travas no servidor */

    /** Número digitado como "23,40", "1.234,56" ou "23.40". Fora da faixa: recusa e mantém o valor anterior. */
    private function decimal(string $k, $v, float $min, float $max, bool $vazio_ok = true): string {
        $v = trim((string) $v);
        if ($v === '') return $vazio_ok ? '' : '0';
        $n = str_contains($v, ',') ? str_replace(',', '.', str_replace('.', '', $v)) : $v;
        if (!is_numeric($n) || (float) $n < $min || (float) $n > $max) {
            /* translators: 1: field name, 2: minimum, 3: maximum */
            WC_Admin_Settings::add_error(sprintf(__('Mandaê: "%1$s" must be a number between %2$s and %3$s.', 'ae-shipping-for-mandae-and-woocommerce'), $this->instance_form_fields[$k]['title'] ?? $k, wc_format_localized_decimal($min), wc_format_localized_decimal($max)));
            return (string) $this->get_option($k, $vazio_ok ? '' : '0');
        }
        return (string) round((float) $n, 2);
    }
    public function validate_title_field($k, $v) { $v = sanitize_text_field((string) $v); return $v !== '' ? mb_substr($v, 0, 80) : 'Mandaê'; }
    public function validate_servico_field($k, $v) { return isset(aesfm_servicos()[$v]) ? $v : 'Econômico'; }
    public function validate_dias_extras_field($k, $v) { return (string) min(30, max(0, (int) $v)); }
    public function validate_fixo_dias_field($k, $v) { return (string) min(60, max(1, (int) $v)); }
    public function validate_taxa_fixa_field($k, $v) { return $this->decimal($k, $v, -1000, 1000, false); }
    public function validate_taxa_percentual_field($k, $v) { return $this->decimal($k, $v, -100, 500, false); }
    public function validate_gratis_acima_field($k, $v) { return $this->decimal($k, $v, 0, 1000000); }
    public function validate_valor_min_field($k, $v) { return $this->decimal($k, $v, 0, 1000000); }
    public function validate_valor_max_field($k, $v) { return $this->decimal($k, $v, 0, 1000000); }
    public function validate_peso_max_field($k, $v) { return $this->decimal($k, $v, 0, 1000); }
    public function validate_fixo_valor_field($k, $v) { return $this->decimal($k, $v, 0, 10000); }
    public function validate_arredondar_field($k, $v) { return in_array($v, ['', 'inteiro', '90'], true) ? $v : ''; }
    public function validate_classes_modo_field($k, $v) { return in_array($v, ['', 'somente', 'exceto'], true) ? $v : ''; }
    public function validate_sem_resposta_field($k, $v) { return in_array($v, ['esconder', 'fixo'], true) ? $v : 'esconder'; }
    public function validate_classes_field($k, $v) {
        $ok = array_map(fn($c) => $c->slug, WC()->shipping()->get_shipping_classes());
        return array_values(array_intersect(array_map('sanitize_title', (array) $v), $ok));
    }

    /* ---------------------------------------------------------------- Cotação */

    private function num(string $k): float { $v = (string) $this->get_option($k, ''); return $v === '' ? 0.0 : (float) $v; }

    /** Pacote dentro das regras desta modalidade (valor, peso, classes). */
    private function permitido(array $package): bool {
        $subtotal = $this->subtotal($package);
        if (($min = $this->num('valor_min')) > 0 && $subtotal < $min) return false;
        if (($max = $this->num('valor_max')) > 0 && $subtotal > $max) return false;
        $peso = 0.0; $classes = [];
        foreach ((array) ($package['contents'] ?? []) as $l) {
            $p = $l['data'] ?? null;
            if (!$p instanceof WC_Product || !$p->needs_shipping()) continue;
            $peso += (float) wc_get_weight((float) $p->get_weight(), 'kg') * max(1, (int) ($l['quantity'] ?? 1));
            $classes[] = (string) $p->get_shipping_class();
        }
        if (($pmax = $this->num('peso_max')) > 0 && $peso > $pmax) return false;
        $modo = (string) $this->get_option('classes_modo', '');
        $sel = (array) $this->get_option('classes', []);
        if ($modo === 'somente' && ($sel === [] || array_diff($classes, $sel))) return false;
        if ($modo === 'exceto' && array_intersect($classes, $sel)) return false;
        return true;
    }
    private function subtotal(array $package): float {
        $t = 0.0;
        foreach ((array) ($package['contents'] ?? []) as $l) $t += (float) ($l['line_total'] ?? 0) + (float) ($l['line_tax'] ?? 0);
        return $t;
    }
    private function gratis(array $package): bool {
        if (($g = $this->num('gratis_acima')) > 0 && $this->subtotal($package) >= $g) return true;
        if ($this->get_option('gratis_cupom') === 'yes') {
            foreach ((array) ($package['applied_coupons'] ?? []) as $c) {
                $cp = new WC_Coupon($c);
                if ($cp->get_id() && $cp->get_free_shipping()) return true;
            }
        }
        return false;
    }
    private function arredondar(float $v): float {
        return match ((string) $this->get_option('arredondar', '')) {
            'inteiro' => ceil($v - 0.001),
            '90' => $v <= 0 ? 0 : floor($v) + 0.9 + ($v - floor($v) > 0.9 ? 1 : 0),
            default => round($v, 2),
        };
    }

    public function calculate_shipping($package = []) {
        // A Mandaê só entrega no Brasil: zona "resto do mundo" com o método não cota para fora
        $pais = strtoupper((string) ($package['destination']['country'] ?? 'BR'));
        if (!aesfm_ativa() || ($pais !== '' && $pais !== 'BR') || !$this->permitido($package)) return;
        $servico = (string) $this->get_option('servico', 'Econômico');
        $c = aesfm_cotar($package);
        $s = $c['servicos'][aesfm_norm($servico)] ?? null;
        $fixo = false;
        if (!$s) {
            // Sem resposta (rede/instabilidade): valor fixo, se a loja quiser. CEP não atendido e produto sem medidas: some.
            $falhou = !in_array($c['erro'], ['', 'off', 'cep', 'medidas', 'vazio'], true) && aesfm_temporario((int) ($c['code'] ?? 0));
            if (!$falhou || $this->get_option('sem_resposta') !== 'fixo' || $this->num('fixo_valor') <= 0) return;
            $s = [$servico, $this->num('fixo_valor'), (int) $this->get_option('fixo_dias', 10)];
            $fixo = true;
        }
        [, $preco, $dias] = $s;
        $dias += max(0, (int) $this->get_option('dias_extras', 0));
        if (!$fixo) $preco = $preco * (1 + $this->num('taxa_percentual') / 100) + $this->num('taxa_fixa');
        $preco = $this->gratis($package) ? 0.0 : max(0.0, $this->arredondar($preco));
        $quando = aesfm_previsao($dias);
        /* translators: %d: business days */
        $prazo = sprintf(_n('up to %d business day', 'up to %d business days', $dias, 'ae-shipping-for-mandae-and-woocommerce'), $dias);
        $rate = [
            'id' => $this->get_rate_id(), 'label' => $this->title . ($this->get_option('mostrar_prazo', 'yes') === 'yes' ? ' · ' . $prazo : ''),
            'cost' => $preco, 'package' => $package,
            'meta_data' => [
                __('Estimated delivery', 'ae-shipping-for-mandae-and-woocommerce') => $quando->format('d/m/Y'),
                '_aesfm_previsao' => $quando->format('Y-m-d'), '_aesfm_dias' => $dias, '_aesfm_servico' => $servico,
            ],
        ];
        $this->add_rate((array) apply_filters('aesfm_taxa', $rate, $package, $this, $s));
    }
}
