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
    $zip = backup_zip_path($id);
} catch (Throwable $e) {
    $zip = null;
}
if ($zip === null) {
    http_response_code(404);
    echo 'Nie znaleziono kopii.';
    exit;
}

audit_log($conn, (string)$userName, 'kopia_zapasowa', 'pobrano ' . $id);

// zwalniamy sesję, żeby wielominutowe pobieranie nie blokowało reszty aplikacji
session_write_close();
while (ob_get_level() > 0) {
    ob_end_clean();
}
header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="mcl-backup-' . $id . '.zip"');
header('Content-Length: ' . filesize($zip));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($zip);
exit;
