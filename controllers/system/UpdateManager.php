<?php
class UpdateManager
{
    private mysqli $db;
    private array $flash = [];

    public function __construct(mysqli $db)
    {
        $this->db = $db;
    }

    public function handle(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') return;
        if (!function_exists('is_admin') || !is_admin($this->db)) return;

        if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
            $this->setFlash('error', meel_t('common.update_manager.csrf_invalid'));
            $this->redirect();
            return;
        }

        $action = $_POST['action'] ?? '';

        match ($action) {
            'sidebar' => $this->saveSidebar(),
            'update' => $this->saveUpdate(),
            'edit_update' => $this->saveEditUpdate(),
            'delete_update' => $this->deleteUpdate(),
            default => null,
        };
    }

    private function saveSidebar(): void
    {
        $imp = $this->clean($_POST['important'] ?? '');
        $ann = $this->clean($_POST['announcement'] ?? '');

        $stmt = $this->db->prepare(
            "UPDATE sidebar_settings SET important_content = ?, announcement_content = ? WHERE id = 1"
        );
        $stmt->bind_param('ss', $imp, $ann);
        $ok = $stmt->execute();
        $stmt->close();

        $this->setFlash(
            $ok ? 'success' : 'error',
            $ok ? meel_t('common.update_manager.sidebar_updated')
                : meel_t('common.update_manager.sidebar_failed', ['error' => $this->db->error])
        );

        $this->redirect();
    }

    private function saveUpdate(): void
    {
        $version = $this->clean($_POST['version'] ?? '');
        $content = $this->clean($_POST['content'] ?? '');
        $date = $_POST['created_at'] ?? '';

        if ($version === '' || $content === '') {
            $this->setFlash('error', meel_t('common.update_manager.version_empty'));
            $this->redirect();
            return;
        }

        if (!$date || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $date = date('Y-m-d');
        }

        $stmt = $this->db->prepare(
            "INSERT INTO updates (version, content, created_at) VALUES (?, ?, ?)"
        );
        $stmt->bind_param('sss', $version, $content, $date);
        $ok = $stmt->execute();
        $stmt->close();

        $this->setFlash(
            $ok ? 'success' : 'error',
            $ok ? meel_t('common.update_manager.update_added', ['version' => $version])
                : meel_t('common.update_manager.update_save_failed', ['error' => $this->db->error])
        );

        $this->redirect();
    }

    private function saveEditUpdate(): void
    {
        $id = (int)($_POST['id'] ?? 0);
        $version = $this->clean($_POST['version'] ?? '');
        $content = $this->clean($_POST['content'] ?? '');
        $date = $_POST['created_at'] ?? '';

        if ($id <= 0 || $version === '' || $content === '') {
            $this->setFlash('error', meel_t('common.update_manager.form_invalid'));
            $this->redirect();
            return;
        }

        if (!$date || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $date = date('Y-m-d');
        }

        $stmt = $this->db->prepare(
            "UPDATE updates SET version = ?, content = ?, created_at = ? WHERE id = ?"
        );
        $stmt->bind_param('sssi', $version, $content, $date, $id);
        $ok = $stmt->execute();
        $stmt->close();

        $this->setFlash(
            $ok ? 'success' : 'error',
            $ok ? meel_t('common.update_manager.update_updated', ['version' => $version])
                : meel_t('common.update_manager.update_update_failed', ['error' => $this->db->error])
        );

        $this->redirect();
    }

    private function deleteUpdate(): void
    {
        $id = (int)($_POST['id'] ?? 0);

        if ($id <= 0) {
            $this->setFlash('error', meel_t('common.update_manager.id_invalid'));
            $this->redirect();
            return;
        }

        $stmt = $this->db->prepare("DELETE FROM updates WHERE id = ?");
        $stmt->bind_param('i', $id);
        $ok = $stmt->execute();
        $stmt->close();

        $this->setFlash(
            $ok ? 'success' : 'error',
            $ok ? meel_t('common.update_manager.note_deleted')
                : meel_t('common.update_manager.update_delete_failed', ['error' => $this->db->error])
        );

        $this->redirect();
    }

    public function getSidebarData(): array
    {
        $result = $this->db->query("SELECT * FROM sidebar_settings WHERE id = 1 LIMIT 1");
        return $result ? ($result->fetch_assoc() ?? []) : [];
    }

    public function getUpdates(): array
    {
        $result = $this->db->query("SELECT * FROM updates ORDER BY created_at DESC, id DESC");
        if (!$result) return [];
        $rows = [];
        while ($row = $result->fetch_assoc()) $rows[] = $row;
        return $rows;
    }

    public function getFlash(): array
    {
        if ($this->flash) return $this->flash;

        if (!empty($_SESSION['flash'])) {
            $flash = $_SESSION['flash'];
            unset($_SESSION['flash']);
            return $flash;
        }

        return [];
    }

    private function setFlash(string $type, string $msg): void
    {
        $this->flash = ['type' => $type, 'msg' => $msg];
        $_SESSION['flash'] = $this->flash;
    }

    private function clean(string $val): string
    {
        return trim($val);
    }

    private function redirect(): void
    {
        header("Location: " . base_url('/update'));
        exit;
    }
}

/* reference build: MEeL-C5H9NO2 [976bdde92a1c9529] */