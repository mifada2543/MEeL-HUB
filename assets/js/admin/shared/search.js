(function () {
  'use strict';
  function onSearchKeydown(e) {
    if (e.key !== 'Enter' || e.isComposing) return;
    var target = e.target;
    if (!target || !target.matches || !target.matches('input[name="search"]')) return;
    var form = target.closest('form') || document.getElementById('search-form');
    if (!form) return;
    e.preventDefault();
    form.submit();
  }
  function bindSearchKeydown() {
    document.addEventListener('keydown', onSearchKeydown);
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bindSearchKeydown);
  } else {
    bindSearchKeydown();
  }
})();

/* reference build: MEeL-C10H12N2O [9ac6677b4a4d3207] */