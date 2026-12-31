<?php
/* reference build: MEeL-C8H11NO2 [5904e16f0be1ebca] */
if (function_exists('detectProtocol')) {
    $_head_proto = detectProtocol();
} else {
    $_head_proto = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https'
        : (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https' ? 'https'
        : (!empty($_SERVER['HTTP_CF_VISITOR']) && ($cf = @json_decode($_SERVER['HTTP_CF_VISITOR'], true)) && !empty($cf['scheme']) && $cf['scheme'] === 'https' ? 'https'
        : 'http'));
}
$_head_host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$_head_base = $_head_proto . '://' . $_head_host;
$_head_root_path = str_replace('\\', '/', dirname(__DIR__));
$_head_doc_root = str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? '/');
$_head_root_rel = str_replace(rtrim($_head_doc_root, '/'), '', $_head_root_path);
$_head_root = $_head_proto . '://' . $_head_host . rtrim($_head_root_rel, '/\\');
$_META_TITLE = $_META_TITLE ?? (function_exists('meel_t') ? meel_t('common.meta.hub_title') : 'MEeL | Media Hub');
$_META_DESC = $_META_DESC ?? (function_exists('meel_t') ? meel_t('common.meta.hub_desc') : 'Platform Media Hub Pribadi untuk Streaming Video, Musik, dan E-Book.');
$_META_IMAGE = $_META_IMAGE ?? $_head_root . '/assets/og-image.png';
$_META_IMAGE_ALT = $_META_IMAGE_ALT ?? (function_exists('meel_t') ? meel_t('common.meta.hub_image_alt') : 'MEeL — Media Hub pribadi untuk streaming video, musik, buku digital, dan cloud drive');
$_META_IMAGE_W = $_META_IMAGE_W ?? '1200';
$_META_IMAGE_H = $_META_IMAGE_H ?? '630';
$_META_TYPE = $_META_TYPE ?? 'website';
$_META_URL = $_META_URL ?? $_head_base . ($_SERVER['REQUEST_URI'] ?? '/');
$_META_SITE_NAME = $_META_SITE_NAME ?? 'MEeL';
$_META_LOCALE = $_META_LOCALE ?? ((function_exists('meel_locale') && meel_locale() === 'en') ? 'en_US' : 'id_ID');
$_META_TWITTER_SITE = $_META_TWITTER_SITE ?? '@meel_hub';
$_META_THEME_COLOR = $_META_THEME_COLOR ?? '#05070c';
$_META_ROBOTS = $_META_ROBOTS ?? 'index, follow';
$_META_CANONICAL = $_META_CANONICAL ?? $_META_URL;
$_META_EXTRA = $_META_EXTRA ?? '';
$_e_title = htmlspecialchars($_META_TITLE, ENT_QUOTES, 'UTF-8');
$_e_desc = htmlspecialchars($_META_DESC, ENT_QUOTES, 'UTF-8');
$_e_image = htmlspecialchars($_META_IMAGE, ENT_QUOTES, 'UTF-8');
$_e_image_alt = htmlspecialchars($_META_IMAGE_ALT, ENT_QUOTES, 'UTF-8');
$_e_image_w = htmlspecialchars($_META_IMAGE_W, ENT_QUOTES, 'UTF-8');
$_e_image_h = htmlspecialchars($_META_IMAGE_H, ENT_QUOTES, 'UTF-8');
$_e_url = htmlspecialchars($_META_URL, ENT_QUOTES, 'UTF-8');
$_e_site = htmlspecialchars($_META_SITE_NAME, ENT_QUOTES, 'UTF-8');
$_e_locale = htmlspecialchars($_META_LOCALE, ENT_QUOTES, 'UTF-8');
$_e_twitter = htmlspecialchars($_META_TWITTER_SITE, ENT_QUOTES, 'UTF-8');
$_e_canonical = htmlspecialchars($_META_CANONICAL, ENT_QUOTES, 'UTF-8');
$_e_theme = htmlspecialchars($_META_THEME_COLOR, ENT_QUOTES, 'UTF-8');
$_e_robots = htmlspecialchars($_META_ROBOTS, ENT_QUOTES, 'UTF-8');
?>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<script>
(function(){
  try {
    var t = localStorage.getItem('meel_theme');
    if (t === 'light' || t === 'dark') {
      document.documentElement.setAttribute('data-theme', t);
      if (t === 'dark') document.documentElement.classList.add('dark');
      else document.documentElement.classList.remove('dark');
    } else {
      document.documentElement.setAttribute('data-theme', 'dark');
      document.documentElement.classList.add('dark');
    }
  } catch(e) {
    document.documentElement.setAttribute('data-theme', 'dark');
    document.documentElement.classList.add('dark');
  }
})();
</script>
<script>
(function(){
  try {
    var l = localStorage.getItem('meel_lang');
    if (l !== 'id' && l !== 'en') return;
    var c = document.cookie.match(/(?:^|; )meel_lang=([^;]*)/);
    if (c && decodeURIComponent(c[1]) === l) return;
    document.cookie = 'meel_lang=' + l + ';path=' + <?= json_encode('/' . trim(str_replace('\\', '/', $_head_root_rel), '/')) ?> + ';max-age=31536000;SameSite=Lax';
  } catch(e) {}
})();
</script>
<title><?= $_e_title ?></title>
<meta name="description" content="<?= $_e_desc ?>">
<meta name="robots" content="<?= $_e_robots ?>">
<meta name="theme-color" content="<?= $_e_theme ?>">
<link rel="canonical" href="<?= $_e_canonical ?>">
<meta property="og:title" content="<?= $_e_title ?>">
<meta property="og:description" content="<?= $_e_desc ?>">
<meta property="og:image" content="<?= $_e_image ?>">
<meta property="og:image:alt" content="<?= $_e_image_alt ?>">
<meta property="og:image:width" content="<?= $_e_image_w ?>">
<meta property="og:image:height" content="<?= $_e_image_h ?>">
<meta property="og:url" content="<?= $_e_url ?>">
<meta property="og:type" content="<?= htmlspecialchars($_META_TYPE, ENT_QUOTES, 'UTF-8') ?>">
<meta property="og:site_name" content="<?= $_e_site ?>">
<meta property="og:locale" content="<?= $_e_locale ?>">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="<?= $_e_title ?>">
<meta name="twitter:description" content="<?= $_e_desc ?>">
<meta name="twitter:image" content="<?= $_e_image ?>">
<meta name="twitter:image:alt" content="<?= $_e_image_alt ?>">
<?php if (!empty($_META_TWITTER_SITE)): ?>
<meta name="twitter:site" content="<?= $_e_twitter ?>">
<?php endif; ?>
<link rel="manifest" href="<?= $_head_root ?>/assets/manifest.json">
<link rel="icon" type="image/png" sizes="32x32" href="<?= $_head_root ?>/assets/MEeL.png">
<link rel="icon" type="image/png" sizes="16x16" href="<?= $_head_root ?>/assets/MEeL.png">
<link rel="apple-touch-icon" sizes="180x180" href="<?= $_head_root ?>/assets/MEeL-180.png">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="MEeL">
<script type="application/ld+json">
<?php if (isset($_META_JSONLD) && is_array($_META_JSONLD)): ?>
<?= json_encode($_META_JSONLD, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) ?>
<?php else: ?>
{
  "@context": "https://schema.org",
  "@type": "WebPage",
  "name": <?= json_encode($_META_TITLE, JSON_UNESCAPED_UNICODE) ?>,
  "description": <?= json_encode($_META_DESC, JSON_UNESCAPED_UNICODE) ?>,
  "url": <?= json_encode($_META_URL, JSON_UNESCAPED_SLASHES) ?>,
  "image": <?= json_encode($_META_IMAGE, JSON_UNESCAPED_SLASHES) ?>,
  "inLanguage": <?= json_encode((function_exists('meel_locale') && meel_locale() === 'en') ? 'en-US' : 'id-ID') ?>,
  "isAccessibleForFree": true,
  "potentialAction": {
    "@type": "SearchAction",
    "target": {
      "@type": "EntryPoint",
      "urlTemplate": "<?= $_head_root ?>/search?q={search_term_string}"
    },
    "query-input": "required name=search_term_string"
  }
}
<?php endif; ?>
</script>
<script>
if ('serviceWorker' in navigator) {
    const swUrl = (<?= json_encode(rtrim($_head_root_rel, '/')) ?> || '') + '/sw.js';
    window.addEventListener('load', function() {
        navigator.serviceWorker.register(swUrl, { updateViaCache: 'none' }).then(function(reg) {
            reg.update().catch(function() {
            });

            reg.addEventListener('updatefound', function() {
                const installing = reg.installing || reg.waiting;
                if (!installing) return;
                installing.addEventListener('statechange', function() {
                    if (this.state === 'installed' && navigator.serviceWorker.controller) {
                        sessionStorage.setItem('meel_pwa_update', '1');
                    }
                });
            });
        }).catch(function(err) {
            console.warn('[PWA] Registration failed:', err.message);
        });
    });
    navigator.serviceWorker.addEventListener('controllerchange', function() {
        var meelSwTryReload = function() {
            if (!sessionStorage.getItem('meel_pwa_update')) return;
            var v = document.querySelector('video');
            var playing = !!(v && !v.paused && !v.ended);
            var mini = !!document.getElementById('mini-player-shell');
            if (document.hidden || playing || mini) {
                document.addEventListener('visibilitychange', function h() {
                    var v2 = document.querySelector('video');
                    if (!document.hidden && !(v2 && !v2.paused && !v2.ended) && !document.getElementById('mini-player-shell')) {
                        document.removeEventListener('visibilitychange', h);
                        meelSwTryReload();
                    }
                });
                document.addEventListener('pause', function h2() {
                    document.removeEventListener('pause', h2);
                    meelSwTryReload();
                }, true);
                return;
            }
            sessionStorage.removeItem('meel_pwa_update');
            window.location.reload();
        };
        meelSwTryReload();
    });
}
</script>
<script>window.MEEL_BASE = <?= json_encode(rtrim($_head_root_rel, '/')) ?>;window.MEEL_CSRF = <?= json_encode($_SESSION['csrf_token'] ?? '', JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
<?php if (function_exists('meel_i18n_script')): ?><?php meel_i18n_script(['common', 'js']); ?><?php endif; ?>
<?php $__head_is_arcade = str_contains((string) ($_SERVER['PHP_SELF'] ?? ''), '/arcade/'); ?>
<script src="<?= rtrim($_head_root_rel, '/') ?>/assets/js/shared/i18n.js?v=<?= @filemtime(__DIR__ . '/../assets/js/shared/i18n.js') ?>"<?= $__head_is_arcade ? ' defer' : '' ?>></script>
<?= $_META_EXTRA ?>
<?php
unset(
    $_head_proto, $_head_host, $_head_base,
    $_head_root_path, $_head_doc_root, $_head_root_rel, $_head_root,
    $_META_TITLE, $_META_DESC, $_META_IMAGE, $_META_IMAGE_ALT, $_META_IMAGE_W, $_META_IMAGE_H,
    $_META_TYPE, $_META_URL, $_META_SITE_NAME, $_META_LOCALE,
    $_META_TWITTER_SITE, $_META_THEME_COLOR, $_META_ROBOTS, $_META_CANONICAL,
    $_META_JSONLD, $_META_EXTRA,
    $_e_title, $_e_desc, $_e_image, $_e_image_alt, $_e_image_w, $_e_image_h,
    $_e_url, $_e_site, $_e_locale, $_e_twitter, $_e_canonical, $_e_theme, $_e_robots
);
?>
