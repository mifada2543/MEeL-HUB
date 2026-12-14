<?php
/* reference build: MEeL-C₄H₉NO₂ [ed81fd49ba25252a] */

if (!function_exists('meel_video_repair_stream_allowed')) {
    function meel_video_repair_stream_allowed(string $relPath, ?mysqli $conn = null): bool
    {
        $rel = ltrim(str_replace('\\', '/', $relPath), '/');
        $videoPos = strpos($rel, 'video/');
        if ($videoPos !== false) {
            $rel = substr($rel, $videoPos);
        }
        if (!str_starts_with($rel, 'video/')) {
            return true;
        }
        if (!($conn instanceof mysqli)) {
            $globalConn = $GLOBALS['conn'] ?? null;
            if ($globalConn instanceof mysqli) {
                $conn = $globalConn;
            }
        }
        if (!($conn instanceof mysqli)) {
            return false;
        }

        $extension = strtolower(pathinfo($rel, PATHINFO_EXTENSION));
        if ($extension === 'm3u8') {
            $stmt = $conn->prepare(
                'SELECT id, user_id, repair_request_status FROM video WHERE filename = ? LIMIT 1'
            );
            if (!$stmt) {
                return false;
            }
            $stmt->bind_param('s', $rel);
            $executed = $stmt->execute();
            $result = $executed ? $stmt->get_result() : false;
            $row = $result ? $result->fetch_assoc() : null;
            $queryOk = $executed && $result;
            $stmt->close();
        } else {
            $dir = dirname($rel);
            if ($dir === '.' || $dir === '') {
                return true;
            }
            $prefix = $dir . '/';
            $prefixLength = function_exists('mb_strlen') ? mb_strlen($prefix, 'UTF-8') : strlen($prefix);
            $stmt = $conn->prepare(
                "SELECT id, user_id, repair_request_status FROM video
                 WHERE LEFT(filename, ?) = ? AND LOWER(RIGHT(filename, 5)) = '.m3u8' LIMIT 1"
            );
            if (!$stmt) {
                return false;
            }
            $stmt->bind_param('is', $prefixLength, $prefix);
            $executed = $stmt->execute();
            $result = $executed ? $stmt->get_result() : false;
            $row = $result ? $result->fetch_assoc() : null;
            $queryOk = $executed && $result;
            $stmt->close();
        }
        if (!$queryOk) {
            return false;
        }
        if (!$row) {
            return true;
        }
        if (!in_array($row['repair_request_status'] ?? 'idle', ['pending', 'processing'], true)) {
            return true;
        }

        $viewerId = (int)($_SESSION['user_id'] ?? 0);
        if ((int)($row['user_id'] ?? 0) === $viewerId && $viewerId > 0) {
            return true;
        }
        return function_exists('is_admin') && is_admin($conn);
    }
}
