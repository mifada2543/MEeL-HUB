<?php
require_once __DIR__ . '/modules/core/helpers.php';
include __DIR__ . '/auth/config.php';
require_once __DIR__ . '/controllers/system/UpdateManager.php';
$og_image_url = (function_exists('detectProtocol') ? detectProtocol() : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . (function_exists('base_url') ? base_url('/assets/og-image.png') : '/assets/og-image.png');
$um = new UpdateManager($conn);
$um->handle();
$flash = $um->getFlash();
$sidebar_data = $um->getSidebarData();
$updates = $um->getUpdates();
$is_logged_in = isset($_SESSION['user_id']);
$is_admin = $is_logged_in && is_admin($conn);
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
    <meta name="description" content="<?= meel_te('update.meta_desc') ?>">
    <meta property="og:title" content="<?= meel_te('update.og_title') ?>">
    <meta property="og:description" content="<?= meel_te('update.og_desc') ?>">
    <meta property="og:image" content="<?= htmlspecialchars($og_image_url, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:image:alt" content="<?= meel_te('update.og_image_alt') ?>">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:url" content="<?= (function_exists('detectProtocol') ? detectProtocol() : ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') ? 'https' : 'http')) . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $_SERVER['REQUEST_URI'] ?>">
    <meta property="og:type" content="website">
    <meta name="twitter:card" content="summary_large_image">
    <title><?= meel_te('update.meta_title') ?></title>
    <link rel="icon" type="image/png" href="assets/MEeL.png">
    <link rel="manifest" href="assets/manifest.json">
    <link href="assets/css/tailwind.min.css<?= meel_asset_version('assets/css/tailwind.min.css') ?>" rel="stylesheet">
    <script src="assets/js/compatibilitas/htmx.min.js<?= meel_asset_version('assets/js/compatibilitas/htmx.min.js') ?>" defer></script>
    <script src="assets/js/compatibilitas/lucide.js<?= meel_asset_version('assets/js/compatibilitas/lucide.js') ?>" defer></script>
    <link rel="stylesheet" href="assets/css/shared/theme-tokens.css?v=<?= @filemtime(__DIR__ . '/assets/css/shared/theme-tokens.css') ?>">
    <link rel="stylesheet" href="assets/css/shared/light-theme.css?v=<?= @filemtime(__DIR__ . '/assets/css/shared/light-theme.css') ?>">
    <script src="assets/js/shared/theme.js?v=<?= @filemtime(__DIR__ . '/assets/js/shared/theme.js') ?>" defer></script>
    <?php if (function_exists('meel_i18n_script')): ?><?php meel_i18n_script(['common', 'js', 'update']); ?><?php endif; ?>
    <script src="assets/js/shared/i18n.js<?= meel_asset_version('assets/js/shared/i18n.js') ?>"></script>
    <?php include __DIR__ . '/partials/scripts.php'; ?>
    <link rel="stylesheet" href="assets/css/up.css<?= meel_asset_version('assets/css/up.css') ?>">
</head>

<body>
<?php include __DIR__ . '/partials/skip-link.php'; ?>
    <div class="wrap">
        <header class="masthead">
            <a href="./" class="masthead-logo" title="<?= meel_te('update.home_title') ?>">
                <img src="assets/MEeL.png" alt="MEeL">
            </a>
            <div>
                <div class="masthead-title"><?= meel_te('update.masthead_title') ?> <span>&amp;</span> <?= meel_te('update.masthead_title_end') ?></div>
                <div class="masthead-sub"><?= meel_te('update.masthead_sub') ?></div>
            </div>
            <div class="masthead-meta">
                <div><?= date('d M Y') ?></div>
                <div><?= meel_te('update.platform') ?></div>
                <div style="color:var(--orange)"><?= meel_te('update.release_notes') ?></div>
            </div>
        </header>
        <?php if ($is_admin): ?>
            <div class="admin-bar">
                <span class="admin-badge">
                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z" />
                    </svg>
                    <?= meel_te('update.admin_mode') ?>
                </span>
                <button class="admin-btn" onclick="openModal('modal-add-update')">
                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="#4ade80" stroke-width="2.5">
                        <line x1="12" y1="5" x2="12" y2="19" />
                        <line x1="5" y1="12" x2="19" y2="12" />
                    </svg>
                    <?= meel_te('update.add_update') ?>
                </button>
                <button class="admin-btn" onclick="openModal('modal-edit-sidebar')">
                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="#60a5fa" stroke-width="2.5">
                        <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7" />
                        <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z" />
                    </svg>
                    <?= meel_te('update.edit_sidebar') ?>
                </button>
            </div>
        <?php endif; ?>
        <div class="main-grid">
            <main>
                <?php if ($flash): ?>
                    <div style="display:flex;align-items:center;gap:10px;padding:10px 16px;border-radius:12px;margin-bottom:18px;font-size:12px;font-weight:600;
                    <?= $flash['type'] === 'success'
                        ? 'background:rgba(34,197,94,.08);border:1px solid rgba(34,197,94,.22);color:#22c55e;'
                        : 'background:rgba(239,68,68,.08);border:1px solid rgba(239,68,68,.22);color:#ef4444;' ?>">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                            <?php if ($flash['type'] === 'success'): ?>
                                <polyline points="20 6 9 17 4 12" />
                            <?php else: ?>
                                <circle cx="12" cy="12" r="10" />
                                <line x1="12" y1="8" x2="12" y2="12" />
                                <line x1="12" y1="16" x2="12.01" y2="16" />
                            <?php endif; ?>
                        </svg>
                        <?= htmlspecialchars($flash['msg']) ?>
                    </div>
                <?php endif; ?>
                <?php if ($updates): ?>
                    <?php foreach ($updates as $row): ?>
                        <article class="entry">
                            <div class="entry-header">
                                <div style="display:flex;align-items:center;gap:.75rem">
                                    <span class="entry-version"><?= htmlspecialchars($row['version']) ?></span>
                                    <span class="entry-label"><?= meel_te('update.system_update') ?></span>
                                </div>
                                <div style="display:flex;align-items:center;gap:1rem">
                                    <span class="entry-date"><?= date('d M Y', strtotime($row['created_at'])) ?></span>
                                    <?php if ($is_admin): ?>
                                        <div style="display:flex;align-items:center;gap:.5rem">
                                            <button onclick="openEditModal(<?= htmlspecialchars(json_encode($row), ENT_QUOTES, 'UTF-8') ?>)" style="background:none;border:none;cursor:pointer;color:#60a5fa;" title="<?= meel_te('update.edit_update_title') ?>">
                                                <i data-lucide="edit-2" style="width:14px;height:14px;"></i>
                                            </button>
                                            <form action="update" method="POST" onsubmit="return meelConfirmForm(event, { title:'<?= meel_te('update.delete_confirm_title') ?>', text:'<?= meel_te('update.delete_confirm_text', ['version' => htmlspecialchars($row['version'], ENT_QUOTES, 'UTF-8')]) ?>', confirmButtonText:'<?= meel_te('update.delete_confirm_button') ?>' });" style="display:inline;">
                                                <input type="hidden" name="action" value="delete_update">
                                                <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                                                <button type="submit" style="background:none;border:none;cursor:pointer;color:#ef4444;" title="<?= meel_te('update.delete_update_title') ?>">
                                                    <i data-lucide="trash-2" style="width:14px;height:14px;"></i>
                                                </button>
                                            </form>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="entry-body">
                                <?= nl2br(htmlspecialchars($row['content'])) ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="empty"><?= meel_te('update.empty') ?></div>
                <?php endif; ?>
            </main>
            <aside class="sidebar">
                <div class="sidebar-card">
                    <div class="tab-nav">
                        <button class="tab-btn active-orange" id="btn-important" onclick="switchTab('important')">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <circle cx="12" cy="12" r="10" />
                                <line x1="12" y1="8" x2="12" y2="12" />
                                <line x1="12" y1="16" x2="12.01" y2="16" />
                            </svg>
                            <?= meel_te('update.important') ?>
                        </button>
                        <button class="tab-btn" id="btn-announcement" onclick="switchTab('announcement')">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M22 8.5c0 2.485-4.477 4.5-10 4.5S2 10.985 2 8.5 6.477 4 12 4s10 2.015 10 4.5z" />
                                <path d="M2 8.5c0 4.694 3.582 8.757 8.5 9.5" />
                                <path d="m15 13-3 9" />
                            </svg>
                            <?= meel_te('update.announcement') ?>
                        </button>
                    </div>
                    <div id="pane-important" class="tab-pane active">
                        <div class="tab-pane-label" style="color:var(--orange)">
                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                                <circle cx="12" cy="12" r="10" />
                                <line x1="12" y1="8" x2="12" y2="12" />
                                <line x1="12" y1="16" x2="12.01" y2="16" />
                            </svg>
                            <?= meel_te('update.important_info') ?>
                        </div>
                        <?= isset($sidebar_data['important_content']) && $sidebar_data['important_content'] !== '' ? nl2br(htmlspecialchars((string) $sidebar_data['important_content'], ENT_QUOTES, 'UTF-8')) : '<span style="color:var(--muted);font-size:.75rem">' . meel_te('update.no_important') . '</span>' ?>
                    </div>
<!-- reference build: MEeL-C9H11NO2 [857ce7bc510e10e2] -->
                    <div id="pane-announcement" class="tab-pane">
                        <div class="tab-pane-label" style="color:var(--blue)">
                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                                <path d="M22 8.5c0 2.485-4.477 4.5-10 4.5S2 10.985 2 8.5 6.477 4 12 4s10 2.015 10 4.5z" />
                                <path d="M2 8.5c0 4.694 3.582 8.757 8.5 9.5" />
                                <path d="m15 13-3 9" />
                            </svg>
                            <?= meel_te('update.announcement') ?>
                        </div>
                        <?= isset($sidebar_data['announcement_content']) && $sidebar_data['announcement_content'] !== '' ? nl2br(htmlspecialchars((string) $sidebar_data['announcement_content'], ENT_QUOTES, 'UTF-8')) : '<span style="color:var(--muted);font-size:.75rem">' . meel_te('update.no_announcement') . '</span>' ?>
                    </div>
                </div>
                <button class="check-btn" hx-get="api/check_update.php" hx-swap="outerHTML">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <polyline points="23 4 23 10 17 10" />
                        <path d="M20.49 15a9 9 0 1 1-.08-4.49" />
                    </svg>
                    <?= meel_te('update.check_latest') ?>
                </button>
            </aside>
        </div>
    </div>
    <?php if ($is_admin): ?>
        <div id="modal-add-update" class="modal-backdrop" onclick="handleBackdropClick(event, 'modal-add-update')">
            <div class="modal-box">
                <div class="modal-title"><?= meel_te('update.modal_add_title') ?> <span><?= meel_te('update.modal_add_span') ?></span></div>
                <form action="update" method="POST">
                    <input type="hidden" name="action" value="update">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;margin-bottom:1rem">
                        <div>
                            <label class="f-label"><?= meel_te('update.version') ?></label>
                            <input type="text" name="version" class="f-input" placeholder="v1.4.0" required>
                        </div>
                        <div>
                            <label class="f-label"><?= meel_te('update.date') ?></label>
                            <input type="text" class="f-input" value="<?= date('d M Y') ?>" disabled>
                            <input type="hidden" name="created_at" value="<?= date('Y-m-d') ?>">
                        </div>
                    </div>
                    <div style="margin-bottom:1.5rem">
                        <label class="f-label"><?= meel_te('update.changelog') ?></label>
                        <textarea name="content" class="f-textarea" rows="6" placeholder="<?= meel_te('update.content_placeholder') ?>" required></textarea>
                    </div>
                    <div style="display:flex;gap:.75rem">
                        <button type="submit" class="btn-primary"><?= meel_te('update.publish') ?></button>
                        <button type="button" class="btn-ghost" onclick="closeModal('modal-add-update')"><?= meel_te('update.cancel') ?></button>
                    </div>
                </form>
            </div>
        </div>
        <div id="modal-edit-update" class="modal-backdrop" onclick="handleBackdropClick(event, 'modal-edit-update')">
            <div class="modal-box">
                <div class="modal-title"><?= meel_te('update.modal_edit_title') ?> <span><?= meel_te('update.modal_edit_span') ?></span></div>
                <form action="update" method="POST">
                    <input type="hidden" name="action" value="edit_update">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <input type="hidden" name="id" id="edit-id">
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;margin-bottom:1rem">
                        <div>
                            <label class="f-label"><?= meel_te('update.version') ?></label>
                            <input type="text" name="version" id="edit-version" class="f-input" required>
                        </div>
                        <div>
                            <label class="f-label"><?= meel_te('update.date') ?></label>
                            <input type="date" name="created_at" id="edit-created-at" class="f-input" required>
                        </div>
                    </div>
                    <div style="margin-bottom:1.5rem">
                        <label class="f-label"><?= meel_te('update.changelog') ?></label>
                        <textarea name="content" id="edit-content" class="f-textarea" rows="6" required></textarea>
                    </div>
                    <div style="display:flex;gap:.75rem">
                        <button type="submit" class="btn-primary"><?= meel_te('update.save_changes') ?></button>
                        <button type="button" class="btn-ghost" onclick="closeModal('modal-edit-update')"><?= meel_te('update.cancel') ?></button>
                    </div>
                </form>
            </div>
        </div>
        <div id="modal-edit-sidebar" class="modal-backdrop" onclick="handleBackdropClick(event, 'modal-edit-sidebar')">
            <div class="modal-box">
                <div class="modal-title"><?= meel_te('update.modal_sidebar_title') ?> <span><?= meel_te('update.modal_sidebar_span') ?></span></div>
                <form action="update" method="POST">
                    <input type="hidden" name="action" value="sidebar">
                    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                    <div style="margin-bottom:1rem">
                        <label class="f-label" style="color:var(--orange)"><?= meel_te('update.important_content') ?></label>
                        <textarea name="important" class="f-textarea" rows="4"><?= htmlspecialchars($sidebar_data['important_content'] ?? '') ?></textarea>
                    </div>
                    <div style="margin-bottom:1.5rem">
                        <label class="f-label" style="color:var(--blue)"><?= meel_te('update.announcement_label') ?></label>
                        <textarea name="announcement" class="f-textarea" rows="4"><?= htmlspecialchars($sidebar_data['announcement_content'] ?? '') ?></textarea>
                    </div>
                    <div style="display:flex;gap:.75rem">
                        <button type="submit" class="btn-primary"><?= meel_te('update.save_changes') ?></button>
                        <button type="button" class="btn-ghost" onclick="closeModal('modal-edit-sidebar')"><?= meel_te('update.cancel') ?></button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>
    <script>        lucide.createIcons();
        function openModal(id) {
            document.getElementById(id).classList.add('open');
            document.body.style.overflow = 'hidden';
        }
        function closeModal(id) {
            document.getElementById(id).classList.remove('open');
            document.body.style.overflow = '';
        }
        function handleBackdropClick(e, id) {
            if (e.target === document.getElementById(id)) closeModal(id);
        }
        document.addEventListener('keydown', e => {
            if (e.key === 'Escape') {
                document.querySelectorAll('.modal-backdrop.open').forEach(m => closeModal(m.id));
            }
        });
        function switchTab(t) {
            const panes = {
                important: document.getElementById('pane-important'),
                announcement: document.getElementById('pane-announcement')
            };
            const btns = {
                important: document.getElementById('btn-important'),
                announcement: document.getElementById('btn-announcement')
            };
            Object.entries(panes).forEach(([k, el]) => el.classList.toggle('active', k === t));
            btns.important.className = 'tab-btn' + (t === 'important' ? ' active-orange' : '');
            btns.announcement.className = 'tab-btn' + (t === 'announcement' ? ' active-blue' : '');
        }
        function openEditModal(data) {
            const decodeHtml = (html) => {
                const txt = document.createElement("textarea");
                txt.innerHTML = html;
                return txt.value;
            };
            document.getElementById('edit-id').value = data.id;
            document.getElementById('edit-version').value = decodeHtml(data.version);
            document.getElementById('edit-content').value = decodeHtml(data.content);
            if (data.created_at) {
                const dateOnly = data.created_at.split(' ')[0];
                document.getElementById('edit-created-at').value = dateOnly;
            }
            openModal('modal-edit-update');
        }
        if (typeof MEELTheme !== 'undefined') {
            MEELTheme.init({
                isLoggedIn: <?= $is_logged_in ? 'true' : 'false' ?>,
                csrfToken: <?= json_encode($_SESSION['csrf_token'] ?? '') ?>
            });
        }
</script>
    <?php include __DIR__ . '/partials/footer.php'; ?>
</body>

</html>
