<?php
set_time_limit(0);
ignore_user_abort(false);
@ini_set('zlib.output_compression', 'Off');
@ob_implicit_flush(true);

require_once __DIR__ . '/modules/core/helpers.php';
require_once __DIR__ . '/auth/auth.php';
require_once __DIR__ . '/auth/config.php';
require_once __DIR__ . '/modules/core/Transcoder.php';
require_once __DIR__ . '/modules/core/BrowserProgressObserver.php';
require_once __DIR__ . '/modules/core/MeelCoin.php';

$transcoder = new Transcoder($conn, $_SESSION['user_id'], new BrowserProgressObserver());
register_shutdown_function([$transcoder, 'terminateAllProcesses']);
$download_link = null;
$output_filename = "";
$format = "mp3";
$alert_message = "";
$video_title = "";
$user_role = get_user_role($conn, (int)($_SESSION['user_id'] ?? 0));
$is_admin = ($user_role === 'admin');

if (isset($_POST['start_transcode'])) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $alert_message = meel_t('transcode.csrf_invalid');
    } else {
        $video_id = (int)($_POST['video_id'] ?? 0);
        $format = $_POST['format'] ?? 'mp3';

        $rateCheck = RateLimiter::check(
            'user_' . (int)($_SESSION['user_id'] ?? 0),
            'transcode',
            $user_role
        );
        if (!$rateCheck['allowed']) {
            $alert_message = meel_t('transcode.rate_limit', ['seconds' => (int)$rateCheck['retry_after']]);
        } elseif ($video_id <= 0) {
            $alert_message = meel_t('transcode.invalid_video_id');
        } else {
            $stmt_title = $conn->prepare("SELECT title FROM video WHERE id = ? LIMIT 1");
            $stmt_title->bind_param("i", $video_id);
            $stmt_title->execute();
            $title_row = $stmt_title->get_result()->fetch_assoc();
            $video_title = $title_row['title'] ?? "Video #$video_id";

            $coin_spent = false;
            $coin_cost = 0;
            if (MeelCoin::isEnabled($conn) && !$is_admin) {
                $coin_cost = MeelCoin::getTranscodeCost($conn, $user_role);
                if ($coin_cost > 0) {
                    [$ok, $err] = MeelCoin::spend($conn, (int)$_SESSION['user_id'], $coin_cost, 'transcode');
                    if (!$ok) {
                        $alert_message = $err;
                    } else {
                        $coin_spent = true;
                    }
                }
            }

            if (empty($alert_message)) {
                try {
                    $result = $transcoder->transcodeVideo($video_id, $format, $coin_cost);
                } finally {
                    $transcoder->finalizeStaleTranscodeQueue();
                }

                if ($result['status'] === 'success') {
                    $download_link = $result['download_link'];
                    $output_filename = $result['output_filename'];
                } else {
                    $alert_message = $result['msg'];
                    if ($coin_spent && $transcoder->getLastQueueId() <= 0) {
                        MeelCoin::refund($conn, (int)$_SESSION['user_id'], $coin_cost, 'transcode_refund');
                    }
                }
            }
        }
    }
}

$video_id_value = isset($_GET['id']) ? (int)$_GET['id'] : "";

$meelcoin_enabled = MeelCoin::isEnabled($conn);

if ($meelcoin_enabled) {
    if (!$is_admin) {
        MeelCoin::refill($conn, (int)$_SESSION['user_id'], $user_role);
    }
    $coin_balance = $is_admin ? -1 : MeelCoin::getBalance($conn, (int)$_SESSION['user_id']);
    $coin_max = $is_admin ? -1 : MeelCoin::getMax($conn, $user_role);
    $coin_cost = $is_admin ? 0 : MeelCoin::getTranscodeCost($conn, $user_role);
    $coin_countdown = $is_admin ? 0 : MeelCoin::getRefillCountdown($conn, (int)$_SESSION['user_id'], $user_role);
}

