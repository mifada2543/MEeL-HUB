<?php
/**
 * @var \mysqli $conn
 * @var System $sys
 * @var \mysqli_result $banned_ips
 * @var \mysqli_result $all_users
 * @var \mysqli_result $top_media
 * @var \mysqli_result $pending_users
 * @var \mysqli_result $result_monitor
 * @var array<string,mixed> $stats
 * @var int $needs_repair_count
 * @var array<int,array<string,mixed>> $needs_repair_videos
 * @var array<string,mixed> $server_stats
 * @var array<string,mixed> $orphans
 * @var int $variants_kept
 * @var int $variants_bytes
 * @var array<int,mixed> $chart_activity
 * @var float $ssd_free
 * @var float $ssd_used
 * @var float $ssd_total
 * @var float $hdd_free
 * @var float $hdd_used
 * @var float $hdd_total
 * @var float $p_vid
 * @var float $sz_vid
 * @var float $p_mus
 * @var float $sz_mus
 * @var float $p_book
 * @var float $sz_book
 * @var float $p_drive
 * @var float $sz_d_prv
 * @var float $sz_d_pub
 * @var int|null $orphan_checked_at
 */
include __DIR__ . '/../auth/config.php';
include __DIR__ . '/../auth/auth.php';
include_once __DIR__ . '/../modules/core/helpers.php';
include_once __DIR__ . '/../modules/core/activity_logger.php';
include_once __DIR__ . '/../modules/core/GarbageCollector.php';
include_once __DIR__ . '/../modules/auth/RateLimiter.php';
require_admin($conn);
define('MEEL_ADMIN_CONTEXT', true);
include __DIR__ . '/../controllers/admin/admin_actions.php';
include __DIR__ . '/../controllers/admin/admin_data.php';
require_once __DIR__ . '/../modules/core/MeelCoin.php';
GarbageCollector::cleanGuests($conn);
GarbageCollector::cleanChessRoomsIfEnabled($conn);
?>
<!DOCTYPE html>
<html lang="<?= meel_locale() ?>">

<head>
    <?php
    $_META_TITLE = 'MEeL | Admin Sistem';
    $_META_DESC = 'Panel administrasi MEeL untuk mengelola konten, pengguna, dan monitoring server.';
    include __DIR__ . '/../partials/link.php';
    $scripts_root = '../';
    include __DIR__ . '/../partials/scripts.php';
    ?>
    <?php meel_css_links('admin', '../assets/css/admin'); ?>
    <link rel="stylesheet" href="../assets/css/admin/index.css?v=<?= filemtime(__DIR__ . '/../assets/css/admin/index.css') ?>">
    <script defer src="../assets/js/compatibilitas/chart.umd.min.js<?= meel_asset_version('assets/js/compatibilitas/chart.umd.min.js') ?>"></script>
</head>

