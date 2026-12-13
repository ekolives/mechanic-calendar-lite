<?php
/**
 * 0008: rabat procentowy - document_items.discount_pct (na pozycji) i documents.discount_pct (na cały dokument). Idempotentna.
 */
return [
    'description' => 'Dokumenty: rabat na pozycji i na cały dokument',
    'up' => static function (mysqli $conn): void {
        mig_add_column($conn, 'document_items', 'discount_pct', "decimal(5,2) NOT NULL DEFAULT 0.00 AFTER `vat_rate`");
        mig_add_column($conn, 'documents', 'discount_pct', "decimal(5,2) NOT NULL DEFAULT 0.00 COMMENT 'rabat na cały dokument (%)'");
    },
];
