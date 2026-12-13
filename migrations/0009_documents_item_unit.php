<?php
/**
 * 0009: document_items.unit (jednostka: szt., godz., kpl., usł., para).
 * Istniejące pozycje: robocizna dostaje "godz.", reszta "szt.". Idempotentna - uzupełnia tylko świeżo dodaną kolumnę.
 */
return [
    'description' => 'Dokumenty: jednostka pozycji',
    'up' => static function (mysqli $conn): void {
        if (mig_column_exists($conn, 'document_items', 'unit')) {
            return;
        }
        mig_exec($conn, "ALTER TABLE `document_items` ADD `unit` varchar(10) NOT NULL DEFAULT 'szt.' AFTER `qty`");
        mig_exec($conn, "UPDATE `document_items` SET `unit` = 'godz.' WHERE `kind` = 'labor'");
    },
];
