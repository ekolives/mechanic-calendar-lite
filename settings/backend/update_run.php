<?php
/**
 * Sterowanie aktualizacją (JSON). Akcje: start, step, rollback. Tylko administrator, POST + CSRF (nagłówek X-CSRF-Token).
 * Licencję i wszystkie warunki sprawdza serwer - wyszarzony przycisk w interfejsie nie jest zabezpieczeniem.
 */
require_once __DIR__ . '/../../sys-backend/session_config.php';
require_once __DIR__ . '/../../sys-backend/db_connect.php';
require_once __DIR__ . '/../../sys-backend/updater.php';

/** @var mysqli $conn */
/** @var string $userName */

require_admin();
require_post();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
session_write_close();   // długie kroki nie blokują reszty aplikacji (sesja nie jest tu już zmieniana)

$out = static function (array $data, int $code = 200): void {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
};

try {
    $action = (string)($_POST['action'] ?? '');
    switch ($action) {
        case 'start':
            $r = update_start($conn, (string)$userName);
            $out($r, $r['ok'] ? 200 : 409);
        case 'step':
            // kolejne kroki wymagają ważnej licencji tylko do momentu wykonania kopii; potem aktualizację trzeba dokończyć
            $r = update_run_step($conn);
            $out($r + ['status' => update_status()], $r['ok'] ? 200 : 409);
        case 'rollback':
            $r = update_manual_rollback($conn, (string)$userName);
            $out($r + ['status' => update_status()], !empty($r['ok']) ? 200 : 409);
        default:
            $out(['ok' => false, 'error' => 'Nieznana akcja.'], 400);
    }
} catch (Throwable $e) {
    error_log('update_run: ' . $e->getMessage());
    $out(['ok' => false, 'error' => $e->getMessage()], 500);
}
