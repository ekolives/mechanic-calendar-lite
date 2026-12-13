<?php
/**
 * 0010: documents.address - adres klienta (opcjonalny, drukowany w ramce "Klient"). Idempotentna.
 */
return [
    'description' => 'Dokumenty: adres klienta',
    'up' => static function (mysqli $conn): void {
        mig_add_column($conn, 'documents', 'address', "varchar(255) NOT NULL DEFAULT '' AFTER `nip`");
    },
];
