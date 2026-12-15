// Etiquetas: botão Imprimir e impressão automática ao abrir
(function () {
  var botao = document.querySelector('.js-ae-etq-imprimir');
  if (!botao) return;
  botao.addEventListener('click', function () { window.print(); });
  // Ao trocar o tamanho (formato= na URL) não abre a impressão sozinha
  if (/[?&]formato=/.test(window.location.search)) return;
  window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 300); });
})();
