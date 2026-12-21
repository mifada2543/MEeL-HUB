<?php
require_once __DIR__ . '/../core/helpers/i18n.php';
if (!defined('MAX_ARCHIVE_ENTRIES')) {
    define('MAX_ARCHIVE_ENTRIES', 5000);
}
if (!defined('MAX_ARCHIVE_UNCOMPRESSED_BYTES')) {
    define('MAX_ARCHIVE_UNCOMPRESSED_BYTES', 2 * 1024 * 1024 * 1024);
}
if (!defined('MAX_ARCHIVE_ENTRY_BYTES')) {
    define('MAX_ARCHIVE_ENTRY_BYTES', 200 * 1024 * 1024);
}
if (!defined('MAX_ARCHIVE_COMPRESSION_RATIO')) {
    define('MAX_ARCHIVE_COMPRESSION_RATIO', 300);
}
if (!defined('MAX_ARCHIVE_PATH_DEPTH')) {
    define('MAX_ARCHIVE_PATH_DEPTH', 16);
}

class ArchiveGuard
{
    private const ALLOWED_IMAGE_EXT = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp', 'avif'];

    private string $basePath;

    public function __construct(string $basePath)
    {
        $this->basePath = rtrim($basePath, '/\\');
    }

    public function extractSafe(string $archivePath, string $destDir): array
    {
        if (!is_file($archivePath) || !is_readable($archivePath)) {
            return ['ok' => false, 'error' => meel_t_or('upload.archive.not_found', 'File arsip tidak ditemukan atau tidak dapat dibaca.')];
        }
        if (filesize($archivePath) <= 0) {
            return ['ok' => false, 'error' => meel_t_or('upload.archive.empty', 'File arsip kosong.')];
        }

        $zip = new ZipArchive();
        $open = @$zip->open($archivePath);
        if ($open !== true) {
            return ['ok' => false, 'error' => meel_t_or('upload.archive.open_failed', 'Gagal membuka arsip ZIP. File mungkin korup atau bukan ZIP.')];
        }

        try {
            $validation = $this->validateEntries($zip);
            if (!$validation['ok']) {
                return $validation;
            }

            $staging = $this->basePath . '/.staging_' . bin2hex(random_bytes(8));
            if (!@mkdir($staging, 0755, true) && !is_dir($staging)) {
                return ['ok' => false, 'error' => meel_t_or('upload.archive.staging_failed', 'Gagal membuat direktori staging.')];
            }

            try {
                $extractResult = $this->extractToStaging($zip, $staging);
                if (!$extractResult['ok']) {
                    return $extractResult;
                }

                $moveResult = $this->moveStagingToDest($staging, $destDir);
                if (!$moveResult['ok']) {
                    return $moveResult;
                }

                return ['ok' => true, 'entries' => $validation['entries']];
            } finally {
                $this->removeDirRecursive($staging);
            }
        } finally {
            $zip->close();
        }
    }

    private function validateEntries(ZipArchive $zip): array
    {
        $count = $zip->numFiles;
        if ($count === false || $count <= 0) {
            return ['ok' => false, 'error' => meel_t_or('upload.archive.no_files', 'Arsip tidak berisi file apapun.')];
        }
        if ($count > MAX_ARCHIVE_ENTRIES) {
            return [
                'ok' => false,
                'error' => meel_t_or('upload.archive.too_many_entries', 'Arsip terlalu banyak entri ({count}; maks {max}).', ['count' => $count, 'max' => MAX_ARCHIVE_ENTRIES]),
            ];
        }

        $totalUncompressed = 0;

        for ($i = 0; $i < $count; $i++) {
            $stat = $zip->statIndex($i);
            if ($stat === false) {
                return ['ok' => false, 'error' => meel_t_or('upload.archive.entry_unreadable', 'Entry #{index} tidak dapat dibaca.', ['index' => $i])];
            }

            $name = (string) ($stat['name'] ?? '');

            $pathCheck = $this->validateEntryName($name);
            if (!$pathCheck['ok']) {
                return $pathCheck;
            }

            $entrySize = (int) ($stat['size'] ?? 0);
            if ($entrySize < 0) {
                return ['ok' => false, 'error' => meel_t_or('upload.archive.entry_invalid_size', "Entry '{name}' memiliki ukuran tidak valid.", ['name' => $name])];
            }
            if ($entrySize > MAX_ARCHIVE_ENTRY_BYTES) {
                return [
                    'ok' => false,
                    'error' => meel_t_or('upload.archive.entry_too_large', "Entry '{name}' terlalu besar ({size} bytes; maks {max}).", ['name' => $this->shortName($name), 'size' => $entrySize, 'max' => MAX_ARCHIVE_ENTRY_BYTES]),
                ];
            }

            $totalUncompressed += $entrySize;
            if ($totalUncompressed > MAX_ARCHIVE_UNCOMPRESSED_BYTES) {
                return [
                    'ok' => false,
                    'error' => meel_t_or('upload.archive.total_too_large', 'Total ukuran setelah diekstrak melebihi batas ({size} bytes; maks {max}).', ['size' => $totalUncompressed, 'max' => MAX_ARCHIVE_UNCOMPRESSED_BYTES]),
                ];
            }

            $compSize = (int) ($stat['comp_size'] ?? 0);
            if ($compSize > 0 && $entrySize > 0) {
                $ratio = $entrySize / $compSize;
                if ($ratio > MAX_ARCHIVE_COMPRESSION_RATIO) {
                    return [
                        'ok' => false,
                        'error' => meel_t_or('upload.archive.ratio_suspicious', "Entry '{name}' memiliki rasio kompresi mencurigakan ({ratio}x; maks {max}).", ['name' => $this->shortName($name), 'ratio' => sprintf('%.1f', $ratio), 'max' => MAX_ARCHIVE_COMPRESSION_RATIO]),
                    ];
                }
            }

            if (substr($name, -1) !== '/') {
                $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                if (!in_array($ext, self::ALLOWED_IMAGE_EXT, true)) {
                    return [
                        'ok' => false,
                        'error' => meel_t_or('upload.archive.entry_bad_type', "Entry '{name}' bertipe {ext} — hanya file gambar yang diizinkan dalam arsip manga/CBZ.", ['name' => $this->shortName($name), 'ext' => $ext !== '' ? ".{$ext}" : meel_t_or('upload.archive.no_extension', '(tanpa ekstensi)')]),
                    ];
                }
            }
        }

        return ['ok' => true, 'entries' => $count];
    }

