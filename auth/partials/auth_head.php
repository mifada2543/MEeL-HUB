<?php
require_once __DIR__ . '/../../modules/core/helpers/i18n.php';
$auth_extra_style = $auth_extra_style ?? '';
$auth_extra_head = $auth_extra_head ?? '';
$auth_og_image = (function_exists('detectProtocol') ? detectProtocol() : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . (function_exists('base_url') ? base_url('/assets/og-image.png') : '/assets/og-image.png');
?>
<!DOCTYPE html>
<html lang="<?= meel_locale() ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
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
    <meta name="description" content="<?= htmlspecialchars($auth_description ?? '') ?>">
    <meta property="og:title" content="<?= htmlspecialchars($auth_og_title ?? '') ?>">
    <meta property="og:description" content="<?= htmlspecialchars($auth_og_desc ?? '') ?>">
    <meta property="og:image" content="<?= htmlspecialchars($auth_og_image, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:image:alt" content="<?= htmlspecialchars($auth_og_title ?? 'MEeL') ?>">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:url" content="<?= (function_exists('detectProtocol') ? detectProtocol() : ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') ? 'https' : 'http')) . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $_SERVER['REQUEST_URI'] ?>">
    <meta property="og:type" content="website">
    <meta name="twitter:card" content="summary_large_image">
    <title><?= htmlspecialchars($auth_title ?? '') ?></title>
    <link rel="icon" type="image/png" href="../assets/MEeL.png">
    <link href="../assets/css/tailwind.min.css<?= meel_asset_version('assets/css/tailwind.min.css') ?>" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/shared/theme-tokens.css?v=<?= @filemtime(__DIR__ . '/../../assets/css/shared/theme-tokens.css') ?>">
    <link rel="stylesheet" href="../assets/css/shared/light-theme.css?v=<?= @filemtime(__DIR__ . '/../../assets/css/shared/light-theme.css') ?>">
    <script src="../assets/js/compatibilitas/lucide.js<?= meel_asset_version('assets/js/compatibilitas/lucide.js') ?>"></script>
    <?php if (function_exists('meel_i18n_script')) meel_i18n_script(['common', 'js']); ?>
    <script src="../assets/js/shared/i18n.js<?= meel_asset_version('assets/js/shared/i18n.js') ?>"></script>
    <link rel="stylesheet" href="../assets/css/auth/base.css?v=<?= @filemtime(__DIR__ . '/../../assets/css/auth/base.css') ?>">
    <style><?= $auth_extra_style ?></style>
    <?= $auth_extra_head ?>
</head>

<body class="text-gray-200 min-h-screen flex items-center justify-center p-4">
<?php include __DIR__ . '/../../partials/skip-link.php'; ?>
<!-- reference build: MEeL-C10H12N2O [c3c199622369f514] -->
