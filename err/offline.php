<?php /* reference build: MEeL-C4H9NO2 [9f12ede6c379eda8] */ ?>
<?php require_once __DIR__ . '/../modules/core/helpers/i18n.php'; ?>
<!DOCTYPE html>
<html lang="<?= meel_locale() ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Offline — MEeL</title>
    <meta name="theme-color" content="#05070c">
    <script>
        (function() {
            var t = null;
            try { t = localStorage.getItem('meel_theme'); } catch (e) {}
            var light = (t === 'light');
            document.documentElement.setAttribute('data-theme', light ? 'light' : 'dark');
            if (light) {
                document.documentElement.classList.remove('dark');
            } else {
                document.documentElement.classList.add('dark');
            }
            var m = document.querySelector('meta[name="theme-color"]');
            if (m) { m.setAttribute('content', light ? '#fafafa' : '#05070c'); }
        })();
    </script>
    <link rel="stylesheet" href="../assets/css/err/offline.css?v=<?= filemtime(__DIR__ . '/../assets/css/err/offline.css') ?>">
</head>
<body>
    <div class="container">
        <span class="icon">📡</span>
        <div class="status">
            <span class="dot"></span>
            Offline Mode
        </div>
        <h1><?= meel_te('errors.offline.heading') ?></h1>
        <p>
            <?= meel_te('errors.offline.desc') ?><br>
            <?= meel_te('errors.offline.hint') ?>
        </p>
        <a href="javascript:location.reload()" class="btn btn-primary"><?= meel_te('errors.offline.retry') ?></a>
        <a href="../" class="btn" style="margin-left:0.5rem"><?= meel_te('errors.home') ?></a>
        <div class="footer">MEeL &mdash; Media Hub Platform</div>
    </div>
</body>
</html>