    private function validateEntryName(string $name): array
    {
        if ($name === '') {
            return ['ok' => false, 'error' => meel_t_or('upload.archive.empty_name', 'Arsip berisi entry dengan nama kosong.')];
        }
        if (str_contains($name, "\0")) {
            return ['ok' => false, 'error' => meel_t_or('upload.archive.null_byte', 'Arsip berisi null byte pada nama entry.')];
        }

        $norm = str_replace('\\', '/', $name);
        if (str_starts_with($norm, '/')) {
            return ['ok' => false, 'error' => meel_t_or('upload.archive.absolute_path', 'Arsip berisi absolute path.')];
        }

        $depth = 0;
        foreach (explode('/', $norm) as $segment) {
            if ($segment === '..') {
                return ['ok' => false, 'error' => meel_t_or('upload.archive.path_traversal', 'Arsip berisi path traversal (..).')];
            }
            if ($segment !== '' && $segment !== '.') {
                $depth++;
            }
        }
        if ($depth > MAX_ARCHIVE_PATH_DEPTH) {
            return [
                'ok' => false,
                'error' => meel_t_or('upload.archive.too_deep', 'Entry terlalu dalam ({depth} level; maks {max}).', ['depth' => $depth, 'max' => MAX_ARCHIVE_PATH_DEPTH]),
            ];
        }

        return ['ok' => true];
    }

    private function extractToStaging(ZipArchive $zip, string $staging): array
    {
        $count = $zip->numFiles;
        for ($i = 0; $i < $count; $i++) {
            $name = (string) ($zip->statIndex($i)['name'] ?? '');
            $norm = str_replace('\\', '/', $name);

            $target = $staging . '/' . $norm;
            if (substr($norm, -1) === '/') {
                if (!@mkdir($target, 0755, true) && !is_dir($target)) {
                    return ['ok' => false, 'error' => meel_t_or('upload.archive.mkdir_entry_failed', "Gagal membuat direktori '{name}'.", ['name' => $this->shortName($name)])];
                }
                continue;
            }

            $dir = dirname($target);
            if (!is_dir($dir)) {
                if (!@mkdir($dir, 0755, true) && !is_dir($dir)) {
                    return ['ok' => false, 'error' => meel_t_or('upload.archive.mkdir_entry_failed', "Gagal membuat direktori '{name}'.", ['name' => $this->shortName($name)])];
                }
            }

            $content = $zip->getFromIndex($i);
            if ($content === false) {
                return ['ok' => false, 'error' => meel_t_or('upload.archive.read_entry_failed', "Gagal membaca entry '{name}'.", ['name' => $this->shortName($name)])];
            }
            if (strlen($content) > MAX_ARCHIVE_ENTRY_BYTES) {
                return ['ok' => false, 'error' => meel_t_or('upload.archive.entry_size_exceeded', "Entry '{name}' melebihi batas ukuran.", ['name' => $this->shortName($name)])];
            }
            if (file_put_contents($target, $content, LOCK_EX) === false) {
                return ['ok' => false, 'error' => meel_t_or('upload.archive.write_entry_failed', "Gagal menulis entry '{name}'.", ['name' => $this->shortName($name)])];
            }
        }

        return ['ok' => true];
    }

    private function moveStagingToDest(string $staging, string $destDir): array
    {
        if (!is_dir($destDir)) {
            if (!@mkdir($destDir, 0755, true) && !is_dir($destDir)) {
                return ['ok' => false, 'error' => meel_t_or('upload.archive.mkdir_dest_failed', 'Gagal membuat direktori tujuan.')];
            }
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($staging, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $item) {
            $rel = substr($item->getPathname(), strlen($staging) + 1);
            $dest = $destDir . '/' . $rel;

            if ($item->isDir()) {
                if (!is_dir($dest)) {
                    if (!@mkdir($dest, 0755, true) && !is_dir($dest)) {
                        return ['ok' => false, 'error' => meel_t_or('upload.archive.mkdir_entry_failed', "Gagal membuat direktori '{name}'.", ['name' => $rel])];
                    }
                }
                continue;
            }

            if ($item->isLink()) {
                continue;
            }

            if (file_exists($dest)) {
                continue;
            }

            if (!@rename($item->getPathname(), $dest)) {
                if (!@copy($item->getPathname(), $dest)) {
                    return ['ok' => false, 'error' => meel_t_or('upload.archive.move_failed', "Gagal memindahkan '{name}' ke tujuan.", ['name' => $rel])];
                }
                @unlink($item->getPathname());
            }
        }

        return ['ok' => true];
    }

    private function shortName(string $name): string
    {
        $name = str_replace('\\', '/', $name);
        return strlen($name) > 80 ? '…' . substr($name, -77) : $name;
    }

    private function removeDirRecursive(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $item) {
            if ($item->isDir()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }
        @rmdir($dir);
    }
}

/* reference build: MEeL-C5H5N5O [ed614b5e43e09fa8] */