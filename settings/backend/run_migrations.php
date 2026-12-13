<?php
require_once __DIR__ . '/../../sys-backend/session_config.php';
require_once __DIR__ . '/../../sys-backend/db_connect.php';
require_once __DIR__ . '/../../sys-backend/audit.php';
require_once __DIR__ . '/../../sys-backend/migrator.php';

/** @var mysqli $conn */
/** @var string $userName */

require_admin();
require_post();

$back = '../migrate.php';
$result = migrator_run($conn, (string)$userName);

if ($result['done']) {
    audit_log($conn, (string)$userName, 'migracje_bazy', implode(', ', array_keys($result['done'])));
}
if ($result['error'] !== null) {
    $prefix = $result['failed'] !== null ? 'Migracja ' . $result['failed'] . ' nie powiodła się: ' : '';
    fail_redirect($prefix . $result['error'], $back);
}

flash_set('migrate_ok', $result['done']
    ? 'Wykonano migracje: ' . implode(', ', array_keys($result['done'])) . '.'
    : 'Brak migracji do wykonania.');
header('Location: ' . $back);
exit;
