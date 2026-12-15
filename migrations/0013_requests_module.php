<?php
/**
 * 0013: moduł zgłoszeń od klientów (dodatek requests/ na osobnej subdomenie).
 * Trzy nowe tabele, zmiany tylko addytywne. Tabele są w bazie zawsze (puste, jeden schemat u wszystkich instalacji);
 * moduł jest domyślnie wyłączony (request_settings.requests_enabled = 0). Konta bazy dla formularza (req_form) zakłada administrator ręcznie.
 * Kolumny w requests wolno tylko dodawać, nigdy usuwać ani zmieniać, żeby starszy formularz działał z nowszym kalendarzem. Idempotentna.
 */
return [
    'description' => 'Zgłoszenia od klientów: tabele requests, request_throttle, request_settings',
    'up' => static function (mysqli $conn): void {
        $tail = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci';

        mig_exec($conn, "CREATE TABLE IF NOT EXISTS `requests` (
          `request_id` int(11) NOT NULL AUTO_INCREMENT COMMENT 'numer wyświetlany jako ZGL + 5 cyfr',
          `created_at` datetime NOT NULL DEFAULT current_timestamp(),
          `name` varchar(100) NOT NULL DEFAULT '',
          `phone` varchar(30) NOT NULL DEFAULT '',
          `phone_norm` varchar(30) NOT NULL DEFAULT '',
          `email` varchar(150) NOT NULL DEFAULT '',
          `vin` varchar(30) NOT NULL DEFAULT '',
          `vin_norm` varchar(30) NOT NULL DEFAULT '',
          `plate` varchar(20) NOT NULL DEFAULT '',
          `odometer` int(11) DEFAULT NULL,
          `drivable` tinyint(1) DEFAULT NULL COMMENT '1 = na chodzie, 0 = nie, NULL = nie wiem',
          `preferred_time` varchar(100) NOT NULL DEFAULT '',
          `description` text DEFAULT NULL,
          `status` varchar(10) NOT NULL DEFAULT 'new' COMMENT 'new / planned / rejected',
          `slot_id` int(11) DEFAULT NULL COMMENT 'rezerwacja utworzona ze zgłoszenia',
          `ip_hash` char(64) NOT NULL DEFAULT '',
          `handled_by` varchar(255) NOT NULL DEFAULT '',
          `handled_at` datetime DEFAULT NULL,
          PRIMARY KEY (`request_id`),
          KEY `status` (`status`),
          KEY `created_at` (`created_at`),
          KEY `vin_norm` (`vin_norm`),
          KEY `phone_norm` (`phone_norm`),
          KEY `ip_created` (`ip_hash`, `created_at`)
        ) $tail");

        mig_exec($conn, "CREATE TABLE IF NOT EXISTS `request_throttle` (
          `throttle_id` int(11) NOT NULL AUTO_INCREMENT,
          `ip_hash` char(64) NOT NULL,
          `created_at` datetime NOT NULL DEFAULT current_timestamp(),
          PRIMARY KEY (`throttle_id`),
          KEY `ip_created` (`ip_hash`, `created_at`),
          KEY `created_at` (`created_at`)
        ) $tail");

        mig_exec($conn, "CREATE TABLE IF NOT EXISTS `request_settings` (
          `name` varchar(50) NOT NULL,
          `value` mediumtext DEFAULT NULL,
          PRIMARY KEY (`name`)
        ) $tail");

        mig_exec($conn, "INSERT IGNORE INTO `request_settings` (`name`, `value`) VALUES ('requests_enabled', '0')");
    },
];
