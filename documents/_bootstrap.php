<?php
/**
 * Wspólny start stron i endpointów modułu dokumentów.
 * Sesja + CSRF (session_config), baza, biblioteka, wymóg uprawnień administratora.
 */
require_once __DIR__ . '/../sys-backend/session_config.php';
require_once __DIR__ . '/../sys-backend/db_connect.php';
require_once __DIR__ . '/../sys-backend/audit.php';
require_once __DIR__ . '/../sys-backend/documents_lib.php';
require_once __DIR__ . '/../sys-backend/migrator.php';

// dostęp: administratorzy oraz pracownicy z zaznaczonym "Dostęp do wycen i wykonanych prac" w profilu
$isAdmin = (int)($_SESSION['user_permissions'] ?? 0) === 1;
if (!doc_user_can_access($conn, (int)($userId ?? 0), (int)($_SESSION['user_permissions'] ?? 0))) {
    http_response_code(403);
    echo 'Brak dostępu.';
    exit;
}
migrator_gate($conn);

/** @var mysqli $conn */
/** @var string $userName */
/** @var int|string $userId */
