<?php
require_once __DIR__ . '/../../sys-backend/session_config.php';
require_once __DIR__ . '/../../sys-backend/db_connect.php';
require_once __DIR__ . '/../../sys-backend/audit.php';
require_once __DIR__ . '/../../sys-backend/backup.php';

/** @var mysqli $conn */
/** @var string $userName */

require_admin();
require_post();

$back = '../index.php?tab=5&section=backups';
try {
    $m = backup_create($conn, (string)$userName, 'manual');
    audit_log($conn, (string)$userName, 'kopia_zapasowa', 'utworzono ' . $m['id']);
    flash_set('backup_ok', 'Utworzono kopię zapasową ' . $m['id'] . ' (' . round($m['zip_bytes'] / 1048576, 1) . ' MB).');
} catch (Throwable $e) {
    error_log('backup_create: ' . $e->getMessage());
    flash_set('backup_error', 'Nie udało się utworzyć kopii: ' . $e->getMessage());
}
header('Location: ' . $back);
exit;
