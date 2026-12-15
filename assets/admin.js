/* AE Shipping for Mandaê: travas de digitação, campos por ambiente e cópia da URL do webhook */
(function () {
  var mascaras = {
    cep: function (v) { var d = v.replace(/\D/g, '').slice(0, 8); return d.length > 5 ? d.slice(0, 5) + '-' + d.slice(5) : d; },
    decimal: function (v) { return v.replace(/[^\d,.]/g, '').slice(0, 12); },
    'decimal-sinal': function (v) { var s = v.trim().charAt(0) === '-' ? '-' : ''; return s + v.replace(/[^\d,.]/g, '').slice(0, 12); },
    prefixo: function (v) { return v.toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 10); },
    id: function (v) { return v.replace(/[^A-Za-z0-9-]/g, '').slice(0, 64); },
    meta: function (v) { return v.replace(/[^A-Za-z0-9_\-:.]/g, '').slice(0, 100); },
    cnpj: function (v) {
      // CNPJ numérico ou alfanumérico (letras só nas 12 primeiras posições)
      var d = v.toUpperCase().replace(/[^0-9A-Z]/g, '').slice(0, 14), p = [d.slice(0, 2), d.slice(2, 5), d.slice(5, 8), d.slice(8, 12), d.slice(12)];
      return p[0] + (p[1] ? '.' + p[1] : '') + (p[2] ? '.' + p[2] : '') + (p[3] ? '/' + p[3] : '') + (p[4] ? '-' + p[4] : '');
    }
  };
  var aplicar = function (raiz) {
    (raiz || document).querySelectorAll('[data-aesfm-mascara]').forEach(function (i) {
      if (i.dataset.aesfmOk) return;
      i.dataset.aesfmOk = '1';
      var f = mascaras[i.getAttribute('data-aesfm-mascara')];
      if (f) i.addEventListener('input', function () { var v = f(i.value); if (v !== i.value) i.value = v; });
    });
  };
  aplicar();
  // Modal de configuração do método na zona de entrega é montado depois: aplica as travas quando aparecer
  new MutationObserver(function () { aplicar(); }).observe(document.body, { childList: true, subtree: true });

  /* Mostra só as credenciais do ambiente escolhido, as medidas padrão só quando usadas e os status só no modo "status" */
  var linha = function (el) { return el ? el.closest('tr') : null; };
  var alternar = function (seletor, mostrar) { document.querySelectorAll(seletor).forEach(function (el) { var tr = linha(el); if (tr) tr.style.display = mostrar ? '' : 'none'; }); };
  var amb = document.getElementById('woocommerce_aesfm_ambiente');
  var sem = document.getElementById('woocommerce_aesfm_sem_medidas');
  var modo = document.getElementById('woocommerce_aesfm_envio_auto');
  var atualizar = function () {
    if (amb) { alternar('.aesfm-amb--sandbox', amb.value === 'sandbox'); alternar('.aesfm-amb--producao', amb.value === 'producao'); }
    if (sem) alternar('.aesfm-padrao', sem.value === 'padrao');
    if (modo) alternar('#woocommerce_aesfm_status_enviar', modo.value === 'status');
  };
  [amb, sem, modo].forEach(function (el) { if (el) el.addEventListener('change', atualizar); });
  if (window.jQuery) window.jQuery(modo).on('change', atualizar);
  atualizar();

  /* Etapas da configuração: uma por vez; lembra a última aberta (inclusive depois de salvar) */
  var abas = document.querySelectorAll('.aesfm-etapa'), paineis = document.querySelectorAll('.aesfm-etapa-painel');
  if (abas.length && paineis.length) {
    document.documentElement.classList.add('aesfm-js');
    var chave = 'aesfmEtapa';
    var abrir = function (k) {
      var achou = false;
      paineis.forEach(function (p) { var on = p.getAttribute('data-etapa') === k; p.classList.toggle('is-ativa', on); achou = achou || on; });
      if (!achou) return abrir(paineis[0].getAttribute('data-etapa'));
      abas.forEach(function (a) { var on = a.getAttribute('data-etapa') === k; a.classList.toggle('nav-tab-active', on); a.setAttribute('aria-current', on ? 'step' : 'false'); });
      try { sessionStorage.setItem(chave, k); } catch (e) {}
    };
    abas.forEach(function (a) { a.addEventListener('click', function (e) { e.preventDefault(); abrir(a.getAttribute('data-etapa')); }); });
    var inicial = (location.hash.match(/^#aesfm-etapa-(\w+)/) || [])[1];
    try { inicial = inicial || sessionStorage.getItem(chave); } catch (e) {}
    if (!inicial) { var pend = document.querySelector('.aesfm-etapa.is-pendente'); inicial = pend ? pend.getAttribute('data-etapa') : ''; }
    abrir(inicial || paineis[0].getAttribute('data-etapa'));
    // Campo com erro do navegador numa etapa escondida: abre a etapa dele
    document.addEventListener('invalid', function (e) { var p = e.target.closest && e.target.closest('.aesfm-etapa-painel'); if (p && !p.classList.contains('is-ativa')) abrir(p.getAttribute('data-etapa')); }, true);
  }

  /* Segredo salvo: o campo mostra a máscara; ao entrar, seleciona tudo para colar por cima */
  document.querySelectorAll('.aesfm-segredo').forEach(function (i) {
    var mascara = i.value;
    if (!mascara) return;
    i.addEventListener('focus', function () { if (i.value === mascara) i.select(); });
    i.addEventListener('input', function () { if (i.value !== mascara && i.type !== 'password') i.type = 'password'; if (i.value === '') { i.type = 'text'; } });
    i.addEventListener('blur', function () { if (i.value === '') { i.value = mascara; i.type = 'text'; } });
  });

  /* Copiar URL do webhook */
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-aesfm-copiar]');
    if (!b) return;
    var t = b.getAttribute('data-aesfm-copiar'), txt = b.textContent;
    var ok = function () { b.textContent = b.getAttribute('data-ok') || txt; setTimeout(function () { b.textContent = txt; }, 1800); };
    if (navigator.clipboard) navigator.clipboard.writeText(t).then(ok);
  });
})();
