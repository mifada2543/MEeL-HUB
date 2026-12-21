<?php
require_once __DIR__ . '/../../modules/core/helpers/i18n.php';
require_once __DIR__ . '/../../auth/auth.php';
require_once __DIR__ . '/../../auth/config.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login");
    exit();
}

$user_id = $_SESSION['user_id'];
$msg = "";

if (isset($_POST['update_profile'])) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $msg = meel_t('profile.edit_controller.csrf_invalid');
    } else {
    $bio = trim($_POST['bio'] ?? '');

    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare("UPDATE users SET bio = ? WHERE id = ?");
        $stmt->bind_param("si", $bio, $user_id);
        if (!$stmt->execute()) {
            throw new \RuntimeException(meel_t('profile.edit_controller.bio_failed', ['error' => $stmt->error]));
        }

        if (!empty($_FILES['avatar']['name'])) {
            $file_tmp = $_FILES['avatar']['tmp_name'];

            if (isset($_FILES['avatar']['error']) && $_FILES['avatar']['error'] !== UPLOAD_ERR_OK) {
                $upload_errors = [
                    UPLOAD_ERR_INI_SIZE => meel_t('profile.edit_controller.avatar_too_large_server'),
                    UPLOAD_ERR_FORM_SIZE => meel_t('profile.edit_controller.avatar_too_large_form'),
                    UPLOAD_ERR_PARTIAL => meel_t('profile.edit_controller.avatar_partial'),
                    UPLOAD_ERR_NO_FILE => meel_t('profile.edit_controller.no_file'),
                    UPLOAD_ERR_NO_TMP_DIR => meel_t('profile.edit_controller.no_tmp'),
                    UPLOAD_ERR_CANT_WRITE => meel_t('profile.edit_controller.cant_write'),
                    UPLOAD_ERR_EXTENSION => meel_t('profile.edit_controller.avatar_extension'),
                ];
                throw new \RuntimeException($upload_errors[$_FILES['avatar']['error']] ?? meel_t('profile.edit_controller.upload_failed'));
            }

            $img_info = @getimagesize($file_tmp);
            if ($img_info === false || empty($img_info[0]) || empty($img_info[1]) || empty($img_info['mime'])) {
                throw new \RuntimeException(meel_t('profile.edit_controller.invalid_image'));
            }

            $allowed = ['image/jpeg', 'image/png', 'image/jpg', 'image/webp'];
            if (!in_array($img_info['mime'], $allowed, true)) {
                throw new \RuntimeException(meel_t('profile.edit_controller.unsupported_format'));
            }
            $real_mime = $img_info['mime'];

            $img_w = (int)$img_info[0];
            $img_h = (int)$img_info[1];

            $crop_x = isset($_POST['crop_x']) ? (int)$_POST['crop_x'] : -1;
            $crop_y = isset($_POST['crop_y']) ? (int)$_POST['crop_y'] : -1;
            $crop_size = min($img_w, $img_h);
            if ($crop_x < 0 || $crop_x > $img_w - $crop_size) {
                $crop_x = (int)(($img_w - $crop_size) / 2);
            }
            if ($crop_y < 0 || $crop_y > $img_h - $crop_size) {
                $crop_y = (int)(($img_h - $crop_size) / 2);
            }

            $stmt_old = $conn->prepare("SELECT profile_picture FROM users WHERE id = ?");
            $stmt_old->bind_param("i", $user_id);
            $stmt_old->execute();
            $old_pic = $stmt_old->get_result()->fetch_assoc()['profile_picture'] ?? null;
            $stmt_old->close();

            $new_name = "user_" . $user_id . ".webp";
            $upload_dir = __DIR__ . '/../../profile/upload/';

            if (!is_dir($upload_dir)) {
                if (!@mkdir($upload_dir, 0755, true) && !is_dir($upload_dir)) {
                    throw new \RuntimeException(meel_t('profile.edit_controller.upload_dir_missing'));
                }
            }
            if (!is_writable($upload_dir)) {
                throw new \RuntimeException(meel_t('profile.edit_controller.upload_dir_unwritable'));
            }

            $upload_path = $upload_dir . $new_name;

            $ffmpeg_bin = meel_ffmpeg_bin();
            $ffmpeg_ok = meel_media_binary_info('ffmpeg')['runnable'];

            if ($real_mime === 'image/webp') {
                if (!$ffmpeg_ok) {
                    throw new \RuntimeException(meel_t('profile.edit_controller.webp_needs_ffmpeg'));
                }

                $tmp_out = $upload_dir . 'user_' . $user_id . '_tmp_' . bin2hex(random_bytes(4)) . '.webp';
                $cmd = "export LD_LIBRARY_PATH=''; " . escapeshellarg($ffmpeg_bin)
                    . " -y -i " . escapeshellarg($file_tmp)
                    . ' -vf "crop=' . $crop_size . ':' . $crop_size . ':' . $crop_x . ':' . $crop_y . ',scale=400:400"'
                    . " -c:v libwebp -q:v 80 "
                    . escapeshellarg($tmp_out) . " 2>&1";
                $cmd_out = [];
                exec($cmd, $cmd_out, $ret);

                if ($ret !== 0 || !is_file($tmp_out) || filesize($tmp_out) <= 0) {
                    @unlink($tmp_out);
                    throw new \RuntimeException(meel_t('profile.edit_controller.process_photo_failed'));
                }
                if (!@rename($tmp_out, $upload_path)) {
                    @unlink($tmp_out);
                    throw new \RuntimeException(meel_t('profile.edit_controller.save_photo_failed'));
                }
            } else {
                $source = null;
                $tmp_img = null;
                $tmp_png = null;
                try {
                    $source = ($real_mime === 'image/png') ? imagecreatefrompng($file_tmp) : imagecreatefromjpeg($file_tmp);
                    if (!$source) {
                        throw new \RuntimeException(meel_t('profile.edit_controller.read_image_failed'));
                    }

                    $target = 400;
                    $crop = $crop_size;
                    $src_x = $crop_x;
                    $src_y = $crop_y;

                    $tmp_img = imagecreatetruecolor($target, $target);
                    if (!$tmp_img) {
                        throw new \RuntimeException(meel_t('profile.edit_controller.create_canvas_failed'));
                    }

                    if (!imagecopyresampled($tmp_img, $source, 0, 0, $src_x, $src_y, $target, $target, $crop, $crop)) {
                        throw new \RuntimeException(meel_t('profile.edit_controller.process_image_failed'));
                    }
/* reference build: MEeL-C10H12N2O [fca2f03909410198] */

                    $webp_ok = false;
                    if ($ffmpeg_ok) {
                        $tmp_png = sys_get_temp_dir() . '/meel_avatar_' . $user_id . '_' . bin2hex(random_bytes(4)) . '.png';
                        if (imagepng($tmp_img, $tmp_png)) {
                            $tmp_out = $upload_dir . 'user_' . $user_id . '_tmp_' . bin2hex(random_bytes(4)) . '.webp';
                            $cmd = "export LD_LIBRARY_PATH=''; " . escapeshellarg($ffmpeg_bin)
                                . " -y -i " . escapeshellarg($tmp_png)
                                . " -c:v libwebp -q:v 80 "
                                . escapeshellarg($tmp_out) . " 2>&1";
                            $cmd_out = [];
                            exec($cmd, $cmd_out, $ret);
                            if (($ret === 0) && is_file($tmp_out) && filesize($tmp_out) > 0) {
                                $webp_ok = @rename($tmp_out, $upload_path);
                            }
                            @unlink($tmp_out);
                        }
                    }

                    if (!$webp_ok) {
                        $new_name = "user_" . $user_id . ".jpg";
                        $jpg_path = $upload_dir . $new_name;
                        $tmp_jpg = $upload_dir . 'user_' . $user_id . '_tmp_' . bin2hex(random_bytes(4)) . '.jpg';
                        if (!imagejpeg($tmp_img, $tmp_jpg, 80) || !@rename($tmp_jpg, $jpg_path)) {
                            @unlink($tmp_jpg);
                            throw new \RuntimeException(meel_t('profile.edit_controller.save_photo_failed'));
                        }
                        $upload_path = $jpg_path;
                    }
                } finally {
                    if ($tmp_png && is_file($tmp_png)) {
                        @unlink($tmp_png);
                    }
                    if ($tmp_img) {
                        imagedestroy($tmp_img);
                    }
                    if ($source) {
                        imagedestroy($source);
                    }
                }
            }

            $stmt_pic = $conn->prepare("UPDATE users SET profile_picture = ? WHERE id = ?");
            $stmt_pic->bind_param("si", $new_name, $user_id);
            if (!$stmt_pic->execute()) {
                throw new \RuntimeException(meel_t('profile.edit_controller.save_path_failed', ['error' => $stmt_pic->error]));
            }

            $allowed_old = ["user_" . $user_id . ".jpg", "user_" . $user_id . ".webp"];
            if ($old_pic && in_array($old_pic, $allowed_old, true) && $old_pic !== $new_name) {
                $old_path = $upload_dir . $old_pic;
                if (is_file($old_path)) {
                    @unlink($old_path);
                }
            }
        }

        $msg = meel_t('profile.edit_controller.updated');
        $conn->commit();
    } catch (\Throwable $e) {
        $conn->rollback();
        $msg = 'Error: ' . $e->getMessage();
    }
    }
}

