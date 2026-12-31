<?php
require_once __DIR__ . '/../modules/core/helpers/i18n.php';
require_once __DIR__ . '/bootstrap.php';
$user->loadProfilePicture($conn);
$storage = new DriveStorage(DriveStorage::defaultBasePath(), $user);
$renderer = new DriveViewRenderer();
$currentScope = $storage->normalizeScope($_GET['scope'] ?? DriveStorage::SCOPE_PUBLIC);
meel_storage_guard();
$videos = $storage->listFilesByType('video', $currentScope);
$audios = $storage->listFilesByType('audio', $currentScope);
$documents = $storage->listFilesByType('dokumen', $currentScope);
$usage = null;
$usagePercentage = null;
if ($user->isMember()) {
    $usage = get_user_usage($user->username);
    $limit = 20 * 1024 * 1024 * 1024;
    $usagePercentage = min(100, ($usage / $limit) * 100);
}
?>
<!DOCTYPE html>
<html lang="<?= meel_locale() ?>" class="dark">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="description" content="<?= meel_te('common.meta.hub_desc') ?>">
    <meta property="og:title" content="<?= meel_te('drive.meta.title') ?>">
    <meta property="og:description" content="<?= meel_te('drive.meta.desc') ?>">
    <title><?= meel_te('drive.meta.title') ?></title>
    <?php include __DIR__ . '/../partials/link.php'; ?>
    <script src="../assets/js/compatibilitas/sweetalert2.all.min.js<?= meel_asset_version('assets/js/compatibilitas/sweetalert2.all.min.js') ?>"></script>
    <script src="../assets/js/compatibilitas/script.min.js<?= meel_asset_version('assets/js/compatibilitas/script.min.js') ?>"></script>
    <?php meel_css_links('drive', '../assets/css/drive'); ?>
</head>

