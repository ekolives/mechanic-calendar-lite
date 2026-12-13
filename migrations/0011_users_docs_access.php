<?php
/**
 * 0011: users.docs_access - dostęp pracownika do modułu wycen i wykonanych prac (administrator ma dostęp zawsze).
 * Domyślnie 0, więc po aktualizacji nic się nie zmienia dla nikogo poza administratorami. Idempotentna.
 */
return [
    'description' => 'Użytkownicy: dostęp do dokumentów (docs_access)',
    'up' => static function (mysqli $conn): void {
        mig_add_column($conn, 'users', 'docs_access', "tinyint(1) NOT NULL DEFAULT 0 COMMENT 'dostęp do wycen i wykonanych prac (administrator ma zawsze)'");
    },
];
