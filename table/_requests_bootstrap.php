<?php
/**
 * Wspólny start stron i endpointów obsługi zgłoszeń od klientów.
 * Sesja + CSRF (session_config), baza, uprawnienia (administrator albo pracownik z requests_access), wyłącznik modułu.
 * Endpoint JSON definiuje przed includem RQ_JSON - wtedy błędy są zwracane jako JSON, a nie przekierowanie.
 * Ukrycie ikony nie jest zabezpieczeniem: kontrola dostępu jest tutaj, po stronie serwera.
 */
require_once __DIR__ . '/../sys-backend/session_config.php';
require_once __DIR__ . '/../sys-backend/db_connect.php';
require_once __DIR__ . '/../sys-backend/audit.php';
require_once __DIR__ . '/../sys-backend/requests_lib.php';

/** @var mysqli $conn */
/** @var string $userName */
/** @var int|string $userId */

$isAdmin = (int)($_SESSION['user_permissions'] ?? 0) === 1;

$rqDeny = static function (int $code, string $message): void {
    http_response_code($code);
    if (defined('RQ_JSON')) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'message' => $message], JSON_UNESCAPED_UNICODE);
    } else {
        echo $message;
    }
    exit;
};

if (!rq_user_can_access($conn, (int)($userId ?? 0), (int)($_SESSION['user_permissions'] ?? 0))) {
    $rqDeny(403, 'Brak dostępu.');
}
if (!defined('RQ_JSON')) {
    migrator_gate($conn);
}
if (!rq_enabled($conn)) {
    if (defined('RQ_JSON')) {
        $rqDeny(403, 'Moduł zgłoszeń jest wyłączony.');
    }
    http_response_code(403);
    echo '<!DOCTYPE html><html lang="pl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Zgłoszenia</title></head>'
        . '<body style="font-family:sans-serif;max-width:560px;margin:15vh auto;padding:0 16px">'
        . '<h2>Moduł zgłoszeń od klientów jest wyłączony</h2>'
        . '<p>Administrator może go włączyć w: Ustawienia &rarr; Ustawienia &rarr; Zgłoszenia od klientów.</p>'
        . '<p><a href="index.php">&larr; Kalendarz</a></p></body></html>';
    exit;
}
