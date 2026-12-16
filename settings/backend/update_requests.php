<?php
/**
 * Zapis ustawień modułu zgłoszeń od klientów (tylko administrator): wyłącznik, nazwa i telefon firmy na ekranie potwierdzenia,
 * okres przechowywania odrzuconych zgłoszeń. Zmiana trafia do audytu.
 */
require_once __DIR__ . '/../../sys-backend/session_config.php';
require_once __DIR__ . '/../../sys-backend/db_connect.php';
require_once __DIR__ . '/../../sys-backend/audit.php';
require_once __DIR__ . '/../../sys-backend/requests_lib.php';

require_admin();
require_post();

$_SESSION['active_tab'] = '5';
$back = '../index.php?tab=5&section=requests';

if (!mig_table_exists($conn, 'request_settings')) {
    fail_redirect('Brak tabel modułu zgłoszeń. Wykonaj aktualizację bazy.', $back);
}

$enabled = (string)($_POST['requests_enabled'] ?? '0') === '1' ? '1' : '0';
$phone = trim((string)($_POST['company_phone'] ?? ''));
$name = trim((string)($_POST['company_name'] ?? ''));
$days = (int)($_POST['retention_days'] ?? 90);

if (mb_strlen($phone, 'UTF-8') > 40) {
    fail_redirect('Telefon firmy jest za długi (maks. 40 znaków).', $back);
}
if (mb_strlen($name, 'UTF-8') > 100) {
    fail_redirect('Nazwa firmy jest za długa (maks. 100 znaków).', $back);
}
if ($days < 0 || $days > 3650) {
    fail_redirect('Okres przechowywania musi być w zakresie 0-3650 dni.', $back);
}

$before = [
    'requests_enabled' => rq_setting($conn, 'requests_enabled', '0'),
    'company_phone' => rq_setting($conn, 'company_phone', ''),
    'company_name' => rq_setting($conn, 'company_name', ''),
    'retention_days' => rq_setting($conn, 'retention_days', '90'),
];
$after = ['requests_enabled' => $enabled, 'company_phone' => $phone, 'company_name' => $name, 'retention_days' => (string)$days];

$changes = [];
foreach ($after as $key => $value) {
    if ($before[$key] !== $value) {
        rq_set_setting($conn, $key, $value);
        $changes[] = $key . ': "' . $before[$key] . '" -> "' . $value . '"';
    }
}
if ($changes) {
    audit_log($conn, (string)$userName, 'zgloszenia_ustawienia', implode('; ', $changes));
}

flash_set('settings_ok', $changes ? 'Zapisano ustawienia zgłoszeń.' : 'Brak zmian.');
header('Location: ' . $back);
exit;
