<?php
/**
 * 0006: documents.status (draft / final). Istniejące dokumenty dostają "draft", żeby pozostały edytowalne. Idempotentna.
 */
return [
    'description' => 'Dokumenty: status (szkic / zatwierdzony)',
    'up' => static function (mysqli $conn): void {
        mig_add_column($conn, 'documents', 'status', "varchar(10) NOT NULL DEFAULT 'draft' COMMENT 'draft / final'");
    },
];
