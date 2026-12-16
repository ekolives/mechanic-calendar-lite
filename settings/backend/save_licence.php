<?php
require_once __DIR__ . '/../../sys-backend/session_config.php';
require_once __DIR__ . '/../../sys-backend/db_connect.php';
require_once __DIR__ . '/../../sys-backend/audit.php';
require_once __DIR__ . '/../../sys-backend/migrator.php';
require_once __DIR__ . '/../../sys-backend/licence.php';

/** @var mysqli $conn */
/** @var string $userName */

require_admin();
require_post();

$back = '../index.php?tab=5&section=licence';
$fail = static function (string $message) use ($back): void {
    flash_set('licence_error', $message);
    header('Location: ' . $back);
    exit;
};

if (!migrator_is_current($conn)) {
    $fail('Najpierw uruchom migracje bazy danych.');
}

$key = trim((string)($_POST['licence_key'] ?? ''));
if (strlen($key) > 2000) {
    $fail('Klucz jest za długi.');
}

// pusty klucz = usunięcie licencji
if ($key === '') {
    app_meta_set($conn, 'licence_key', '');
    audit_log($conn, (string)$userName, 'licencja', 'usunięto klucz');
    flash_set('licence_ok', 'Usunięto klucz licencji.');
    header('Location: ' . $back);
    exit;
}

$check = licence_verify($key, licence_installation_id($conn));
switch ($check['state']) {
    case 'unavailable':
        $fail(licence_unavailable_message($check['reason'] ?? null));
    case 'invalid':
        $fail('Nieprawidłowy klucz licencji.');
    case 'mismatch':
        $fail('Ten klucz nie jest przypisany do tej instalacji.');
    case 'expired':
        $fail('Ta licencja wygasła ' . $check['exp'] . '.');
}

app_meta_set($conn, 'licence_key', $key);
audit_log($conn, (string)$userName, 'licencja', 'zapisano klucz, ważny do ' . $check['exp']);
flash_set('licence_ok', 'Zapisano klucz licencji. Ważna do ' . $check['exp'] . '.');
header('Location: ' . $back);
exit;