$stmt_data = $conn->prepare("SELECT * FROM users WHERE id = ?");
$stmt_data->bind_param("i", $user_id);
$stmt_data->execute();
$data = $stmt_data->get_result()->fetch_assoc() ?: [];
?>
<!DOCTYPE html>
<html lang="<?= meel_locale() ?>">

<head>
<?php
$_META_TITLE = meel_t('profile.edit_page.meta_title');
$_META_DESC = meel_t('profile.edit_page.meta_desc');
include __DIR__ . '/../../partials/link.php';
$scripts_root = '../';
include __DIR__ . '/../../partials/scripts.php';
?>
    <link rel="stylesheet" href="<?= meel_base_url_path() ?>/assets/css/profile/edit.css?v=<?= @filemtime(__DIR__ . '/../../assets/css/profile/edit.css') ?>">
    <link rel="stylesheet" href="<?= meel_base_url_path() ?>/assets/css/shared/light-theme.css?v=<?= @filemtime(__DIR__ . '/../../assets/css/shared/light-theme.css') ?>">
</head>

<body class="text-gray-300 p-6">
    <div class="max-w-md mx-auto mt-10">
        <div class="glass p-8 rounded-[2.5rem] border border-white/5 shadow-2xl">
            <h2 class="text-2xl font-black text-white mb-6 italic"><?= meel_te('profile.edit_page.heading') ?></h2>

            <?php if ($msg): ?>
                <div class="bg-blue-500/10 border border-blue-500/50 text-blue-400 p-3 rounded-xl text-xs mb-4">
                    <?= htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php endif; ?>
            <form action="" method="POST" enctype="multipart/form-data" class="space-y-6">
                <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
                <div class="flex flex-col items-center gap-4">
                    <img id="avatarPreview" src="<?= htmlspecialchars(meel_profile_image_url($data['profile_picture'] ?? '', '../profile/upload/'), ENT_QUOTES, 'UTF-8') ?>" class="w-24 h-24 rounded-3xl object-cover border-2 border-blue-500/30" alt="<?= meel_te('profile.edit_page.avatar_alt') ?>">
                    <label class="cursor-pointer bg-white/5 hover:bg-white/10 px-4 py-2 rounded-xl text-[10px] font-bold tracking-widest uppercase transition">
                        <?= meel_te('profile.edit_page.change_photo') ?>
                        <input id="avatarInput" type="file" name="avatar" class="hidden" accept="image/jpeg,image/png,image/jpg,image/webp">
                    </label>
                    <p id="avatarStatus" class="hidden text-[10px] text-red-400 text-center"></p>
                </div>

                <div id="avatarModal" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4">
                    <div class="absolute inset-0 bg-black/70 backdrop-blur-sm" onclick="batalPreview()"></div>
                    <div class="relative glass rounded-[2rem] border border-white/10 shadow-2xl w-full max-w-xs p-8 text-center">
                        <img src="<?= htmlspecialchars(meel_profile_image_url($data['profile_picture'] ?? '', '../profile/upload/'), ENT_QUOTES, 'UTF-8') ?>" alt="<?= meel_te('profile.edit_page.avatar_current_alt') ?>" class="w-16 h-16 mx-auto mb-2 rounded-2xl object-cover border-2 border-white/10 shadow-lg" title="<?= meel_te('profile.edit_page.avatar_current_title') ?>">
                        <p class="text-xs text-gray-400 uppercase tracking-widest mb-4"><?= meel_te('profile.edit_page.current_photo') ?></p>
                        <h3 class="text-sm font-black text-white uppercase tracking-widest mb-4"><?= meel_te('profile.edit_page.preview_title') ?></h3>
                        <p class="text-[10px] text-gray-400 mb-4"><?= meel_te('profile.edit_page.drag_hint') ?></p>
                        <div id="cropFrame" class="relative h-56 mx-auto mb-4 rounded-2xl overflow-hidden border-2 border-blue-500/30 select-none" style="width:224px;touch-action:none;cursor:grab;background-color:#0b0e14">
                            <img id="modalAvatarPreview" class="absolute select-none" style="max-width:none;top:0;left:0" alt="<?= meel_te('profile.edit_page.preview_alt') ?>" draggable="false">
                            <div class="pointer-events-none absolute top-0 bottom-0 left-1/2 w-px crop-guide" style="transform:translateX(-50%)"></div>
                            <div class="pointer-events-none absolute left-0 right-0 top-1/2 h-px crop-guide" style="transform:translateY(-50%)"></div>
                        </div>
                        <input type="hidden" name="crop_x" id="cropX" value="">
                        <input type="hidden" name="crop_y" id="cropY" value="">
                        <div class="flex gap-3">
                            <button type="button" id="avatarUseBtn" class="flex-1 bg-blue-600 hover:bg-blue-500 text-white font-bold py-3 rounded-2xl transition-all text-[10px] uppercase tracking-widest shadow-lg shadow-blue-600/20"><?= meel_te('profile.edit_page.use') ?></button>
                            <button type="button" id="avatarCancelBtn" class="flex-1 bg-white/5 hover:bg-white/10 text-gray-400 font-bold py-3 rounded-2xl transition-all text-[10px] uppercase tracking-widest border border-white/10"><?= meel_te('common.action.cancel') ?></button>
                        </div>
                    </div>
                </div>

                <div class="space-y-2">
                    <label class="text-[10px] font-bold text-gray-400 uppercase tracking-widest ml-1"><?= meel_te('profile.edit_page.bio_label') ?></label>
                    <textarea name="bio" rows="4" class="w-full bg-[#0b0e14] border border-white/5 rounded-2xl p-4 text-sm focus:outline-none focus:border-blue-600 transition"><?= htmlspecialchars($data['bio'] ?? MEEL_DEFAULT_BIO, ENT_QUOTES, 'UTF-8') ?></textarea>
                </div>

                <button name="update_profile" class="w-full bg-blue-600 hover:bg-blue-500 text-white font-bold py-4 rounded-2xl transition-all shadow-lg shadow-blue-600/20">
                    <?= meel_te('profile.edit_page.save') ?>
                </button>
            </form>

            <a href="../profile/<?= $_SESSION['username'] ?>" class="block text-center mt-6 text-xs text-gray-600 hover:text-gray-400"><?= meel_te('profile.edit_page.cancel_back') ?></a>
        </div>
    </div>
    <script src="../assets/js/profile/avatar-crop.js?v=<?= filemtime(__DIR__ . '/../../assets/js/profile/avatar-crop.js') ?>"></script>
</body>

</html>
