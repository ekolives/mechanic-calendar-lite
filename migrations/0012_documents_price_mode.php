<?php
/**
 * 0012: tryb wpisywania cen (documents.price_mode: net / gross) i cena jednostkowa brutto pozycji (document_items.unit_gross).
 * Istniejące dokumenty zostają w trybie "net"; unit_gross jest uzupełniane z ceny netto i stawki VAT. Idempotentna.
 */
return [
    'description' => 'Dokumenty: ceny w netto lub brutto (price_mode, unit_gross)',
    'up' => static function (mysqli $conn): void {
        mig_add_column($conn, 'documents', 'price_mode', "varchar(5) NOT NULL DEFAULT 'net' COMMENT 'net / gross: w jakiej cenie wpisywane są pozycje'");
        if (!mig_column_exists($conn, 'document_items', 'unit_gross')) {
            mig_exec($conn, "ALTER TABLE `document_items` ADD `unit_gross` decimal(12,2) NOT NULL DEFAULT 0.00 AFTER `unit_net`");
            mig_exec($conn, "UPDATE `document_items` SET `unit_gross` = ROUND(`unit_net` * (1 + `vat_rate` / 100), 2)");
        }
    },
];
