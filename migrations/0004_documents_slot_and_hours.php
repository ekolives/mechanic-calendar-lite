<?php
/**
 * 0004: documents.slot_id (rezerwacja utworzona z dokumentu) i document_items.hours (czas pracy, opcjonalny).
 * Przygotowanie pod "Utwórz rezerwację w kalendarzu" z wyceny. Idempotentna.
 */
return [
    'description' => 'Dokumenty: slot_id i czas pozycji (hours)',
    'up' => static function (mysqli $conn): void {
        mig_add_column($conn, 'documents', 'slot_id', "int(11) DEFAULT NULL COMMENT 'rezerwacja utworzona z tego dokumentu'");
        mig_add_column($conn, 'document_items', 'hours', "decimal(5,2) DEFAULT NULL COMMENT 'czas pracy (godz.), opcjonalny'");
    },
];