$format_meta = [
    'mp3' => ['label' => 'MP3', 'desc' => meel_t('transcode.format_mp3_desc'), 'color' => '#ef4444', 'dim' => 'rgba(239,68,68,.12)', 'icon' => 'music', 'textClass' => 'text-red-500'],
    'ogg' => ['label' => 'OGG', 'desc' => meel_t('transcode.format_ogg_desc'), 'color' => '#f97316', 'dim' => 'rgba(249,115,22,.12)', 'icon' => 'radio', 'textClass' => 'text-orange-500'],
    'm4a' => ['label' => 'M4A', 'desc' => meel_t('transcode.format_m4a_desc'), 'color' => '#a78bfa', 'dim' => 'rgba(167,139,250,.12)', 'icon' => 'headphones', 'textClass' => 'text-purple-400'],
];
$chosen = $format_meta[$format] ?? $format_meta['mp3'];
?>
<!DOCTYPE html>
<html lang="<?= meel_locale() ?>">

<head>
    <?php
    $_META_TITLE = meel_t('transcode.meta_title');
    $_META_DESC = meel_t('transcode.meta_desc');
    include __DIR__ . '/partials/link.php';
    $scripts_root = '';
    include __DIR__ . '/partials/scripts.php';
    ?>
    <link href="assets/css/font.css<?= meel_asset_version('assets/css/font.css') ?>" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/shared/light-theme.css?v=<?= @filemtime(__DIR__ . '/assets/css/shared/light-theme.css') ?>">
    <style>

        body::before {
            content: '';
            position: fixed;
            inset: 0;
            background-image: url("data:image/svg+xml,%3Csvg viewBox='0 0 256 256' xmlns='http://www.w3.org/2000/svg'%3E%3Cfilter id='n'%3E%3CfeTurbulence type='fractalNoise' baseFrequency='0.9' numOctaves='4' stitchTiles='stitch'/%3E%3C/filter%3E%3Crect width='100%25' height='100%25' filter='url(%23n)' opacity='0.04'/%3E%3C/svg%3E");
            pointer-events: none;
            z-index: 0;
        }

        body::after {
            content: '';
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            height: 2px;
            background: linear-gradient(90deg, transparent, #ef4444, transparent);
            z-index: 100;
            animation: glow 3s ease-in-out infinite;
        }

        .has-\[\:checked\]\:border-green-500\/40:has(:checked) {
            border-color: rgba(34, 197, 94, 0.4);
        }

        .has-\[\:checked\]\:bg-green-500\/10:has(:checked) {
            background-color: rgba(34, 197, 94, 0.1);
        }

        .group:has(:checked) .group-has-\[\:checked\]\:bg-green-500\/15 {
            background-color: rgba(34, 197, 94, 0.15);
        }

        .group:has(:checked) .group-has-\[\:checked\]\:text-green-500 {
            color: rgb(34 197 94);
        }
    </style>
</head>

<body class="bg-bg text-[#c9cdd6] font-sans min-h-screen flex flex-col relative">

    <nav class="sticky top-0 z-50 h-[52px] bg-[#080b11]/90 backdrop-blur-md border-b border-white/[.06] flex items-center px-5 gap-2.5">
        <a href="./" class="font-syne text-[13px] font-extrabold text-[#f0f2f7] no-underline tracking-[.05em]">MEeL<span class="text-red-500">.</span></a>
        <div class="w-px h-[18px] bg-white/10"></div>
        <a href="video/beranda" class="text-[11px] font-semibold text-muted no-underline transition-colors hover:text-red-500"><?= meel_te('transcode.video') ?></a>
        <span class="text-[#2c3440] text-[13px]">›</span>
        <span class="text-[11px] font-semibold text-[#f0f2f7]"><?= meel_te('transcode.transcoder') ?></span>
    </nav>

    <div class="flex-1 flex items-center justify-center p-4 md:py-12 relative z-10 w-full">
        <div class="w-full max-w-[420px] bg-card border border-white/[.06] rounded-[28px] overflow-hidden shadow-[0_32px_80px_rgba(0,0,0,.5)] animate-card-in">

            <?php if ($download_link): ?>
                <div class="p-7 pb-6 border-b border-white/[.06] flex items-start justify-between gap-3">
                    <div>
                        <div class="font-syne text-[22px] font-extrabold text-[#f0f2f7] leading-tight"><?= meel_te('transcode.ready_title_prefix') ?> <span class="text-red-500"><?= meel_te('transcode.ready_title_span') ?></span></div>
                        <div class="text-[10px] font-bold uppercase tracking-[.2em] text-muted mt-1"><?= meel_te('transcode.ready_subtitle') ?></div>
                    </div>
                    <i data-lucide="check-circle" class="w-7 h-7 text-green-500 opacity-60 flex-shrink-0 mt-1"></i>
                </div>

                <div class="p-7 pt-6 flex flex-col gap-5">
                    <div class="flex flex-col items-center gap-5 text-center py-2">
                        <div class="w-[72px] h-[72px] rounded-[22px] flex items-center justify-center animate-icon-pop" style="background:<?= $chosen['dim'] ?>;border:1px solid <?= $chosen['color'] ?>33;">
                            <i data-lucide="<?= $chosen['icon'] ?>" class="w-8 h-8" style="color:<?= $chosen['color'] ?>;"></i>
                        </div>

                        <div>
                            <div class="inline-flex items-center gap-1.5 text-[9px] font-extrabold uppercase tracking-[.18em] px-3 py-1 rounded-full" style="background:<?= $chosen['dim'] ?>;border:1px solid <?= $chosen['color'] ?>33;color:<?= $chosen['color'] ?>;">
                                <i data-lucide="file-audio" class="w-2.5 h-2.5"></i>
                                <?= $chosen['label'] ?> · <?= htmlspecialchars($chosen['desc']) ?>
                            </div>
                        </div>

                        <?php if ($video_title): ?>
                            <div class="font-syne text-[20px] font-extrabold text-[#f0f2f7] leading-snug">
                                <?= htmlspecialchars(mb_substr($video_title, 0, 40)) ?><?= mb_strlen($video_title) > 40 ? '…' : '' ?>
                            </div>
                        <?php endif; ?>
                        <div class="text-[11px] text-muted max-w-[300px] overflow-hidden text-ellipsis whitespace-nowrap">
                            <?= htmlspecialchars($output_filename) ?>
                        </div>
                    </div>

                    <a href="<?= htmlspecialchars($download_link) ?>" download="<?= htmlspecialchars(($video_title ?: pathinfo($output_filename, PATHINFO_FILENAME)) . '.' . pathinfo($output_filename, PATHINFO_EXTENSION)) ?>" class="w-full flex items-center justify-center gap-2.5 p-4 bg-green-500 text-black font-syne text-[12px] font-extrabold tracking-[.12em] uppercase rounded-xl transition-all shadow-[0_4px_20px_rgba(34,197,94,.22)] hover:bg-green-400 hover:-translate-y-[1px] hover:shadow-[0_8px_28px_rgba(34,197,94,.32)]">
                        <i data-lucide="download" class="w-[15px] h-[15px]"></i>
                        <?= meel_te('transcode.download_now') ?>
                    </a>

                    <div class="text-center">
                        <a href="transcode" class="inline-block text-[10px] font-bold uppercase tracking-[.14em] text-muted transition-colors hover:text-[#f0f2f7]">
                            <?= meel_te('transcode.transcode_another') ?>
                        </a>
                    </div>
                </div>

            <?php else: ?>
                <div class="p-7 pb-6 border-b border-white/[.06] flex items-start justify-between gap-3">
                    <div>
                        <div class="font-syne text-[22px] font-extrabold text-[#f0f2f7] leading-tight"><?= meel_te('transcode.title') ?><span class="text-red-500">.</span></div>
                        <div class="text-[10px] font-bold uppercase tracking-[.2em] text-muted mt-1"><?= meel_te('transcode.subtitle') ?></div>
                    </div>
                    <i data-lucide="wand-sparkles" class="w-7 h-7 text-red-500 opacity-40 flex-shrink-0 mt-1"></i>
                </div>

                <div class="p-7 pt-6">
                    <form method="POST" id="tc-form" onsubmit="startProcess()" class="flex flex-col gap-5">
                        <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">

                        <div class="flex flex-col gap-1.5">
                            <label class="text-[9px] font-bold uppercase tracking-[.18em] text-muted pl-0.5" for="vid-id"><?= meel_te('transcode.video_id_label') ?></label>
                            <input type="number" name="video_id" id="vid-id"
                                value="<?= htmlspecialchars($video_id_value) ?>"
                                placeholder="00" min="1" step="1"
                                oninput="this.value=this.value.replace(/[^0-9]/g,'')"
                                required
                                class="w-full bg-white/[.035] border border-white/[.08] rounded-xl px-4 py-3 text-[15px] font-bold font-syne text-[#f0f2f7] outline-none transition-all text-center tracking-[.08em] focus:border-red-500 focus:ring-[3px] focus:ring-red-500/10 placeholder:text-[#2c3440] placeholder:font-normal">
                        </div>

                        <div class="flex flex-col gap-1.5 mt-1">
                            <label class="text-[9px] font-bold uppercase tracking-[.18em] text-muted pl-0.5"><?= meel_te('transcode.format_label') ?></label>
                            <div class="grid grid-cols-3 gap-2">
                                <?php
                                $fmts = [
                                    'mp3' => [
                                        'icon' => 'music',
                                        'name' => 'MP3',
                                        'desc' => meel_t('transcode.format_mp3_card_desc'),
                                        'activeBorder' => 'has-[:checked]:border-green-500/40',
                                        'activeBg' => 'has-[:checked]:bg-green-500/10',
                                        'iconBg' => 'group-has-[:checked]:bg-green-500/15',
                                        'textActive' => 'group-has-[:checked]:text-green-500',
                                        'color' => 'text-red-500'
                                    ],
                                    'ogg' => [
                                        'icon' => 'radio',
                                        'name' => 'OGG',
                                        'desc' => meel_t('transcode.format_ogg_card_desc'),
                                        'activeBorder' => 'has-[:checked]:border-green-500/40',
                                        'activeBg' => 'has-[:checked]:bg-green-500/10',
                                        'iconBg' => 'group-has-[:checked]:bg-green-500/15',
                                        'textActive' => 'group-has-[:checked]:text-green-500',
                                        'color' => 'text-orange-500'
                                    ],
                                    'm4a' => [
                                        'icon' => 'headphones',
                                        'name' => 'M4A',
                                        'desc' => meel_t('transcode.format_m4a_card_desc'),
                                        'activeBorder' => 'has-[:checked]:border-green-500/40',
                                        'activeBg' => 'has-[:checked]:bg-green-500/10',
                                        'iconBg' => 'group-has-[:checked]:bg-green-500/15',
                                        'textActive' => 'group-has-[:checked]:text-green-500',
                                        'color' => 'text-purple-400'
                                    ],
                                ];
                                foreach ($fmts as $val => $f): ?>
                                    <label class="group flex flex-col items-center justify-center gap-2 p-3.5 rounded-2xl border border-white/[.07] bg-white/[.02] cursor-pointer transition-all hover:border-white/[.14] hover:bg-white/[.04] overflow-hidden <?= $f['activeBorder'] ?> <?= $f['activeBg'] ?>">
                                        <input type="radio" name="format" value="<?= $val ?>" class="hidden" <?= $val === 'mp3' ? 'checked' : '' ?>>

                                        <div class="w-[34px] h-[34px] rounded-[10px] flex items-center justify-center transition-all <?= $f['iconBg'] ?>">
                                            <i data-lucide="<?= $f['icon'] ?>" class="w-4 h-4 <?= $f['color'] ?>"></i>
                                        </div>
                                        <div class="font-syne text-[11px] font-extrabold tracking-[.1em] text-muted transition-colors <?= $f['textActive'] ?>"><?= $f['name'] ?></div>
                                        <div class="text-[8px] font-semibold uppercase tracking-[.1em] text-[#2c3440] text-center leading-[1.4] transition-colors"><?= nl2br($f['desc']) ?></div>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <?php if ($meelcoin_enabled): ?>
                            <div class="flex items-center justify-between gap-3 p-3 rounded-xl bg-white/[.03] border border-white/[.06]">
                                <div class="flex items-center gap-2">
                                    <div class="w-7 h-7 rounded-lg flex items-center justify-center" style="background:rgba(234,179,8,0.12);border:1px solid rgba(234,179,8,0.2);">
                                        <i data-lucide="coins" class="w-3.5 h-3.5 text-yellow-400"></i>
                                    </div>
                                    <div>
                                        <div class="text-[9px] font-bold uppercase tracking-[.15em] text-muted">MEeLCoin</div>
                                        <div id="coin-balance" class="text-[13px] font-syne font-extrabold text-yellow-400"
                                            data-coin-api="<?= htmlspecialchars(meel_base_url_path(), ENT_QUOTES) ?>/api/meelcoin"
                                            data-coin-user="<?= (int)($_SESSION['user_id'] ?? 0) ?>"
                                            <?php if (!$is_admin): ?>
                                                title="<?= $coin_balance >= $coin_max ? meel_te('transcode.coin_balance_full') : ($coin_countdown > 0 ? meel_te('transcode.coin_next_refill', ['time' => floor($coin_countdown / 3600) . 'j ' . floor(($coin_countdown % 3600) / 60) . 'm']) : meel_te('transcode.coin_refill_ready')) ?>"
                                            <?php endif; ?>
                                        ><?= $is_admin ? '∞' : $coin_balance ?></div>
                                    </div>
                                </div>
                                <?php if (!$is_admin && $coin_cost > 0): ?>
                                    <div class="text-right">
                                        <div class="text-[9px] font-bold uppercase tracking-[.15em] text-muted"><?= meel_te('transcode.coin_cost_label') ?></div>
                                        <div class="text-[13px] font-syne font-extrabold text-orange-400"><?= $coin_cost ?></div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>

                        <div id="progress-strip" class="hidden w-full h-[3px] bg-white/5 rounded-full overflow-hidden">
                            <div class="h-full w-0 bg-gradient-to-r from-red-500 to-red-400 rounded-full animate-indeterminate"></div>
                        </div>

                        <button type="submit" name="start_transcode" id="btn-submit" class="w-full flex items-center justify-center gap-2 p-3.5 bg-red-500 text-white font-syne text-[12px] font-extrabold tracking-[.12em] uppercase rounded-xl transition-all shadow-[0_4px_20px_rgba(239,68,68,.22)] hover:bg-red-400 hover:-translate-y-[1px] hover:shadow-[0_8px_28px_rgba(239,68,68,.32)]">
                            <i data-lucide="zap" class="w-3.5 h-3.5"></i>
                            <?= meel_te('transcode.start_process') ?>
                        </button>
                    </form>
                </div>

            <?php endif; ?>
            <div class="h-px bg-white/[.06]"></div>
            <div class="p-4 pb-5 flex items-center justify-center gap-5">
                <a href="video/beranda" class="text-[10px] font-bold uppercase tracking-[.14em] text-muted no-underline transition-colors hover:text-[#f0f2f7]"><?= meel_te('transcode.video') ?></a>
                <a href="music/beranda" class="text-[10px] font-bold uppercase tracking-[.14em] text-muted no-underline transition-colors hover:text-[#f0f2f7]"><?= meel_te('transcode.music') ?></a>
                <a href="./" class="text-[10px] font-bold uppercase tracking-[.14em] text-red-500 no-underline transition-colors hover:text-red-400"><?= meel_te('transcode.portal') ?></a>
            </div>
        </div>
    </div>

    <?php include __DIR__ . '/partials/footer.php'; ?>
    <script>
        if (typeof lucide !== 'undefined' && typeof lucide.createIcons === 'function') {
            lucide.createIcons();
        }

        <?php if ($alert_message !== ""): ?>
            meelAlertRedirect({
                title: 'Transcode',
                text: <?= json_encode($alert_message) ?>,
                icon: 'warning',
                redirectUrl: 'transcode.php<?= $video_id_value ? "?id=$video_id_value" : "" ?>'
            });
        <?php endif; ?>

        function startProcess() {
            const btn = document.getElementById('btn-submit');
            const progress = document.getElementById('progress-strip');

            if (progress) progress.classList.remove('hidden');

            if (btn) {
                btn.innerHTML = '<div class="w-3.5 h-3.5 border-2 border-white/30 border-t-white rounded-full animate-spin"></div> ' + <?= json_encode(meel_t('transcode.processing'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
                btn.classList.add('opacity-60', 'pointer-events-none');
            }
        }
    </script>
</body>

</html>

<!-- reference build: MEeL-C6H9N3O3 [f2e62cbc6a728cfb] -->
