<?php
require_once __DIR__ . '/../modules/core/helpers/i18n.php';
require_once __DIR__ . '/../auth/auth.php';
require_once __DIR__ . '/../auth/config.php';

require_once __DIR__ . '/../modules/media/MediaLibrary.php';
require_once __DIR__ . '/../modules/media/BookRepository.php';
require_once __DIR__ . '/../modules/media/BookUploader.php';

$repo = new BookRepository($conn);
$user_id = (int)$_SESSION['user_id'];
$role = $repo->getUserRole($user_id);

if ($role !== 'admin') {
    header("Location: ..?error=unauthorized");
    exit();
}

meel_storage_guard();

$message = '';
$val_title = htmlspecialchars($_GET['reup'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_book'])) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $message = meel_t('books.upload.csrf_invalid');
    } else {
    $books_base = dirname(meel_media_base_path('books'));
    $uploader = new BookUploader($conn, $books_base);
    $result = $uploader->handleUpload(
        array_merge($_POST, ['user_id' => $user_id]),
        $_FILES
    );
    $message = $result['message'];
    if (str_starts_with($message, 'Success')) {
        MediaLibrary::clearCountsCache();
        log_activity($conn, $user_id, 'upload_book', 'books');
    }
    }
}
?>
<!DOCTYPE html>
<html lang="<?= meel_locale() ?>">

<head>
    <meta charset="UTF-8">
    <meta name="description" content="<?= meel_te('common.meta.hub_desc') ?>">
    <meta property="og:title" content="<?= meel_te('books.upload.meta_title') ?>">
    <meta property="og:description" content="<?= meel_te('books.upload.meta_desc') ?>">
    <title><?= meel_te('books.upload.meta_title') ?></title>
    <?php include __DIR__ . '/../partials/link.php'; ?>
    <?php meel_css_links('books', '../assets/css/books'); ?>
    <link rel="stylesheet" href="../assets/css/books/upload/main.css<?= meel_asset_version('assets/css/books/upload/main.css') ?>">
</head>

<body class="min-h-screen flex items-center justify-center p-6">
    <div class="w-full max-w-xl bg-[#0b0e14] border border-gray-800 rounded-[2.5rem] p-10 shadow-2xl">

        <div class="flex justify-between items-center mb-8">
            <h1 class="text-2xl font-black"><?= meel_te('books.upload.heading') ?></h1>
            <a href="beranda" class="text-gray-400 hover:text-white transition">
                <i data-lucide="x"></i>
            </a>
        </div>

        <?php if ($message): ?>
            <div class="mb-6 p-4 rounded-2xl text-xs font-bold
                        <?= str_starts_with($message, 'Success') ? 'bg-green-500/10 text-green-400 border border-green-500/20' : 'bg-blue-500/10 text-blue-400 border border-blue-500/20' ?>">
                <?= htmlspecialchars($message) ?>
            </div>
        <?php endif; ?>
        <form method="POST" enctype="multipart/form-data" class="space-y-6">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">

            <div class="grid grid-cols-2 gap-4">
                <div class="space-y-2">
                    <label class="text-[10px] font-bold text-gray-400 uppercase ml-1"><?= meel_te('books.upload.type_label') ?></label>
                    <select name="type" class="w-full bg-[#05070a] border border-gray-800 rounded-2xl p-3 text-sm focus:border-blue-600 outline-none">
                        <option value="manga"><?= meel_te('books.upload.type_manga') ?></option>
                        <option value="pdf"><?= meel_te('books.upload.type_pdf') ?></option>
                    </select>
                </div>
                <div class="space-y-2">
                    <label class="text-[10px] font-bold text-gray-400 uppercase ml-1"><?= meel_te('books.upload.category_label') ?></label>
                    <input type="text" name="category" placeholder="<?= meel_te('books.upload.category_placeholder') ?>"
                        class="w-full bg-[#05070a] border border-gray-800 rounded-2xl p-3 text-sm focus:border-blue-600 outline-none">
                </div>
            </div>

            <div class="space-y-2">
                <label class="text-[10px] font-bold text-gray-400 uppercase ml-1"><?= meel_te('books.upload.title_label') ?></label>
                <input type="text" name="title" value="<?= $val_title ?>" required
                    placeholder="<?= meel_te('books.upload.title_placeholder') ?>"
                    class="w-full bg-[#05070a] border border-gray-800 rounded-2xl p-3 text-sm focus:border-blue-600 outline-none">
            </div>

            <div class="space-y-2">
                <label class="text-[10px] font-bold text-gray-400 uppercase ml-1"><?= meel_te('books.upload.author_label') ?></label>
                <input type="text" name="author" placeholder="<?= meel_te('books.upload.author_placeholder') ?>"
                    class="w-full bg-[#05070a] border border-gray-800 rounded-2xl p-3 text-sm focus:border-blue-600 outline-none">
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="space-y-2">
                    <label class="text-[10px] font-bold text-gray-400 uppercase ml-1"><?= meel_te('books.upload.file_label') ?></label>
                    <input type="file" name="book_file" required
                        class="w-full text-xs text-gray-400 file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border-0
                                  file:text-xs file:font-bold file:bg-gray-800 file:text-gray-300">
                </div>
                <div class="space-y-2">
                    <label class="text-[10px] font-bold text-gray-400 uppercase ml-1"><?= meel_te('books.upload.cover_label') ?></label>
                    <input type="file" name="thumbnail"
                        class="w-full text-xs text-gray-400 file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border-0
                                  file:text-xs file:font-bold file:bg-gray-800 file:text-gray-300">
                </div>
            </div>

            <button type="submit" name="upload_book"
                class="w-full bg-blue-600 hover:bg-blue-500 text-white font-bold py-4 rounded-2xl
                           transition-all flex items-center justify-center gap-2 mt-4">
                <i data-lucide="plus-circle" class="w-5 h-5"></i>
                <?= meel_te('books.upload.submit') ?>
            </button>
        </form>
    </div>

    <script>        lucide.createIcons();
</script>
</body>

</html>

<!-- reference build: MEeL-C5H5N5O [f03729ec7182dfca] -->