<body class="text-gray-300 font-sans min-h-screen">
    <?php
    $is_admin = true;
    $page_title = 'Dasbor';
    $media_type = 'dashboard';
    $back_url = '../';
    include __DIR__ . '/header-admin.php';
    ?>
    <div class="max-w-5xl mx-auto px-4 md:px-8 py-8">
        <div class="flex items-center gap-4 mb-8">
            <div class="w-12 h-12 rounded-2xl bg-orange-500/15 border border-orange-500/25 flex items-center justify-center shrink-0">
                <i data-lucide="activity" class="w-5 h-5 text-orange-500"></i>
            </div>
            <div>
                <h1 class="text-2xl font-extrabold text-white leading-tight"><?= meel_te('admin.index_page.title') ?></h1>
                <p class="text-[10px] font-bold uppercase tracking-widest text-gray-400 mt-1"><?= meel_te('admin.index_page.subtitle') ?></p>
            </div>
        </div>
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-8">
            <div class="glass rounded-3xl lg:col-span-2 flex flex-col md:flex-row divide-y md:divide-y-0 md:divide-x divide-gray-700">
                <div class="p-8 md:w-5/12 flex flex-col justify-center">
                    <h3 class="text-sm font-bold text-gray-400 uppercase mb-4 tracking-wider"><?= meel_te('admin.index_page.ssd_storage') ?></h3>
                    <div class="flex items-baseline gap-2 mb-4">
                        <span class="text-5xl font-black text-white"><?= number_format($ssd_free, 1) ?></span>
                        <span class="text-lg font-bold text-gray-400"><?= meel_te('admin.index_page.gb_free') ?></span>
                    </div>
                    <p class="text-xs text-gray-400 uppercase font-bold tracking-widest"><?= meel_te('admin.index_page.usage') ?> <?= number_format($ssd_used, 1) ?> / <?= number_format($ssd_total, 1) ?> GB</p>
                </div>
                <div class="p-8 md:w-7/12">
                    <div class="flex justify-between items-center mb-6">
                        <h3 class="text-sm font-bold text-gray-400 uppercase tracking-wider"><?= meel_te('admin.index_page.media_storage') ?></h3>
                        <div class="flex items-baseline gap-2">
                            <span class="text-3xl font-black text-white"><?= number_format($hdd_free, 1) ?></span>
                            <span class="text-sm font-bold text-gray-400"><?= meel_te('admin.index_page.gb_free') ?></span>
                        </div>
                    </div>
                    <div class="space-y-5">
                        <div>
                            <h4 class="text-sm font-bold text-red-500 mb-1"><?= meel_te('admin.index_page.video') ?></h4>
                            <div class="w-full bg-white/5 h-2 rounded-full overflow-hidden">
                                <div class="bg-red-500 h-full rounded-full" style="width:<?= $p_vid ?>%"></div>
                            </div>
                            <p class="text-[11px] text-gray-400 font-medium"><?= meel_te('admin.index_page.size') ?> <?= number_format($sz_vid, 2) ?> GB</p>
                        </div>
                        <div>
                            <h4 class="text-sm font-bold text-orange-500 mb-1"><?= meel_te('admin.index_page.music') ?></h4>
                            <div class="w-full bg-white/5 h-2 rounded-full overflow-hidden">
                                <div class="bg-orange-500 h-full rounded-full" style="width:<?= $p_mus ?>%"></div>
                            </div>
                            <p class="text-[11px] text-gray-400 font-medium"><?= meel_te('admin.index_page.size') ?> <?= number_format($sz_mus, 2) ?> GB</p>
                        </div>
                        <div>
                            <h4 class="text-sm font-bold text-green-500 mb-1"><?= meel_te('admin.index_page.books') ?></h4>
                            <div class="w-full bg-white/5 h-2 rounded-full overflow-hidden">
                                <div class="bg-green-500 h-full rounded-full" style="width:<?= $p_book ?>%"></div>
                            </div>
                            <p class="text-[11px] text-gray-400 font-medium"><?= meel_te('admin.index_page.size') ?> <?= number_format($sz_book, 2) ?> GB</p>
                        </div>
                        <div>
                            <h4 class="text-sm font-bold text-blue-500 mb-1"><?= meel_te('admin.index_page.drive') ?></h4>
                            <div class="w-full bg-white/5 h-2 rounded-full overflow-hidden">
                                <div class="bg-blue-500 h-full rounded-full" style="width:<?= $p_drive ?>%"></div>
                            </div>
                            <p class="text-[11px] text-gray-400 font-medium"><?= meel_te('admin.index_page.public') ?> <?= number_format($sz_d_pub, 2) ?> GB | <?= meel_te('admin.index_page.private') ?> <?= number_format($sz_d_prv, 2) ?> GB</p>
                        </div>
                    </div>
                </div>
            </div>
            <div class="glass p-6 rounded-3xl lg:col-span-1 flex flex-col justify-between border border-white/5">
                <div>
                    <div class="flex items-center gap-2 mb-4">
                        <i data-lucide="bar-chart-3" class="w-3.5 h-3.5 text-blue-400"></i>
                        <h3 class="text-[10px] font-black text-gray-400 uppercase tracking-widest"><?= meel_te('admin.index_page.global_analytics') ?></h3>
                    </div>
                    <div class="space-y-3 mb-6">
                        <div class="flex justify-between items-center text-[11px]">
                            <span class="text-gray-400"><?= meel_te('admin.index_page.total_views') ?></span>
                            <span class="text-white font-mono font-bold"><?= number_format($stats['total_views']) ?></span>
                        </div>
                        <div class="flex justify-between items-center text-[11px]">
                            <span class="text-gray-400"><?= meel_te('admin.index_page.total_likes') ?></span>
                            <span class="text-green-500 font-mono font-bold">+<?= number_format($stats['total_likes']) ?></span>
                        </div>
                        <div class="flex justify-between items-center text-[11px]">
                            <span class="text-gray-400"><?= meel_te('admin.index_page.total_dislikes') ?></span>
                            <span class="text-red-500 font-mono font-bold">-<?= number_format($stats['total_dislikes']) ?></span>
                        </div>
                    </div>
                    <div class="pt-4 border-t border-white/5">
                        <p class="text-[9px] font-black text-gray-600 uppercase mb-3 tracking-tighter"><?= meel_te('admin.index_page.most_viewed') ?></p>
                        <div class="space-y-2">
                            <?php
                            $top_picks = ['video' => null, 'music' => null];
                            while ($tm = $top_media->fetch_assoc()) {
                                if (array_key_exists($tm['type'], $top_picks) && $top_picks[$tm['type']] === null) {
                                    $top_picks[$tm['type']] = $tm;
                                }
                                if ($top_picks['video'] !== null && $top_picks['music'] !== null) {
                                    break;
                                }
                            }
                            foreach ($top_picks as $type => $tm):
                                if ($tm === null) continue;
                                $link = ($type == 'video') ? base_url('/video/watch?v=') : base_url('/music/watch?v=');
                                $color = ($type == 'video') ? "text-red-500" : "text-orange-500";
                                $icon = ($type == 'video') ? "play-circle" : "music-2";
                            ?>
                                <a href="<?= $link . $tm['id'] ?>" class="flex items-center gap-3 p-2 rounded-xl bg-white/[0.02] hover:bg-white/5 border border-white/5 transition-all group" title="Lihat konten populer ini">
                                    <div class="p-2 bg-gray-800 rounded-lg group-hover:scale-110 transition-transform">
                                        <i data-lucide="<?= $icon ?>" class="w-3.5 h-3.5 <?= $color ?>"></i>
                                    </div>
                                    <div class="flex-1 min-w-0">
                                        <p class="text-[10px] font-bold text-white truncate group-hover:text-blue-400"><?= htmlspecialchars($tm['title']) ?></p>
                                        <div class="flex items-center gap-2">
                                            <span class="text-[8px] uppercase font-black <?= $color ?>"><?= $type ?></span>
                                            <span class="text-[8px] text-gray-600 font-mono"><?= number_format($tm['views']) ?> Views</span>
                                        </div>
                                    </div>
                                </a>
                            <?php endforeach; ?>
                        </div>
                        <a href="stats" class="flex items-center justify-center gap-2 mt-3 p-2 rounded-xl bg-white/[0.02] hover:bg-white/5 border border-white/5 transition-all group text-center" title="<?= meel_te('admin.index_page.view_all_stats_title') ?>">
                            <i data-lucide="bar-chart-2" class="w-3 h-3 text-gray-400 group-hover:text-blue-400 transition-colors"></i>
                            <span class="text-[9px] font-bold text-gray-400 group-hover:text-blue-400 uppercase tracking-widest transition-colors"><?= meel_te('admin.index_page.view_all_stats') ?></span>
                        </a>
                    </div>
                </div>

            </div>
        </div>
        <div class="glass p-6 rounded-3xl mb-8">
            <div class="flex items-center gap-2 mb-6">
                <i data-lucide="cpu" class="w-4 h-4 text-cyan-400"></i>
                <h3 class="text-[10px] font-black text-gray-400 uppercase tracking-widest">Server Stats — <?= htmlspecialchars($server_stats['info']['hostname'] ?? meel_t('admin.index_page.unknown')) ?></h3>
                <span id="stats-live" class="flex items-center gap-1.5 text-[8px] font-black uppercase tracking-widest text-green-500 bg-green-500/10 border border-green-500/25 px-2 py-1 rounded-lg" title="<?= meel_te('admin.index_page.live_title') ?>">
                    <span class="h-1.5 w-1.5 rounded-full bg-green-500 animate-pulse"></span>
                    Live
                </span>
                <span id="stats-updated" class="text-[8px] text-gray-600 font-mono"></span>
                <label class="flex items-center gap-1.5 text-[8px] font-bold uppercase tracking-widest text-gray-400 cursor-pointer" title="<?= meel_te('admin.index_page.poll_interval_title') ?>">
                    <i data-lucide="timer" class="w-3 h-3 text-cyan-400"></i>
                    Polling
                    <select id="stats-poll-interval" class="bg-gray-800/80 text-gray-300 text-[9px] font-bold uppercase tracking-widest border border-white/10 rounded-lg px-1.5 py-1 outline-none focus:border-cyan-500 cursor-pointer">
                        <option value="1000">1s</option>
                        <option value="3000" selected>3s</option>
                        <option value="5000">5s</option>
                        <option value="10000">10s</option>
                    </select>
                </label>
                <span class="ml-auto text-[8px] text-gray-600 font-mono">Waktu Nyala: <span id="stat-uptime"><?= $server_stats['uptime']['text'] ?></span></span>
            </div>
            <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
                <?php
                $cpu_color = $server_stats['cpu']['usage_perc'] > 80 ? 'red' : ($server_stats['cpu']['usage_perc'] > 50 ? 'yellow' : 'green');
                $ram_color = $server_stats['ram']['usage_perc'] > 80 ? 'red' : ($server_stats['ram']['usage_perc'] > 50 ? 'yellow' : 'blue');
                $swap_color = $server_stats['swap']['usage_perc'] > 50 ? 'red' : 'blue-dark';
                $net_rx = $server_stats['network']['rx'];
                $net_tx = $server_stats['network']['tx'];
                $net_fmt = function ($bytes) {
                    if ($bytes >= 1073741824) return round($bytes / 1073741824, 2) . ' GB';
                    if ($bytes >= 1048576) return round($bytes / 1048576, 2) . ' MB';
                    if ($bytes >= 1024) return round($bytes / 1024, 2) . ' KB';
                    return $bytes . ' B';
                };
                $stat_cards = [
                    [
                        'id' => 'cpu',
                        'label' => 'CPU Load',
                        'value' => $server_stats['cpu']['load_1m'],
                        'sub' => $server_stats['cpu']['cores'] . ' Cores • ' . $server_stats['cpu']['usage_perc'] . '%',
                        'icon' => 'cpu',
                        'color' => $cpu_color,
                        'bar' => $server_stats['cpu']['usage_perc'],
                    ],
                    [
                        'id' => 'ram',
                        'label' => 'RAM Usage',
                        'value' => $net_fmt($server_stats['ram']['used']),
                        'sub' => $net_fmt($server_stats['ram']['total']) . ' Total • ' . $server_stats['ram']['usage_perc'] . '%',
                        'icon' => 'memory-stick',
                        'color' => $ram_color,
                        'bar' => $server_stats['ram']['usage_perc'],
                    ],
                    [
                        'id' => 'swap',
                        'label' => 'Swap',
                        'value' => $net_fmt($server_stats['swap']['used']),
                        'sub' => $net_fmt($server_stats['swap']['total']) . ' Total • ' . $server_stats['swap']['usage_perc'] . '%',
                        'icon' => 'hard-drive',
                        'color' => $swap_color,
                        'bar' => $server_stats['swap']['usage_perc'],
                    ],
                    [
                        'id' => 'net',
                        'label' => 'Network',
                        'value' => '↓ —',
                        'sub' => '↑ —',
                        'icon' => 'network',
                        'color' => 'blue',
                        'bar' => 0,
                    ],
                ];
                /* reference build: MEeL-C10H12N2O [def968f48f9a8de4] */
                foreach ($stat_cards as $c):
                    $bar_color = match ($c['color']) {
                        'red' => 'bg-red-500',
                        'yellow' => 'bg-yellow-500',
                        'green' => 'bg-green-500',
                        'cyan' => 'bg-cyan-500',
                        'blue' => 'bg-blue-500',
                        'blue-dark' => 'bg-blue-800',
                        default => 'bg-gray-500',
                    };
                    $text_color = match ($c['color']) {
                        'red' => 'text-red-400',
                        'yellow' => 'text-yellow-400',
                        'green' => 'text-green-400',
                        'cyan' => 'text-cyan-400',
                        'blue' => 'text-blue-400',
                        'blue-dark' => 'text-blue-400',
                        default => 'text-gray-400',
                    };
                ?>
                    <div class="bg-white/[0.02] border border-white/5 rounded-2xl p-4<?= $c['id'] === 'net' ? ' md:col-span-4' : '' ?>">
                        <div class="flex items-center gap-2 mb-3">
                            <i data-lucide="<?= $c['icon'] ?>" id="stat-<?= $c['id'] ?>-icon" class="w-3.5 h-3.5 <?= $text_color ?>"></i>
                            <span class="text-[9px] font-bold text-gray-400 uppercase tracking-widest"><?= $c['label'] ?></span>
                            <?php if ($c['id'] === 'net'): ?>
                                <span id="stat-net-ping" class="ml-auto text-[9px] font-mono font-bold text-gray-400" title="<?= meel_te('admin.index_page.ping_title') ?>">—</span>
                            <?php endif; ?>
                        </div>
                        <p id="stat-<?= $c['id'] ?>-value" class="text-xl font-black text-white mb-1"><?= $c['value'] ?></p>
                        <p id="stat-<?= $c['id'] ?>-sub" class="text-[10px] text-gray-400 font-medium mb-3" <?= $c['id'] === 'net' ? ' title="Total: ↓ ' . $net_fmt($net_rx) . ' / ↑ ' . $net_fmt($net_tx) . '"' : '' ?>><?= $c['sub'] ?></p>
                        <?php if ($c['id'] !== 'net'): ?>
                            <div class="w-full bg-white/5 h-2 rounded-full overflow-hidden">
                                <div id="stat-<?= $c['id'] ?>-bar" class="<?= $bar_color ?> h-full rounded-full transition-all" style="width:<?= $c['bar'] ?>%"></div>
                            </div>
                        <?php endif; ?>
                        <?php if ($c['id'] === 'net'): ?>

                            <div class="h-24 mt-2">
                                <canvas id="netChart"></canvas>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="flex flex-wrap gap-4 text-[10px]">
                <span class="text-gray-400"><span class="text-gray-400 font-bold">OS:</span> <?= htmlspecialchars($server_stats['info']['os']) ?></span>
                <span class="text-gray-600">•</span>
                <span class="text-gray-400"><span class="text-gray-400 font-bold">Kernel:</span> <?= htmlspecialchars($server_stats['info']['kernel']) ?></span>
                <span class="text-gray-600">•</span>
                <span class="text-gray-400"><span class="text-gray-400 font-bold">PHP:</span> <?= $server_stats['info']['php_version'] ?></span>
                <span class="text-gray-600">•</span>
                <span class="text-gray-400"><span class="text-gray-400 font-bold">Rata-rata Beban:</span> <span id="stat-load"><?= $server_stats['cpu']['load_1m'] ?> / <?= $server_stats['cpu']['load_5m'] ?> / <?= $server_stats['cpu']['load_15m'] ?></span></span>
                <span class="text-gray-600">•</span>
                <span class="text-gray-400"><span class="text-gray-400 font-bold">Processes:</span> <span id="stat-procs"><?= $server_stats['info']['processes'] ?></span></span>
            </div>
        </div>
        <div class="glass p-6 rounded-3xl mb-8">
            <div class="flex items-center gap-2 mb-4">
                <i data-lucide="trending-up" class="w-4 h-4 text-emerald-400"></i>
                <h3 class="text-[10px] font-black text-gray-400 uppercase tracking-widest"><?= meel_te('admin.index_page.activity_7d') ?></h3>
            </div>
            <div class="h-48">
                <canvas id="activityChart"></canvas>
            </div>
        </div>
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-8">
            <?php
            $cards = [
                ['label' => meel_t('admin.index_page.card_video'), 'val' => $stats['video'], 'icon' => 'video', 'color' => 'text-red-500'],
                ['label' => meel_t('admin.index_page.card_music'), 'val' => $stats['music'], 'icon' => 'music', 'color' => 'text-orange-500'],
                ['label' => meel_t('admin.index_page.card_books'), 'val' => $stats['books'], 'icon' => 'book-open', 'color' => 'text-blue-500'],
                ['label' => meel_t('admin.index_page.card_pending'), 'val' => $stats['pending'], 'icon' => 'user-plus', 'color' => 'text-yellow-500']
            ];
            foreach ($cards as $c): ?>
                <div class="glass p-4 rounded-2xl border-l-4 border-gray-700">
                    <p class="text-[9px] font-bold text-gray-400 uppercase mb-1"><?= $c['label'] ?></p>
                    <div class="flex items-center justify-between"><span class="text-xl font-bold text-white"><?= $c['val'] ?></span><i data-lucide="<?= $c['icon'] ?>" class="w-4 h-4 <?= $c['color'] ?> opacity-50"></i></div>
                </div>
            <?php endforeach; ?>
        </div>
        <div class="glass p-6 rounded-3xl mb-8" id="video_repair">
            <div class="flex items-center gap-2 mb-4">
                <i data-lucide="wrench" class="w-4 h-4 text-yellow-400"></i>
                <h3 class="text-xs font-bold text-yellow-400 uppercase tracking-widest"><?= meel_te('admin.index_page.video_repair') ?></h3>
                <span class="ml-auto text-[10px] font-black text-white bg-yellow-500/15 border border-yellow-500/25 px-2 py-1 rounded-lg"><?= (int)($needs_repair_count ?? 0) ?></span>
            </div>
            <?php if (!empty($needs_repair_videos)): ?>
                <ul class="space-y-2">
                    <?php foreach ($needs_repair_videos as $repair_video): ?>
                        <?php $repair_id = (int)($repair_video['id'] ?? 0); ?>
                        <li class="flex items-center gap-3 p-3 rounded-xl bg-white/[0.02] border border-white/5">
                            <i data-lucide="alert-triangle" class="w-3.5 h-3.5 text-yellow-500 shrink-0"></i>
                            <div class="flex-1 min-w-0">
                                <p class="text-[11px] font-bold text-white truncate" title="<?= htmlspecialchars((string)($repair_video['title'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string)($repair_video['title'] ?? ''), ENT_QUOTES, 'UTF-8') ?></p>
                                <p class="text-[9px] text-gray-500">
                                    <?= meel_te('admin.index_page.encode') ?> <?= htmlspecialchars((string)($repair_video['encode_status'] ?? 'ok'), ENT_QUOTES, 'UTF-8') ?>
                                    <?= meel_te('admin.index_page.request') ?> <?= htmlspecialchars((string)($repair_video['repair_request_status'] ?? 'idle'), ENT_QUOTES, 'UTF-8') ?>
                                </p>
                                <?php if (!empty($repair_video['repair_note'])): ?>
                                    <p class="text-[9px] text-gray-500 truncate" title="<?= htmlspecialchars((string)$repair_video['repair_note'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string)$repair_video['repair_note'], ENT_QUOTES, 'UTF-8') ?></p>
                                <?php endif; ?>
                            </div>
                            <a href="verify-video.php?id=<?= $repair_id ?>" class="text-[9px] font-bold uppercase tracking-wider text-yellow-400 hover:text-white border border-yellow-500/25 hover:bg-yellow-500/10 px-3 py-1.5 rounded-lg transition-all" title="<?= meel_te('admin.index_page.verify_title') ?>"><?= meel_te('admin.index_page.verify') ?></a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <p class="text-xs text-green-500 font-bold uppercase tracking-widest flex items-center gap-2"><i data-lucide="check-circle" class="w-4 h-4"></i> <?= meel_te('admin.index_page.no_video_repair') ?></p>
            <?php endif; ?>
        </div>
        <div class="grid grid-cols-2 md:grid-cols-3 gap-4 mb-8">
            <a href="user-management" class="admin-shortcut-card border-blue-500/20 hover:border-blue-500/40" title="<?= meel_te('admin.index_page.users_card_title') ?>">
                <div class="admin-shortcut-icon" style="background:rgba(59,130,246,0.12);border:1px solid rgba(59,130,246,0.25);">
                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#3b82f6" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                        <circle cx="9" cy="7" r="4"></circle>
                        <path d="M23 21v-2a4 4 0 0 0-3-3.87"></path>
                        <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
                    </svg>
                </div>
                <div>
                    <h4><?= meel_te('admin.index_page.users_card') ?></h4>
                    <p><?= meel_te('admin.index_page.users_card_desc') ?></p>
                </div>
            </a>
            <a href="meelcoin" class="admin-shortcut-card border-yellow-500/20 hover:border-yellow-500/40" title="<?= meel_te('admin.index_page.coin_card_title') ?>">
                <div class="admin-shortcut-icon" style="background:rgba(234,179,8,0.12);border:1px solid rgba(234,179,8,0.25);">
                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#eab308" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="12" cy="12" r="10"></circle>
                        <path d="M16 8h-6a2 2 0 1 0 0 4h4a2 2 0 1 1 0 4H8"></path>
                        <path d="M12 18V6"></path>
                    </svg>
                </div>
                <div>
                    <h4><?= meel_te('admin.index_page.coin_card') ?></h4>
                    <p><?= meel_te('admin.index_page.coin_card_desc') ?></p>
                </div>
            </a>
            <a href="activity-log" class="admin-shortcut-card border-purple-500/20 hover:border-purple-500/40" title="<?= meel_te('admin.index_page.log_card_title') ?>">
                <div class="admin-shortcut-icon" style="background:rgba(168,85,247,0.12);border:1px solid rgba(168,85,247,0.25);">
                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#a855f7" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <polyline points="22 12 18 12 15 21 9 3 6 12 2 12"></polyline>
                    </svg>
                </div>
                <div>
                    <h4><?= meel_te('admin.index_page.log_card') ?></h4>
                    <p><?= meel_te('admin.index_page.log_card_desc') ?></p>
                </div>
            </a>
            <a href="mfa-reset" class="admin-shortcut-card border-cyan-500/20 hover:border-cyan-500/40" title="<?= meel_te('admin.index_page.mfa_card_title') ?>">
                <div class="admin-shortcut-icon" style="background:rgba(6,182,212,0.12);border:1px solid rgba(6,182,212,0.25);">
                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#06b6d4" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
                        <path d="m9 12 2 2 4-4"></path>
                    </svg>
                </div>
                <div>
                    <h4><?= meel_te('admin.index_page.mfa_card') ?></h4>
                    <p><?= meel_te('admin.index_page.mfa_card_desc') ?></p>
                </div>
            </a>
            <a href="chat" class="admin-shortcut-card border-emerald-500/20 hover:border-emerald-500/40" title="<?= meel_te('admin.index_page.chat_card_title') ?>">
                <div class="admin-shortcut-icon" style="background:rgba(16,185,129,0.12);border:1px solid rgba(16,185,129,0.25);">
                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#10b981" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path>
                    </svg>
                </div>
                <div>
                    <h4><?= meel_te('admin.index_page.chat_card') ?></h4>
                    <p><?= meel_te('admin.index_page.chat_card_desc') ?></p>
                </div>
            </a>
            <a href="modules" class="admin-shortcut-card border-pink-500/20 hover:border-pink-500/40" title="<?= meel_te('admin.index_page.modules_card_title') ?>">
                <div class="admin-shortcut-icon" style="background:rgba(236,72,153,0.12);border:1px solid rgba(236,72,153,0.25);">
                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#ec4899" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <rect x="3" y="3" width="7" height="7"></rect>
                        <rect x="14" y="3" width="7" height="7"></rect>
                        <rect x="14" y="14" width="7" height="7"></rect>
                        <rect x="3" y="14" width="7" height="7"></rect>
                    </svg>
                </div>
                <div>
                    <h4><?= meel_te('admin.index_page.modules_card') ?></h4>
                    <p><?= meel_te('admin.index_page.modules_card_desc') ?></p>
                </div>
            </a>
        </div>
        <div class="glass p-6 rounded-3xl mb-8" id="system_check">
            <?php if (isset($_GET['status']) && $_GET['status'] === 'cleaned'): ?>
                <?php
                $clean_deleted = (int)($_GET['deleted'] ?? 0);
                $clean_failed = (int)($_GET['failed'] ?? 0);
                ?>
                <?php if ($clean_failed > 0): ?>
                    <div class="bg-yellow-500/10 border border-yellow-500/20 p-3 rounded-xl mb-4 flex items-center gap-2" id="orphan-clean-msg">
                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#eab308" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="shrink-0">
                            <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path>
                            <line x1="12" y1="9" x2="12" y2="13"></line>
                            <line x1="12" y1="17" x2="12.01" y2="17"></line>
                        </svg>
                        <span class="text-[10px] font-bold text-yellow-400"><?= meel_te('admin.index_page.orphan_clean_partial', ['deleted' => $clean_deleted, 'failed' => $clean_failed]) ?></span>
                    </div>
                <?php elseif ($clean_deleted > 0): ?>
                    <div class="bg-green-500/10 border border-green-500/20 p-3 rounded-xl mb-4 flex items-center gap-2" id="orphan-clean-msg">
                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#22c55e" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="shrink-0">
                            <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path>
                            <polyline points="22 4 12 14.01 9 11.01"></polyline>
                        </svg>
                        <span class="text-[10px] font-bold text-green-400"><?= meel_te('admin.index_page.orphan_clean_done', ['deleted' => $clean_deleted]) ?></span>
                    </div>
                <?php else: ?>
                    <div class="bg-blue-500/10 border border-blue-500/20 p-3 rounded-xl mb-4 flex items-center gap-2" id="orphan-clean-msg">
                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#3b82f6" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="shrink-0">
                            <circle cx="12" cy="12" r="10"></circle>
                            <line x1="12" y1="16" x2="12" y2="12"></line>
                            <line x1="12" y1="8" x2="12.01" y2="8"></line>
                        </svg>
                        <span class="text-[10px] font-bold text-blue-400"><?= meel_te('admin.index_page.orphan_none') ?></span>
                    </div>
                <?php endif; ?>
                <script>
                    setTimeout(function() {
                        var el = document.getElementById('orphan-clean-msg');
                        if (el) {
                            el.style.transition = 'opacity 0.4s';
                            el.style.opacity = '0';
                            setTimeout(function() {
                                el.remove();
                            }, 400);
                        }
                    }, 5000);
                </script>
            <?php endif; ?>
            <?php if (isset($_GET['msg']) && $_GET['msg'] === 'Orphan_Rechecked'): ?>
                <div class="bg-green-500/10 border border-green-500/20 p-3 rounded-xl mb-4 flex items-center gap-2" id="orphan-recheck-msg">
                    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#22c55e" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="shrink-0">
                        <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path>
                        <polyline points="22 4 12 14.01 9 11.01"></polyline>
                    </svg>
                    <span class="text-[10px] font-bold text-green-400"><?= meel_te('admin.index_page.orphan_rechecked') ?></span>
                </div>
                <script>
                    setTimeout(function() {
                        var el = document.getElementById('orphan-recheck-msg');
                        if (el) el.remove();
                    }, 4000);
                </script>
            <?php endif; ?>
            <div class="flex items-center gap-3 mb-4">
                <h3 class="text-xs font-bold text-gray-400 uppercase"><?= meel_te('admin.index_page.db_sync') ?></h3>
                <span class="text-[9px] text-gray-600 font-mono" title="<?= meel_te('admin.index_page.cache_title') ?>"><?= meel_te('admin.index_page.checked_at') ?> <?= $orphan_checked_at ? date('d/m/Y H:i:s', $orphan_checked_at) : '—' ?></span>
                <form method="POST" class="ml-auto">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <button type="submit" name="recheck_orphans" value="1" class="text-[9px] border border-white/10 text-gray-400 px-2.5 py-1 rounded-lg hover:bg-white/5 hover:text-white font-bold uppercase tracking-wider cursor-pointer" title="<?= meel_te('admin.index_page.recheck_title') ?>"><?= meel_te('admin.index_page.recheck') ?></button>
                </form>
            </div>
            <?php if (count($orphans) > 0): ?>
                <div class="bg-red-500/10 border border-red-500/20 p-4 rounded-2xl">
                    <p class="text-xs text-red-400 mb-2"><?= meel_te('admin.index_page.orphans_found', ['n' => count($orphans)]) ?></p>
                    <ul class="text-[9px] font-mono text-gray-400 max-h-24 overflow-y-auto mb-4"><?php foreach ($orphans as $o): ?><li>- <?= htmlspecialchars((string) $o, ENT_QUOTES, 'UTF-8') ?></li><?php endforeach; ?></ul>
                    <form method="POST"><input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>"><input type="hidden" name="files_to_delete" value='<?= htmlspecialchars((string) json_encode($orphans, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8') ?>'> <button name="clean_orphans" class="bg-red-600 text-white text-[10px] font-bold px-4 py-2 rounded-xl hover:bg-red-700 transition-all uppercase" title="<?= meel_te('admin.index_page.clean_orphans_title') ?>"><?= meel_te('admin.index_page.clean_orphans') ?></button></form>
                </div>
            <?php else: ?>
                <p class="text-xs text-green-500 font-bold uppercase tracking-widest flex items-center gap-2"><i data-lucide="check-circle" class="w-4 h-4"></i> <?= meel_te('admin.index_page.all_synced') ?></p>
            <?php endif; ?>
            <?php if ((int)($variants_kept ?? 0) > 0): ?>
                <p class="text-[9px] text-gray-600 font-mono mt-2 flex items-center gap-1.5" title="<?= meel_te('admin.index_page.variants_title') ?>">
                    <i data-lucide="layers" class="w-3 h-3 shrink-0"></i>
                    <span><?= (int)$variants_kept ?> <?= meel_te('admin.index_page.variants_before') ?><?= isset($net_fmt) ? $net_fmt((int)$variants_bytes) : number_format((int)$variants_bytes / 1048576, 2) . ' MB' ?><?= meel_te('admin.index_page.variants_after') ?></span>
                </p>
            <?php endif; ?>
        </div>
        <div class="glass rounded-3xl overflow-hidden shadow-2xl mb-8" id="queues">
            <div class="p-6 border-b border-white/5 justify-between flex items-center">
                <div class="flex items-center gap-2">
                    <i data-lucide="server" class="w-5 h-5 text-purple-500"></i>
                    <h3 class="text-xs font-bold text-purple-500 uppercase"><?= meel_te('admin.index_page.active_tasks') ?></h3>
                </div>
                <form method="POST" onsubmit="return meelConfirmForm(event, { title: <?= htmlspecialchars(json_encode(meel_t('admin.index_page.clean_queues_confirm_title')), ENT_QUOTES, 'UTF-8') ?>, text: <?= htmlspecialchars(json_encode(meel_t('admin.index_page.clean_queues_confirm_text')), ENT_QUOTES, 'UTF-8') ?>, confirmButtonText: <?= htmlspecialchars(json_encode(meel_t('admin.index_page.clean_queues_confirm_button')), ENT_QUOTES, 'UTF-8') ?> });">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <button type="submit" name="clean_stuck_queues" value="1" class="flex items-center gap-2 text-[9px] bg-purple-600/10 text-purple-400 border border-purple-500/20 px-3 py-1.5 rounded-xl hover:bg-purple-600 hover:text-white transition-all font-bold uppercase cursor-pointer" title="<?= meel_te('admin.index_page.clean_queues_title') ?>">
                        <i data-lucide="refresh-cw" class="w-3 h-3"></i>
                        <?= meel_te('admin.index_page.clean_queues') ?>
                    </button>
                </form>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-white/[0.02] text-gray-400 uppercase text-[9px] font-black tracking-widest">
                        <tr>
                            <th class="py-3 px-6"><?= meel_te('admin.index_page.col_task_id') ?></th>
                            <th class="py-3 px-4"><?= meel_te('admin.index_page.col_user') ?></th>
                            <th class="py-3 px-4"><?= meel_te('admin.index_page.col_type') ?></th>
                            <th class="py-3 px-4"><?= meel_te('admin.index_page.col_status') ?></th>
                            <th class="py-3 px-6 text-right"><?= meel_te('admin.index_page.col_started') ?></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-800">
                        <?php
                        $active_queues = $sys->getActiveQueues();
                        if (!empty($active_queues)):
                            foreach ($active_queues as $q):
                        ?>
                                <tr class="hover:bg-white/[0.02] transition-colors">
                                    <td class="py-4 px-6 font-mono text-gray-400">#<?= $q['id'] ?></td>
                                    <td class="py-4 px-4 font-bold text-white"><?= htmlspecialchars($q['username'] ?? meel_t('admin.index_page.unknown')) ?></td>
                                    <td class="py-4 px-4">
                                        <span class="px-2 py-0.5 rounded text-[9px] font-bold uppercase <?= $q['task_type'] === 'download' ? 'bg-blue-500/20 text-blue-400' : 'bg-orange-500/20 text-orange-400' ?>">
                                            <?= htmlspecialchars($q['task_type'], ENT_QUOTES, 'UTF-8') ?>
                                        </span>
                                    </td>
                                    <td class="py-4 px-4 text-yellow-500 font-bold uppercase text-[10px]"><?= htmlspecialchars($q['status'], ENT_QUOTES, 'UTF-8') ?></td>

                                    <td class="py-4 px-6 text-right">
                                        <div class="flex items-center justify-end gap-3">
                                            <span class="text-gray-400 font-mono text-[10px]"><?= $q['created_at'] ?></span>

                                            <form method="POST" class="m-0" onsubmit="return meelConfirmForm(event, { title: <?= htmlspecialchars(json_encode(meel_t('admin.index_page.force_stop_confirm_title')), ENT_QUOTES, 'UTF-8') ?>, text: <?= htmlspecialchars(json_encode(meel_t('admin.index_page.force_stop_confirm_text')), ENT_QUOTES, 'UTF-8') ?>, confirmButtonText: <?= htmlspecialchars(json_encode(meel_t('admin.index_page.force_stop_confirm_button')), ENT_QUOTES, 'UTF-8') ?> });">
                                                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                                <input type="hidden" name="queue_id" value="<?= $q['id'] ?>">
                                                <input type="hidden" name="task_type" value="<?= $q['task_type'] ?>">

                                                <button type="submit" name="force_stop_queue" value="1" title="<?= meel_te('admin.index_page.force_stop') ?>" class="text-red-500 hover:text-white bg-red-500/10 hover:bg-red-600 border border-red-500/30 rounded p-1.5 transition-all flex items-center justify-center cursor-pointer">
                                                    <i data-lucide="x" class="w-3 h-3"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php
                            endforeach;
                        else:
                            ?>
                            <tr>
                                <td colspan="5" class="py-6 text-center text-gray-400 text-xs italic"><?= meel_te('admin.index_page.no_processes') ?></td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <script>
        var activityData = <?= json_encode($chart_activity) ?>;
        var serverStatsUrl = <?= json_encode(base_url('/api/server-stats')) ?>;
        var serverStatsSseUrl = <?= json_encode(base_url('/api/server-stats-sse')) ?>;
    </script>
    <script src="../assets/js/admin/shared/modal.js?v=<?= filemtime(__DIR__ . '/../assets/js/admin/shared/modal.js') ?>"></script>
    <script src="../assets/js/admin/shared/hover-effects.js?v=<?= filemtime(__DIR__ . '/../assets/js/admin/shared/hover-effects.js') ?>"></script>
    <script src="../assets/js/admin/shared/search.js?v=<?= filemtime(__DIR__ . '/../assets/js/admin/shared/search.js') ?>"></script>
    <script src="../assets/js/shared/format-helpers.js?v=<?= meel_asset_version('assets/js/shared/format-helpers.js') ?>"></script>
    <script src="../assets/js/admin/index.js?v=<?= filemtime(__DIR__ . '/../assets/js/admin/index.js') ?>"></script>
</body>

</html>