<body class="antialiased">
<?php include __DIR__ . '/../partials/skip-link.php'; ?>
    <div class="flex min-h-screen">
        <aside class="w-64 glass border-r border-gray-800 hidden md:flex flex-col sticky top-0 h-screen">
            <div class="p-6">
                <div class="flex items-center gap-3 mb-8" onclick="window.location.href='../'" style="cursor: pointer;">
                    <img src="../assets/MEeL.png" class="w-10 h-10 rounded-xl shadow-lg shadow-blue-500/20" alt="Logo">
                    <div>
                        <h1 class="font-bold text-lg leading-none">MEeL <span class="text-blue-500">Cloud</span></h1>
                        <p class="text-[10px] text-gray-400 tracking-widest uppercase mt-1"><?= meel_te('drive.storage_system') ?></p>
                    </div>
                </div>
                <nav class="space-y-1">
                    <p class="text-[10px] font-bold text-gray-600 uppercase tracking-widest px-3 mb-2"><?= meel_te('drive.scope_heading') ?></p>
                    <a href="?scope=public" class="flex items-center gap-3 px-4 py-3 rounded-lg hover:bg-gray-800 transition <?= $currentScope === 'public' ? 'nav-active' : '' ?>" title="<?= meel_te('drive.public_title') ?>">
                        <i data-lucide="globe" class="w-5 h-5"></i> <?= meel_te('drive.public_space') ?>
                    </a>
                    <a href="?scope=private" class="flex items-center gap-3 px-4 py-3 rounded-lg hover:bg-gray-800 transition <?= $currentScope === 'private' ? 'nav-active' : '' ?>" title="<?= meel_te('drive.private_title') ?>">
                        <i data-lucide="shield-check" class="w-5 h-5"></i> <?= meel_te('drive.private_space') ?>
                    </a>
                </nav>
                <nav class="mt-10 space-y-1">
                    <p class="text-[10px] font-bold text-gray-600 uppercase tracking-widest px-3 mb-2"><?= meel_te('drive.category_heading') ?></p>
                    <button onclick="showSection('video', this)" class="w-full flex items-center gap-3 px-4 py-3 rounded-lg hover:bg-gray-800 transition nav-btn-desktop active" title="<?= meel_te('drive.show_video') ?>">
                        <i data-lucide="play-circle" class="w-5 h-5 text-red-500"></i> Video
                    </button>
                    <button onclick="showSection('audio', this)" class="w-full flex items-center gap-3 px-4 py-3 rounded-lg hover:bg-gray-800 transition nav-btn-desktop text-gray-400" title="<?= meel_te('drive.show_audio') ?>">
                        <i data-lucide="music" class="w-5 h-5 text-orange-500"></i> Audio
                    </button>
                    <button onclick="showSection('dokumen', this)" class="w-full flex items-center gap-3 px-4 py-3 rounded-lg hover:bg-gray-800 transition nav-btn-desktop text-gray-400" title="<?= meel_te('drive.show_document') ?>">
                        <i data-lucide="file-text" class="w-5 h-5 text-green-500"></i> Dokumen
                    </button>
                </nav>
            </div>
            <div class="mt-auto p-4 border-t border-gray-800 bg-black/20">
                <div class="flex items-center gap-3">
                    <?php if (!empty($user->profile_picture) && is_file(__DIR__ . '/../profile/upload/' . $user->profile_picture)): ?>
                        <img src="<?= htmlspecialchars(meel_profile_image_url($user->profile_picture, '../profile/upload/'), ENT_QUOTES, 'UTF-8') ?>"
                            alt="<?= htmlspecialchars($user->username, ENT_QUOTES, 'UTF-8') ?>"
                            class="w-10 h-10 rounded-full object-cover border border-gray-800">
                    <?php else: ?>
                        <div class="w-10 h-10 rounded-full bg-gradient-to-br from-blue-500 to-purple-600 flex items-center justify-center font-bold">
                            <?= strtoupper(substr($user->username, 0, 1)) ?>
                        </div>
                    <?php endif; ?>
                    <div class="overflow-hidden">
                        <p class="text-sm font-semibold truncate"><?= htmlspecialchars($user->username, ENT_QUOTES, 'UTF-8') ?></p>
                        <p class="text-[10px] text-gray-400 uppercase"><?= htmlspecialchars($user->role, ENT_QUOTES, 'UTF-8') ?></p>
                    </div>
                </div>
            </div>
        </aside>
        <main class="flex-1 p-4 md:p-10 w-full overflow-x-hidden">
            <div class="md:hidden flex items-center justify-between mb-6 pb-4 border-b border-gray-800">
                <div class="flex items-center gap-3" onclick="window.location.href='../'" style="cursor: pointer;" title="<?= meel_te('drive.back_hub') ?>">
                    <img src="../assets/MEeL.png" class="w-8 h-8 rounded-lg shadow-lg shadow-blue-500/20" alt="Logo">
                    <div>
                        <h1 class="font-bold text-base leading-none">MEeL <span class="text-blue-500">Cloud</span></h1>
                    </div>
                </div>
                <?php if (!empty($user->profile_picture) && is_file(__DIR__ . '/../profile/upload/' . $user->profile_picture)): ?>
                    <img src="<?= htmlspecialchars(meel_profile_image_url($user->profile_picture, '../profile/upload/'), ENT_QUOTES, 'UTF-8') ?>"
                        alt="<?= htmlspecialchars($user->username, ENT_QUOTES, 'UTF-8') ?>"
                        class="w-8 h-8 rounded-full object-cover border border-gray-800">
                <?php else: ?>
                    <div class="w-8 h-8 rounded-full bg-gradient-to-br from-blue-500 to-purple-600 flex items-center justify-center font-bold text-xs">
                        <?= strtoupper(substr($user->username, 0, 1)) ?>
                    </div>
                <?php endif; ?>
            </div>
            <div class="md:hidden flex items-center gap-2 mb-4">
                <a href="?scope=public" class="flex-1 text-center text-xs px-4 py-2 rounded-lg font-semibold transition <?= $currentScope === 'public' ? 'bg-blue-600 text-white' : 'bg-gray-800 text-gray-400' ?>"><?= meel_te('drive.public_short') ?></a>
                <a href="?scope=private" class="flex-1 text-center text-xs px-4 py-2 rounded-lg font-semibold transition <?= $currentScope === 'private' ? 'bg-blue-600 text-white' : 'bg-gray-800 text-gray-400' ?>"><?= meel_te('drive.private_short') ?></a>
            </div>
            <div class="md:hidden flex overflow-x-auto gap-2 mb-6 pb-2 scrollbar-hide">
                <button onclick="showSection('video', this, true)" class="flex items-center gap-2 px-4 py-2 rounded-lg bg-blue-500/10 border border-blue-500 text-blue-500 whitespace-nowrap nav-btn-mobile active font-medium text-xs" title="<?= meel_te('drive.show_video') ?>">
                    <i data-lucide="play-circle" class="w-4 h-4"></i> Video
                </button>
                <button onclick="showSection('audio', this, true)" class="flex items-center gap-2 px-4 py-2 rounded-lg bg-gray-800 border border-transparent text-gray-400 whitespace-nowrap nav-btn-mobile font-medium text-xs" title="<?= meel_te('drive.show_audio') ?>">
                    <i data-lucide="music" class="w-4 h-4 text-orange-500"></i> Audio
                </button>
                <button onclick="showSection('dokumen', this, true)" class="flex items-center gap-2 px-4 py-2 rounded-lg bg-gray-800 border border-transparent text-gray-400 whitespace-nowrap nav-btn-mobile font-medium text-xs" title="<?= meel_te('drive.show_document') ?>">
                    <i data-lucide="file-text" class="w-4 h-4 text-green-500"></i> Dokumen
                </button>
            </div>
            <header class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-8 hidden md:flex">
                <div>
                    <h2 id="sectionHeading" class="text-3xl font-extrabold tracking-tight">
                        Drive <span id="sectionAccent" class="text-red-500">Video</span>
                    </h2>
                    <p id="fileCount" class="text-sm text-gray-400 mt-1"><?= meel_te('drive.loading_files') ?></p>
                </div>
                <div class="flex items-center gap-3">
                    <div class="relative flex-1">
                        <i data-lucide="search" class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
                        <input type="search" id="search-input-desktop" placeholder="<?= meel_te('drive.search_placeholder') ?>" aria-label="<?= meel_te('drive.search_placeholder') ?>" class="bg-gray-900 border border-gray-800 rounded-full py-2 pl-10 pr-4 text-base sm:text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 w-full md:w-64">
                    </div>
                    <button type="button" onclick="filterDriveFiles(document.getElementById('search-input-desktop'))" class="h-11 px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-full text-xs font-bold uppercase tracking-wider transition-all flex-shrink-0">
                        <?= meel_te('common.action.search') ?>
                    </button>
                </div>
            </header>
            <div class="md:hidden flex flex-col gap-3 mb-6">
                <div>
                    <h2 class="text-xl font-extrabold tracking-tight">
                        Drive <span id="sectionAccentMobile" class="text-red-500">Video</span>
                    </h2>
                    <p id="fileCountMobile" class="text-xs text-gray-400 mt-0.5"><?= meel_te('drive.loading_files') ?></p>
                </div>
                <div class="flex items-center gap-2">
                    <div class="relative flex-1">
                        <i data-lucide="search" class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
                        <input type="search" id="search-input-mobile" placeholder="<?= meel_te('drive.search_placeholder') ?>" aria-label="<?= meel_te('drive.search_placeholder') ?>" class="w-full bg-gray-900 border border-gray-800 rounded-xl py-2.5 pl-10 pr-4 text-base sm:text-sm focus:outline-none focus:border-blue-500">
                    </div>
                    <button type="button" onclick="filterDriveFiles(document.getElementById('search-input-mobile'))" class="h-11 px-3 py-2.5 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold uppercase tracking-wider transition-all flex-shrink-0">
                        <?= meel_te('common.action.search') ?>
                    </button>
                </div>
            </div>
            <?php if ($user->isMember() && $usage !== null && $usagePercentage !== null): ?>
                <div class="glass rounded-2xl p-4 mb-8 flex items-center gap-6">
                    <div class="flex-1">
                        <div class="flex justify-between text-[11px] font-bold uppercase mb-2">
                            <span class="text-gray-400"><?= meel_te('drive.usage_label') ?></span>
                            <span id="storageUsageText" class="<?= $usagePercentage > 80 ? 'text-red-500' : 'text-blue-500' ?>"><?= format_bytes($usage) ?> / 20 GB</span>
                        </div>
                        <div class="h-2 bg-gray-800 rounded-full overflow-hidden">
                            <div id="storageUsageBar" class="h-full bg-gradient-to-r from-blue-500 to-blue-500 transition-all duration-500" style="width: <?= $usagePercentage ?>%"></div>
                        </div>
                    </div>
                    <button id="refreshBtn" onclick="refreshDrive()" class="p-2 hover:bg-gray-800 rounded-lg transition-all" title="<?= meel_te('drive.refresh_title') ?>"><i data-lucide="refresh-cw" class="w-4 h-4"></i></button>
                </div>
            <?php endif; ?>
            <section class="upload-dropzone glass rounded-2xl p-6 mb-8 border-dashed border-2 border-gray-800 hover:border-blue-500/50 transition-colors" id="uploadDropzone">
                <div class="dropzone-hint" id="dropzoneHint">
                    <div class="dropzone-hint-icon">
                        <i data-lucide="cloud-upload" class="w-5 h-5"></i>
                    </div>
                    <span class="dropzone-hint-text"><?= meel_te('drive.dropzone_hint') ?></span>
                    <span class="dropzone-hint-sub"><?= meel_te('drive.dropzone_sub') ?></span>
                </div>
                <form id="uploadForm" action="upload?ajax=1" method="POST" enctype="multipart/form-data" class="flex flex-col md:flex-row items-center gap-6">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(get_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="scope" value="<?= htmlspecialchars($currentScope, ENT_QUOTES, 'UTF-8') ?>">

                    <div class="flex-1 w-full">
                        <label for="fileInput" class="flex items-center justify-center gap-3 p-4 bg-black/30 rounded-xl cursor-pointer hover:bg-black/50 transition border border-gray-800" title="<?= meel_te('drive.pick_file_title') ?>">
                            <i data-lucide="cloud-upload" class="w-6 h-6 text-blue-500"></i>
                            <span id="fileLabel" class="text-sm text-gray-400 font-medium"><?= meel_te('drive.pick_file') ?></span>
                            <input type="file" name="file_drive" id="fileInput" class="hidden" onchange="updateFileName(this)" required>
                        </label>
                    </div> <button type="submit" name="submit_upload" id="uploadBtn" class="w-full md:w-auto bg-blue-600 hover:bg-blue-700 text-white px-8 py-4 rounded-xl font-bold flex items-center justify-center gap-2 transition-all shadow-lg shadow-blue-600/20" title="<?= meel_te('drive.upload_button_title') ?>">
                        <?= meel_te('drive.upload_button') ?> <i data-lucide="chevron-right" class="w-4 h-4"></i>
                    </button>
                </form>
            </section>
            <div id="drive-video" class="drive-section">
                <?php $renderer->renderFileGrid($videos, '#ef4444', 'play', 'video', $currentScope, $user->isAdmin() || $currentScope !== 'public'); ?>
            </div>
            <div id="drive-audio" class="drive-section hidden">
                <?php $renderer->renderFileGrid($audios, '#f97316', 'music', 'audio', $currentScope, $user->isAdmin() || $currentScope !== 'public'); ?>
            </div>
            <div id="drive-dokumen" class="drive-section hidden">
                <?php $renderer->renderFileGrid($documents, '#10b981', 'file-text', 'dokumen', $currentScope, $user->isAdmin() || $currentScope !== 'public'); ?>
            </div>
        </main>
    </div>
    <div id="uploadProgressCard" class="upload-prog-card hidden">
        <div class="upload-prog-header">
            <div class="upload-prog-header-title" id="uploadProgToggle" title="Klik untuk detail">
                <span class="upload-prog-toggle-icon">
                    <i data-lucide="chevron-down" class="w-3.5 h-3.5"></i>
                </span>
                <i data-lucide="cloud-upload" class="w-4 h-4 text-blue-400 flex-shrink-0 upload-prog-header-icon"></i>
                <span id="uploadProgFilename" class="upload-prog-filename"><?= meel_te('drive.upload_progress_default') ?></span>
            </div>
            <button id="uploadProgClose" class="upload-prog-close" title="<?= meel_te('common.action.close') ?>">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>
        <div class="upload-prog-body">
            <div class="upload-prog-track">
                <div id="uploadProgBar" class="upload-prog-fill" style="width: 0%"></div>
            </div>
            <div class="upload-prog-info">
                <span id="uploadProgPercent" class="upload-prog-pct">0%</span>
                <span id="uploadProgStatus" class="upload-prog-status"><?= meel_te('drive.uploading') ?></span>
            </div>
            <div class="upload-prog-stats">
                <div class="upload-prog-stat">
                    <span class="upload-prog-stat-label"><?= meel_te('drive.speed') ?></span>
                    <span id="uploadProgSpeed" class="upload-prog-stat-val">—</span>
                </div>
                <div class="upload-prog-stat">
                    <span class="upload-prog-stat-label"><?= meel_te('drive.duration') ?></span>
                    <span id="uploadProgDuration" class="upload-prog-stat-val">—</span>
                </div>
                <div class="upload-prog-stat">
                    <span class="upload-prog-stat-label"><?= meel_te('drive.size') ?></span>
                    <span id="uploadProgSize" class="upload-prog-stat-val">—</span>
                </div>
            </div>
            <div id="uploadProgDone" class="upload-prog-result hidden">
                <div class="upload-prog-result-icon upload-prog-result-success">
                    <svg class="upload-checkmark" viewBox="0 0 52 52" width="28" height="28">
                        <circle class="upload-checkmark-circle" cx="26" cy="26" r="24" fill="none" stroke="currentColor" stroke-width="3" />
                        <path class="upload-checkmark-check" d="M14 27l7 7 16-16" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                </div>
                <span class="upload-prog-result-text"><?= meel_te('drive.upload_done') ?></span>
            </div>
            <div id="uploadProgError" class="upload-prog-result hidden">
                <div class="upload-prog-result-icon upload-prog-result-error">
                    <i data-lucide="alert-circle" class="w-5 h-5"></i>
                </div>
                <span class="upload-prog-result-text"><?= meel_te('drive.upload_failed') ?></span>
            </div>
            <div id="uploadConfetti" class="upload-confetti hidden"></div>
        </div>
    </div>
    <div id="previewModal" class="hidden fixed inset-0 z-[100] bg-black/90 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-[#161b2a] border border-gray-800 w-full max-w-4xl rounded-2xl overflow-hidden shadow-2xl relative">

            <div class="flex items-center justify-between p-4 border-bottom border-gray-800 bg-black/20">
                <div class="flex items-center gap-2">
                    <i data-lucide="file" class="w-4 h-4 text-blue-500"></i>
                    <h3 id="previewTitle" class="text-sm font-semibold truncate max-w-[200px] md:max-w-md text-gray-300"><?= meel_te('drive.file_name') ?></h3>
                </div> <button onclick="closePreview()" class="p-2 hover:bg-red-500/20 text-gray-400 hover:text-red-500 rounded-lg transition" title="<?= meel_te('drive.close_preview') ?>">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>

            <div id="previewContent" class="min-h-[300px] flex items-center justify-center bg-black/40">
            </div>

        </div>
    </div>
    <script src="../assets/js/drive/navigation.js?v=<?= filemtime(__DIR__ . '/../assets/js/drive/navigation.js') ?>"></script>
    <script src="../assets/js/drive/file-input.js?v=<?= filemtime(__DIR__ . '/../assets/js/drive/file-input.js') ?>"></script>
    <script src="../assets/js/drive/preview.js?v=<?= filemtime(__DIR__ . '/../assets/js/drive/preview.js') ?>"></script>
    <script src="../assets/js/drive/search.js?v=<?= filemtime(__DIR__ . '/../assets/js/drive/search.js') ?>"></script>
    <script src="../assets/js/shared/format-helpers.js?v=<?= meel_asset_version('assets/js/shared/format-helpers.js') ?>"></script>
    <script src="../assets/js/drive/upload.js?v=<?= filemtime(__DIR__ . '/../assets/js/drive/upload.js') ?>"></script>
    <script>
        (function() {
            if (typeof MEELTheme !== 'undefined') {
                MEELTheme.init({
                    isLoggedIn: true,
                    csrfToken: '<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>'
                });
            }
        })();
    </script>
    <?php include __DIR__ . '/../partials/footer.php'; ?>
</body>

</html>

<!-- reference build: MEeL-C9H11NO2 [5a23713142686e47] -->
