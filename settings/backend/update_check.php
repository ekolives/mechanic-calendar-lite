<?php
require_once __DIR__ . '/../../sys-backend/session_config.php';
require_once __DIR__ . '/../../sys-backend/db_connect.php';
require_once __DIR__ . '/../../sys-backend/updater.php';

/** @var mysqli $conn */

require_admin();
require_post();

// "Sprawdź" działa zawsze, także bez licencji - nic nie pobiera ani nie zmienia (poza zapisem wyniku w cache)
try {
    if (!migrator_is_current($conn)) {
        throw new RuntimeException('Najpierw uruchom migracje bazy danych.');
    }
    $r = update_check($conn, true);
    flash_set('update_ok', $r['newer'] ? 'Dostępna jest nowa wersja ' . $r['release']['version'] . '.' : 'Masz aktualną wersję ' . $r['installed'] . '.');
} catch (Throwable $e) {
    error_log('update_check: ' . $e->getMessage());
    flash_set('update_error', 'Nie udało się sprawdzić aktualizacji: ' . $e->getMessage());
}
header('Location: ../index.php?tab=5&section=updates');
exit;
