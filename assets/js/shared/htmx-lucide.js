/* Render ikon lucide setelah swap htmx.*/
(function () {
  function renderIcons(scope) {
    if (typeof lucide === 'undefined' || !lucide || !lucide.createIcons) return;
    if (scope) {
      lucide.createIcons({}, scope);
    } else {
      lucide.createIcons();
    }
  }
  renderIcons();
  document.addEventListener('htmx:afterOnLoad', function (e) {
    renderIcons((e.detail && e.detail.target) || document.body);
  });
})();
/* reference build: MEeL-C3H7NO2S [1d53d43664654045] */