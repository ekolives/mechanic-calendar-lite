<?php
require_once __DIR__ . '/../../sys-backend/session_config.php';
require_once __DIR__ . '/../../sys-backend/db_connect.php';
require_once __DIR__ . '/../../sys-backend/audit.php';
require_once __DIR__ . '/../../sys-backend/backup.php';

/** @var mysqli $conn */
/** @var string $userName */

require_admin();
require_post();

$id = (string)($_POST['id'] ?? '');
try {
    $ok = backup_delete($id);
} catch (Throwable $e) {
    $ok = false;
}
if ($ok) {
    audit_log($conn, (string)$userName, 'kopia_zapasowa', 'usunięto ' . $id);
    flash_set('backup_ok', 'Usunięto kopię ' . $id . '.');
} else {
    flash_set('backup_error', 'Nie udało się usunąć kopii.');
}
header('Location: ../index.php?tab=5&section=backups');
exit;
