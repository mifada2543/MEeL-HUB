<?php
require_once __DIR__ . '/modules/core/helpers.php';
include __DIR__ . '/auth/config.php';
$back_url = meel_back_url('index.php', [
    'profile/edit',
    'edit-music',
    'edit-video',
    'lrc-editor',
    'auth/login',
    'auth/register',
    'profile/manage',
    'profile/notification',
]);
?>
<!DOCTYPE html>
<html lang="<?= meel_locale() ?>">

<head>
    <?php
    $_META_TITLE = meel_t('introduction.meta.title');
    $_META_DESC = meel_t('introduction.meta.desc');
    include __DIR__ . '/partials/link.php';
    $scripts_root = '';
    include __DIR__ . '/partials/scripts.php';
    ?>
    <link rel="stylesheet" href="assets/css/introduction.css<?= meel_asset_version('assets/css/introduction.css') ?>">
    <link rel="stylesheet" href="assets/css/shared/light-theme.css?v=<?= @filemtime(__DIR__ . '/assets/css/shared/light-theme.css') ?>">
</head>

<body>
    <?php include __DIR__ . '/partials/skip-link.php'; ?>
    <div id="reading-progress"></div>
    <button id="hamburger" onclick="toggleSidebar()" aria-label="<?= meel_te('introduction.sidebar.menu_aria') ?>" title="<?= meel_te('introduction.sidebar.menu_title') ?>">
        <i data-lucide="menu"></i>
    </button>
    <div id="sidebar-overlay" onclick="toggleSidebar()"></div>
    <aside class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <a href="<?= htmlspecialchars($back_url) ?>" class="back-link">
                <div class="back-icon">
                    <i data-lucide="home" style="width:16px;height:16px;color:#8b93a1;"></i>
                </div>
                <div>
                    <div class="brand-title">MEeL <span>Guide</span></div>
                    <div class="brand-sub"><?= meel_te('introduction.sidebar.help_center') ?></div>
                </div>
            </a>
        </div>
        <nav class="sidebar-nav">
            <div class="nav-section-label"><?= meel_te('introduction.sidebar.section') ?></div>
            <button class="nav-btn active-video" id="nav-video" onclick="showGuide('video', this)" title="<?= meel_te('introduction.sidebar.video_title') ?>">
                <div class="nav-btn-icon">
                    <i data-lucide="play-square" style="width:15px;height:15px;color:#ef4444;"></i>
                </div>
                <span class="nav-btn-label"><?= meel_te('introduction.sidebar.video') ?></span>
            </button>
            <button class="nav-btn" id="nav-music" onclick="showGuide('music', this)" title="<?= meel_te('introduction.sidebar.music_title') ?>">
                <div class="nav-btn-icon">
                    <i data-lucide="music-2" style="width:15px;height:15px;color:#f97316;"></i>
                </div>
                <span class="nav-btn-label"><?= meel_te('introduction.sidebar.music') ?></span>
            </button>
        </nav>
        <div class="sidebar-footer">
            <div class="version-chip">
                <i data-lucide="book-open" style="width:10px;height:10px;"></i>
                MEeL Docs
            </div>
        </div>
    </aside>
    <main class="main">
        <div class="main-inner">
            <div id="guide-video" class="guide-section active">
                <div class="guide-header">
                    <div class="guide-eyebrow"><?= meel_te('introduction.eyebrow') ?></div>
                    <h1 class="guide-title"><?= meel_t('introduction.video.title') ?></h1>
                    <p class="guide-desc"><?= meel_te('introduction.video.desc') ?></p>
                </div>
                <div class="content-card">
                    <div class="content-card-header">
                        <div class="card-header-icon" style="background:rgba(239,68,68,.12);border:1px solid rgba(239,68,68,.2);">
                            <i data-lucide="layout-grid" style="width:14px;height:14px;color:#ef4444;"></i>
                        </div>
                        <div>
                            <div class="card-header-title"><?= meel_te('introduction.heading.home') ?></div>
                            <div class="card-header-sub"><?= meel_te('introduction.video.index_sub') ?></div>
                        </div>
                    </div>
                    <div class="screenshot-wrap">
                        <img src="assets/img/screen-video-library.webp" alt="<?= meel_te('introduction.alt.video_home') ?>" class="screenshot-img"
                            onclick="openLightbox(this.src)" loading="lazy" title="<?= meel_te('introduction.zoom_title') ?>">
                    </div>
                    <div class="annotation-list">
                        <?php
                        $video_index = [
                            [meel_t('introduction.video_index.0.label'), meel_t('introduction.video_index.0.desc'), '#ef4444'],
                            [meel_t('introduction.video_index.1.label'), meel_t('introduction.video_index.1.desc'), '#f97316'],
                            [meel_t('introduction.video_index.2.label'), meel_t('introduction.video_index.2.desc'), '#3b82f6'],
                            [meel_t('introduction.video_index.3.label'), meel_t('introduction.video_index.3.desc'), '#a78bfa'],
                            [meel_t('introduction.video_index.4.label'), meel_t('introduction.video_index.4.desc'), '#22c55e'],
                        ];
                        foreach ($video_index as $a): ?>
                            <div class="annotation-item">
                                <div class="annotation-dot" style="background:<?= $a[2] ?>;box-shadow:0 0 5px <?= $a[2] ?>;"></div>
                                <div class="annotation-key"><?= $a[0] ?></div>
                                <div class="annotation-val"><?= $a[1] ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="content-card">
                    <div class="content-card-header">
                        <div class="card-header-icon" style="background:rgba(239,68,68,.12);border:1px solid rgba(239,68,68,.2);">
                            <i data-lucide="play-circle" style="width:14px;height:14px;color:#ef4444;"></i>
                        </div>
                        <div>
                            <div class="card-header-title"><?= meel_te('introduction.heading.watch') ?></div>
                            <div class="card-header-sub"><?= meel_te('introduction.video.watch_sub') ?></div>
                        </div>
                    </div>
                    <div class="screenshot-wrap">
                        <img src="assets/img/screen-video-player.webp" alt="<?= meel_te('introduction.alt.video_player') ?>" class="screenshot-img"
                            onclick="openLightbox(this.src)" loading="lazy" title="<?= meel_te('introduction.zoom_title') ?>">
                        <img src="assets/img/screen-video-player-2.webp" alt="<?= meel_te('introduction.alt.video_player') ?>" class="screenshot-img"
                            onclick="openLightbox(this.src)" loading="lazy" title="<?= meel_te('introduction.zoom_title') ?>">
                        <img src="assets/img/screen-video-player-3.webp" alt="<?= meel_te('introduction.alt.video_player') ?>" class="screenshot-img"
                            onclick="openLightbox(this.src)" loading="lazy" title="<?= meel_te('introduction.zoom_title') ?>">
                    </div>
                    <div class="annotation-list">
                        <?php
                        $video_watch = [
                            [meel_t('introduction.video_watch.0.label'), meel_t('introduction.video_watch.0.desc'), '#ef4444'],
                            [meel_t('introduction.video_watch.1.label'), meel_t('introduction.video_watch.1.desc'), '#f97316'],
                            [meel_t('introduction.video_watch.2.label'), meel_t('introduction.video_watch.2.desc'), '#3b82f6'],
                        ];
                        foreach ($video_watch as $a): ?>
                            <div class="annotation-item">
                                <div class="annotation-dot" style="background:<?= $a[2] ?>;box-shadow:0 0 5px <?= $a[2] ?>;"></div>
                                <div class="annotation-key"><?= $a[0] ?></div>
                                <div class="annotation-val"><?= $a[1] ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="content-card">
                    <div class="content-card-header">
                        <div class="card-header-icon" style="background:rgba(59,130,246,.1);border:1px solid rgba(59,130,246,.2);">
                            <i data-lucide="keyboard" style="width:14px;height:14px;color:#60a5fa;"></i>
                        </div>
                        <div>
                            <div class="card-header-title"><?= meel_te('introduction.heading.keyboard') ?></div>
                            <div class="card-header-sub"><?= meel_te('introduction.video.shortcut_sub') ?></div>
                        </div>
                    </div>
                    <div class="shortcuts-grid">
                        <?php
                        $shortcuts_video = [
                            [meel_t('introduction.shortcuts_video.0.label'), meel_t('introduction.shortcuts_video.0.desc')],
                            [meel_t('introduction.shortcuts_video.1.label'), meel_t('introduction.shortcuts_video.1.desc')],
                            [meel_t('introduction.shortcuts_video.2.label'), meel_t('introduction.shortcuts_video.2.desc')],
                            [meel_t('introduction.shortcuts_video.3.label'), meel_t('introduction.shortcuts_video.3.desc')],
                            [meel_t('introduction.shortcuts_video.4.label'), meel_t('introduction.shortcuts_video.4.desc')],
                            [meel_t('introduction.shortcuts_video.5.label'), meel_t('introduction.shortcuts_video.5.desc')],
                            [meel_t('introduction.shortcuts_video.6.label'), meel_t('introduction.shortcuts_video.6.desc')],
                            [meel_t('introduction.shortcuts_video.7.label'), meel_t('introduction.shortcuts_video.7.desc')],
                            [meel_t('introduction.shortcuts_video.8.label'), meel_t('introduction.shortcuts_video.8.desc')],
                            [meel_t('introduction.shortcuts_video.9.label'), meel_t('introduction.shortcuts_video.9.desc')],
                            [meel_t('introduction.shortcuts_video.10.label'), meel_t('introduction.shortcuts_video.10.desc')],
                            [meel_t('introduction.shortcuts_video.11.label'), meel_t('introduction.shortcuts_video.11.desc')],
                            [meel_t('introduction.shortcuts_video.12.label'), meel_t('introduction.shortcuts_video.12.desc')],
                            [meel_t('introduction.shortcuts_video.13.label'), meel_t('introduction.shortcuts_video.13.desc')],
                            [meel_t('introduction.shortcuts_video.14.label'), meel_t('introduction.shortcuts_video.14.desc')],
                        ];
                        foreach ($shortcuts_video as $s): ?>
                            <div class="shortcut-item">
                                <span class="kbd"><?= $s[0] ?></span>
                                <span class="shortcut-desc"><?= $s[1] ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="content-card">
                    <div class="content-card-header">
                        <div class="card-header-icon" style="background:rgba(239,68,68,.12);border:1px solid rgba(239,68,68,.2);">
                            <i data-lucide="rotate-ccw" style="width:14px;height:14px;color:#ef4444;"></i>
                        </div>
                        <div>
                            <div class="card-header-title"><?= meel_te('introduction.resume.heading') ?></div>
                            <div class="card-header-sub"><?= meel_te('introduction.resume.sub') ?></div>
                        </div>
                    </div>
                    <div class="annotation-list">
                        <?php
                        $resume_modal = [
                            [meel_t('introduction.resume_modal.0.label'), meel_t('introduction.resume_modal.0.desc')],
                            [meel_t('introduction.resume_modal.1.label'), meel_t('introduction.resume_modal.1.desc')],
                            [meel_t('introduction.resume_modal.2.label'), meel_t('introduction.resume_modal.2.desc')],
                            [meel_t('introduction.resume_modal.3.label'), meel_t('introduction.resume_modal.3.desc')],
                            [meel_t('introduction.resume_modal.4.label'), meel_t('introduction.resume_modal.4.desc')],
                            [meel_t('introduction.resume_modal.5.label'), meel_t('introduction.resume_modal.5.desc')],
                        ];
                        foreach ($resume_modal as $a): ?>
                            <div class="annotation-item">
                                <div class="annotation-dot" style="background:#ef4444;box-shadow:0 0 5px #ef4444;"></div>
                                <div class="annotation-key"><?= $a[0] ?></div>
                                <div class="annotation-val"><?= $a[1] ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="annotation-list">
                        <div class="annotation-item">
                            <div class="annotation-dot" style="background:#f97316;box-shadow:0 0 5px #f97316;"></div>
                            <div class="annotation-key"><?= meel_te('introduction.resume.locked') ?></div>
                            <div class="annotation-val"><?= meel_te('introduction.resume.locked_desc') ?></div>
                        </div>
                        <div class="annotation-item">
                            <div class="annotation-dot" style="background:#22c55e;box-shadow:0 0 5px #22c55e;"></div>
                            <div class="annotation-key"><?= meel_te('introduction.resume.fullscreen') ?></div>
                            <div class="annotation-val"><?= meel_te('introduction.resume.fullscreen_desc') ?></div>
                        </div>
                    </div>
                </div>
            </div>
            <div id="guide-music" class="guide-section">
                <div class="guide-header">
                    <div class="guide-eyebrow"><?= meel_te('introduction.eyebrow') ?></div>
                    <h1 class="guide-title"><?= meel_t('introduction.music.title') ?></h1>
                    <p class="guide-desc"><?= meel_te('introduction.music.desc') ?></p>
                </div>
                <div class="content-card">
                    <div class="content-card-header">
                        <div class="card-header-icon" style="background:rgba(249,115,22,.12);border:1px solid rgba(249,115,22,.2);">
                            <i data-lucide="layout-grid" style="width:14px;height:14px;color:#f97316;"></i>
                        </div>
                        <div>
                            <div class="card-header-title"><?= meel_te('introduction.heading.home') ?></div>
                            <div class="card-header-sub"><?= meel_te('introduction.music.index_sub') ?></div>
                        </div>
                    </div>
                    <div class="screenshot-wrap">
                        <img src="assets/img/screen-music-library.webp" alt="<?= meel_te('introduction.alt.music_home') ?>" class="screenshot-img"
                            onclick="openLightbox(this.src)" loading="lazy" title="<?= meel_te('introduction.zoom_title') ?>">
                        <img src="assets/img/screen-music-library-light.webp" alt="<?= meel_te('introduction.alt.music_home') ?>" class="screenshot-img"
                            onclick="openLightbox(this.src)" loading="lazy" title="<?= meel_te('introduction.zoom_title') ?>">
                    </div>
                    <div class="annotation-list">
                        <?php
                        $music_index = [
                            [meel_t('introduction.music_index.0.label'), meel_t('introduction.music_index.0.desc'), '#f97316'],
                            [meel_t('introduction.music_index.1.label'), meel_t('introduction.music_index.1.desc'), '#ef4444'],
                            [meel_t('introduction.music_index.2.label'), meel_t('introduction.music_index.2.desc'), '#3b82f6'],
                            [meel_t('introduction.music_index.3.label'), meel_t('introduction.music_index.3.desc'), '#a78bfa'],
                        ];
                        foreach ($music_index as $a): ?>
                            <div class="annotation-item">
                                <div class="annotation-dot" style="background:<?= $a[2] ?>;box-shadow:0 0 5px <?= $a[2] ?>;"></div>
                                <div class="annotation-key"><?= $a[0] ?></div>
                                <div class="annotation-val"><?= $a[1] ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="content-card">
                    <div class="content-card-header">
                        <div class="card-header-icon" style="background:rgba(249,115,22,.12);border:1px solid rgba(249,115,22,.2);">
                            <i data-lucide="headphones" style="width:14px;height:14px;color:#f97316;"></i>
                        </div>
                        <div>
                            <div class="card-header-title"><?= meel_te('introduction.heading.watch') ?></div>
                            <div class="card-header-sub"><?= meel_te('introduction.music.watch_sub') ?></div>
                        </div>
                    </div>
                    <div class="screenshot-wrap">
                        <img src="assets/img/screen-music-player.webp" alt="<?= meel_te('introduction.alt.music_player') ?>" class="screenshot-img"
                            onclick="openLightbox(this.src)" loading="lazy" title="<?= meel_te('introduction.zoom_title') ?>">
                    </div>
                    <div class="annotation-list">
                        <?php
                        $music_watch = [
                            [meel_t('introduction.music_watch.0.label'), meel_t('introduction.music_watch.0.desc'), '#f97316'],
                            [meel_t('introduction.music_watch.1.label'), meel_t('introduction.music_watch.1.desc'), '#ef4444'],
                            [meel_t('introduction.music_watch.2.label'), meel_t('introduction.music_watch.2.desc'), '#3b82f6'],
                        ];
                        foreach ($music_watch as $a): ?>
                            <div class="annotation-item">
                                <div class="annotation-dot" style="background:<?= $a[2] ?>;box-shadow:0 0 5px <?= $a[2] ?>;"></div>
                                <div class="annotation-key"><?= $a[0] ?></div>
                                <div class="annotation-val"><?= $a[1] ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="content-card">
                    <div class="content-card-header">
                        <div class="card-header-icon" style="background:rgba(59,130,246,.1);border:1px solid rgba(59,130,246,.2);">
                            <i data-lucide="keyboard" style="width:14px;height:14px;color:#60a5fa;"></i>
                        </div>
                        <div>
                            <div class="card-header-title"><?= meel_te('introduction.heading.keyboard') ?></div>
                            <div class="card-header-sub"><?= meel_te('introduction.music.shortcut_sub') ?></div>
                        </div>
                    </div>
                    <div class="shortcuts-grid">
                        <?php
                        $shortcuts_music = [
                            [meel_t('introduction.shortcuts_music.0.label'), meel_t('introduction.shortcuts_music.0.desc')],
                            [meel_t('introduction.shortcuts_music.1.label'), meel_t('introduction.shortcuts_music.1.desc')],
                            [meel_t('introduction.shortcuts_music.2.label'), meel_t('introduction.shortcuts_music.2.desc')],
                            [meel_t('introduction.shortcuts_music.3.label'), meel_t('introduction.shortcuts_music.3.desc')],
                            [meel_t('introduction.shortcuts_music.4.label'), meel_t('introduction.shortcuts_music.4.desc')],
                            [meel_t('introduction.shortcuts_music.5.label'), meel_t('introduction.shortcuts_music.5.desc')],
                            [meel_t('introduction.shortcuts_music.6.label'), meel_t('introduction.shortcuts_music.6.desc')],
                            [meel_t('introduction.shortcuts_music.7.label'), meel_t('introduction.shortcuts_music.7.desc')],
                            [meel_t('introduction.shortcuts_music.8.label'), meel_t('introduction.shortcuts_music.8.desc')],
                            [meel_t('introduction.shortcuts_music.9.label'), meel_t('introduction.shortcuts_music.9.desc')],
                            [meel_t('introduction.shortcuts_music.10.label'), meel_t('introduction.shortcuts_music.10.desc')],
                        ];
                        foreach ($shortcuts_music as $s): ?>
                            <div class="shortcut-item">
                                <span class="kbd"><?= $s[0] ?></span>
                                <span class="shortcut-desc"><?= $s[1] ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </main>
    <div id="lightbox" onclick="closeLightbox()" title="<?= meel_te('introduction.lightbox.close_title') ?>">
        <div id="lightbox-close" onclick="closeLightbox()" title="<?= meel_te('introduction.lightbox.close') ?>">
            <i data-lucide="x" style="width:14px;height:14px;color:#9ca3af;"></i>
        </div>
        <img id="lightbox-img" src="" alt="<?= meel_te('introduction.alt.lightbox') ?>" onclick="event.stopPropagation()">
    </div>
    <script>
        lucide.createIcons();

        function toggleSidebar() {
            const sidebar = document.getElementById('sidebar');
            const overlay = document.getElementById('sidebar-overlay');
            const hamburger = document.getElementById('hamburger');
            sidebar.classList.toggle('open');
            overlay.classList.toggle('open');
            hamburger.classList.toggle('open');
        }
        document.querySelectorAll('.nav-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                if (window.innerWidth <= 768) {
                    toggleSidebar();
                }
            });
        });
        const mainEl = document.querySelector('.main');
        const progressBar = document.getElementById('reading-progress');

        function updateProgress() {
            let scrollTop, scrollHeight, clientHeight;
            if (window.innerWidth <= 768) {
                scrollTop = window.scrollY || document.documentElement.scrollTop;
                scrollHeight = document.documentElement.scrollHeight;
                clientHeight = window.innerHeight;
            } else if (mainEl) {
                scrollTop = mainEl.scrollTop;
                scrollHeight = mainEl.scrollHeight;
                clientHeight = mainEl.clientHeight;
            } else {
                return;
            }
            const maxScroll = scrollHeight - clientHeight;
            if (maxScroll > 0) {
                progressBar.style.width = ((scrollTop / maxScroll) * 100) + '%';
            } else {
                progressBar.style.width = '0%';
            }
        }
        let ticking = false;

        function onScroll() {
            if (!ticking) {
                requestAnimationFrame(function() {
                    updateProgress();
                    ticking = false;
                });
                ticking = true;
            }
        }
        if (mainEl) {
            mainEl.addEventListener('scroll', onScroll);
        }
        window.addEventListener('scroll', onScroll);
        window.addEventListener('resize', updateProgress);
        setTimeout(updateProgress, 100);

        function showGuide(id, btn) {
            document.querySelectorAll('.guide-section').forEach(s => s.classList.remove('active'));
            document.querySelectorAll('.nav-btn').forEach(b => {
                b.className = b.className.replace(/\bactive-\S+/g, '').trim() || 'nav-btn';
                if (!b.classList.contains('nav-btn')) b.classList.add('nav-btn');
            });
            document.getElementById('guide-' + id).classList.add('active');
            btn.classList.add('active-' + id);
        }

        function openLightbox(src) {
            const lb = document.getElementById('lightbox');
            const img = document.getElementById('lightbox-img');
            img.src = src;
            lb.classList.add('open');
        }

        function closeLightbox() {
            document.getElementById('lightbox').classList.remove('open');
        }
        document.addEventListener('keydown', e => {
            if (e.key === 'Escape') closeLightbox();
        });
        if (typeof MEELTheme !== 'undefined') {
            MEELTheme.init({
                isLoggedIn: <?= isset($_SESSION['user_id']) ? 'true' : 'false' ?>,
                csrfToken: <?= json_encode($_SESSION['csrf_token'] ?? '') ?>
            });
        }
    </script>
</body>

</html>
<!-- reference build: MEeL-C9H11NO2 [5135ef626d0d7648] -->