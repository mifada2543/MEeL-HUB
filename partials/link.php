<?php
$_META_TITLE = $_META_TITLE ?? 'MEeL | Media Hub';
$_META_DESC = $_META_DESC ?? '';
include __DIR__ . '/head.php';

require_once __DIR__ . '/../modules/core/base_url.php';
$__link_base = meel_base_url_path();

$__meel_self = $_SERVER['PHP_SELF'] ?? '';
$__meel_is_arcade = str_contains($__meel_self, '/arcade/');
$__meel_is_admin = str_contains($__meel_self, '/admin/');
$__meel_theme_ok = !$__meel_is_arcade;
?>
<?php $__tailwind_css = $__meel_is_arcade
    ? '/arcade/assets/css/tailwind-arcade.min.css'
    : '/assets/css/tailwind.min.css'; ?>
<link href="<?= $__link_base . $__tailwind_css ?>" rel="stylesheet">
<?php if ($__meel_theme_ok): ?>
<link rel="stylesheet" href="<?= $__link_base ?>/assets/css/shared/theme-tokens.css?v=<?= @filemtime(__DIR__ . '/../assets/css/shared/theme-tokens.css') ?>">
<?php endif; ?>
<?php if ($__meel_is_arcade): ?>
<style><?= file_get_contents(__DIR__ . '/../arcade/assets/css/arcade-theme.css') ?></style>
<?php endif; ?>
<script>
window.__meelLucideQueue = [];
window.__meelLucideStub = {
  createIcons: function () {
    window.__meelLucideQueue.push(Array.prototype.slice.call(arguments));
  }
};
window.lucide = window.__meelLucideStub;
</script>
<script src="<?= $__link_base ?>/assets/js/compatibilitas/lucide.js" defer fetchpriority="low"></script>
<script>
(function () {
  function flush() {
    if (!window.lucide || window.lucide === window.__meelLucideStub) return;
    var q = window.__meelLucideQueue || [];
    window.__meelLucideQueue = [];
    for (var i = 0; i < q.length; i++) {
      try { window.lucide.createIcons.apply(window.lucide, q[i]); } catch (e) {}
    }
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', flush);
  } else {
    flush();
  }
})();
</script>
<?php if ($__meel_theme_ok): ?>
<script src="<?= $__link_base ?>/assets/js/shared/theme.js?v=<?= @filemtime(__DIR__ . '/../assets/js/shared/theme.js') ?>"></script>
<?php endif; ?>
<?php unset($__link_base, $__meel_self, $__meel_is_arcade, $__meel_is_admin, $__meel_theme_ok); ?>
<script>
(function(){var ow=console.warn;console.warn=function(){if(arguments[0]&&typeof arguments[0]==='string'&&arguments[0].startsWith('JQMIGRATE'))return;return ow.apply(console,arguments)};})();
</script>
<?php unset($__link_base);

/* reference build: MEeL-C5H5N5O [5aa97c8f9a536eaf] */
?>
