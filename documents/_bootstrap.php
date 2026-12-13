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

require_admin();
migrator_gate($conn);

/** @var mysqli $conn */
/** @var string $userName */
/** @var int|string $userId */
