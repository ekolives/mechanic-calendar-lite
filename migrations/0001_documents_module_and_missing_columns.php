<?php
/**
 * 0001: stan bazy wersji 1.1.7+ względem starszych instalacji.
 * - kolumny calendar_slots używane przez kod (nip, receipt_or_invoice, comment, odometer),
 * - tłumaczenia lang_none i lang_close,
 * - tabele modułu dokumentów (wycena / wykonane prace).
 * Idempotentna: bazy ze świeżej instalacji lub z modułem dokumentów już to mają.
 *
 * Uwaga: zmiana znaczenia receipt_or_invoice (0->1, 1->2) NIE jest tu wykonywana - nie da się bezpiecznie
 * ustalić, czy dana baza już ją przeszła, a drugie wykonanie zepsułoby dane.
 */
return [
    'description' => 'Kolumny calendar_slots, tłumaczenia i tabele modułu dokumentów',
    'up' => static function (mysqli $conn): void {
        // calendar_slots
        mig_add_column($conn, 'calendar_slots', 'nip', 'varchar(20) DEFAULT NULL');
        mig_add_column($conn, 'calendar_slots', 'receipt_or_invoice', 'tinyint(1) NOT NULL DEFAULT 0');
        mig_add_column($conn, 'calendar_slots', 'comment', 'text DEFAULT NULL');
        mig_add_column($conn, 'calendar_slots', 'odometer', 'varchar(50) DEFAULT NULL');

        // tłumaczenia - wstawiamy tylko brakujące (klucz + język)
        $translations = [
            ['lang_none', 'pl', 'Brak'],
            ['lang_none', 'en', 'None'],
            ['lang_close', 'pl', 'Zamknij'],
            ['lang_close', 'en', 'Close'],
        ];
        $check = $conn->prepare('SELECT 1 FROM `language` WHERE sys = ? AND locale = ? LIMIT 1');
        $insert = $conn->prepare('INSERT INTO `language` (sys, locale, name) VALUES (?, ?, ?)');
        foreach ($translations as [$sys, $locale, $name]) {
            $check->bind_param('ss', $sys, $locale);
            $check->execute();
            $check->store_result();
            if ($check->num_rows === 0) {
                $insert->bind_param('sss', $sys, $locale, $name);
                $insert->execute();
            }
        }
        $check->close();
        $insert->close();

        // moduł dokumentów
        $tail = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci';

        mig_exec($conn, "CREATE TABLE IF NOT EXISTS `documents` (
          `document_id` int(11) NOT NULL AUTO_INCREMENT,
          `sys_createdate` timestamp NOT NULL DEFAULT current_timestamp(),
          `sys_submiter` varchar(255) NOT NULL DEFAULT '',
          `sys_updatedate` datetime NOT NULL DEFAULT '0000-00-00 00:00:00' ON UPDATE current_timestamp(),
          `sys_updatedby` varchar(255) NOT NULL DEFAULT '',
          `doc_type` tinyint(1) NOT NULL,
          `number` varchar(30) NOT NULL,
          `doc_date` date NOT NULL,
          `valid_until` date DEFAULT NULL,
          `customer_name` varchar(255) NOT NULL DEFAULT '',
          `phone` varchar(50) NOT NULL DEFAULT '',
          `email` varchar(255) NOT NULL DEFAULT '',
          `nip` varchar(20) NOT NULL DEFAULT '',
          `vin` varchar(50) NOT NULL DEFAULT '',
          `vin_norm` varchar(50) NOT NULL DEFAULT '',
          `plate` varchar(50) NOT NULL DEFAULT '',
          `plate_norm` varchar(50) NOT NULL DEFAULT '',
          `make_model` varchar(255) NOT NULL DEFAULT '',
          `odometer` varchar(50) NOT NULL DEFAULT '',
          `notes` text DEFAULT NULL,
          `total_net` decimal(12,2) NOT NULL DEFAULT 0.00,
          `total` decimal(12,2) NOT NULL DEFAULT 0.00 COMMENT 'brutto',
          `source_document_id` int(11) DEFAULT NULL,
          PRIMARY KEY (`document_id`),
          UNIQUE KEY `number` (`number`),
          KEY `vin_norm` (`vin_norm`),
          KEY `plate_norm` (`plate_norm`),
          KEY `phone` (`phone`),
          KEY `doc_date` (`doc_date`)
        ) $tail");

        mig_exec($conn, "CREATE TABLE IF NOT EXISTS `document_items` (
          `item_id` int(11) NOT NULL AUTO_INCREMENT,
          `document_id` int(11) NOT NULL,
          `kind` varchar(5) NOT NULL DEFAULT 'labor',
          `description` varchar(255) NOT NULL,
          `qty` decimal(10,2) NOT NULL DEFAULT 1.00,
          `unit_net` decimal(12,2) NOT NULL DEFAULT 0.00,
          `vat_rate` decimal(5,2) NOT NULL DEFAULT 23.00,
          `line_net` decimal(12,2) NOT NULL DEFAULT 0.00,
          `line_gross` decimal(12,2) NOT NULL DEFAULT 0.00,
          `sort` int(11) NOT NULL DEFAULT 0,
          PRIMARY KEY (`item_id`),
          KEY `document_id` (`document_id`),
          CONSTRAINT `document_items_doc` FOREIGN KEY (`document_id`) REFERENCES `documents` (`document_id`) ON DELETE CASCADE
        ) $tail");

        mig_exec($conn, "CREATE TABLE IF NOT EXISTS `item_suggestions` (
          `suggestion_id` int(11) NOT NULL AUTO_INCREMENT,
          `description` varchar(255) NOT NULL,
          `kind` varchar(5) NOT NULL DEFAULT 'labor',
          `last_net` decimal(12,2) NOT NULL DEFAULT 0.00,
          `last_vat` decimal(5,2) NOT NULL DEFAULT 23.00,
          `use_count` int(11) NOT NULL DEFAULT 1,
          `last_used` datetime NOT NULL DEFAULT current_timestamp(),
          PRIMARY KEY (`suggestion_id`),
          UNIQUE KEY `description` (`description`)
        ) $tail");

        mig_exec($conn, "CREATE TABLE IF NOT EXISTS `document_settings` (
          `name` varchar(50) NOT NULL,
          `value` mediumtext DEFAULT NULL,
          PRIMARY KEY (`name`)
        ) $tail");
    },
];
