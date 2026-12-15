-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: db:3306
-- Generation Time: Cze 08, 2026 at 04:16 PM
-- Wersja serwera: 10.6.25-MariaDB-ubu2204
-- Wersja PHP: 8.3.26

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Baza danych: `db_moto`
--

-- --------------------------------------------------------

--
-- Struktura tabeli dla tabeli `audit`
--

CREATE TABLE `audit` (
  `sys_id` int(11) NOT NULL,
  `sys_submiter` varchar(255) NOT NULL,
  `sys_createdate` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `process` varchar(255) NOT NULL,
  `value` text NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Zrzut danych tabeli `audit`
--

INSERT INTO `audit` (`sys_id`, `sys_submiter`, `sys_createdate`, `process`, `value`) VALUES
(1, 'admin', '2026-06-06 11:04:47', 'logowanie', 'success');
-- --------------------------------------------------------

--
-- Struktura tabeli dla tabeli `calendar_slots`
--

CREATE TABLE `calendar_slots` (
  `slot_id` int(11) NOT NULL,
  `sys_submiter` varchar(255) DEFAULT NULL,
  `sys_createdate` timestamp NOT NULL DEFAULT current_timestamp(),
  `sys_updatedate` datetime NOT NULL DEFAULT '0000-00-00 00:00:00' ON UPDATE current_timestamp(),
  `sys_updatedby` varchar(255) NOT NULL,
  `mechanic_id` int(11) NOT NULL,
  `slot_date` date NOT NULL,
  `slot_time_start` time NOT NULL,
  `reservation_state` int(2) NOT NULL,
  `reservation_title` varchar(255) DEFAULT NULL,
  `reservation_description` text DEFAULT NULL,
  `reservation_phone` varchar(50) DEFAULT NULL,
  `reservation_vin` varchar(50) DEFAULT NULL,
  `reservation_plate` varchar(50) DEFAULT NULL,
  `slot_time_end` time NOT NULL DEFAULT '08:30:00',
  `nip` varchar(20) DEFAULT NULL,
  `receipt_or_invoice` tinyint(1) NOT NULL DEFAULT 0,
  `comment` text DEFAULT NULL,
  `odometer` varchar(50) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Zrzut danych tabeli `calendar_slots`
--

INSERT INTO `calendar_slots` (`slot_id`, `sys_submiter`, `sys_createdate`, `sys_updatedate`, `sys_updatedby`, `mechanic_id`, `slot_date`, `slot_time_start`, `reservation_state`, `reservation_title`, `reservation_description`, `reservation_phone`, `reservation_vin`, `reservation_plate`, `slot_time_end`) VALUES
(1, '1', '2026-06-07 06:38:38', '2026-06-08 15:56:37', '1', 1, '2026-06-01', '08:00:00', 1, 'Test Test', 'i dodatkowy opis', '666 666 333', 'vw5454454545', 'dddd', '13:30:00');
-- --------------------------------------------------------

--
-- Struktura tabeli dla tabeli `language`
--

CREATE TABLE `language` (
  `id` int(11) NOT NULL,
  `sys` varchar(30) NOT NULL,
  `locale` varchar(20) NOT NULL,
  `name` varchar(200) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=latin2 COLLATE=latin2_general_ci;

--
-- Zrzut danych tabeli `language`
--

INSERT INTO `language` (`id`, `sys`, `locale`, `name`) VALUES
(1, 'lang_LoginName', 'en', 'Login Name'),
(2, 'lang_LoginName', 'pl', 'Użytkownik'),
(3, 'lang_password', 'pl', 'Hasło'),
(4, 'lang_password', 'en', 'Password'),
(5, 'lang_WebTitle', 'pl', 'Kalendarz mechanika '),
(6, 'lang_submit', 'pl', 'Zatwierdź'),
(7, 'lang_submit', 'en', 'Submit'),
(8, 'lang_WebTitle', 'en', 'ekolives.com'),
(9, 'lang_login', 'pl', 'Logowanie'),
(10, 'lang_login', 'en', 'Log In'),
(195, 'lang_show', 'pl', 'Pokaż'),
(196, 'lang_show', 'en', 'Show'),
(197, 'lang_prev_week', 'pl', 'Poprzedni tydzień'),
(198, 'lang_prev_week', 'en', 'Last week'),
(199, 'lang_prev_day', 'pl', 'Poprzedni dzień'),
(200, 'lang_prev_day', 'en', 'Last day'),
(201, 'lang_next_week', 'pl', 'Następny tydzień'),
(202, 'lang_next_week', 'en', 'Next week'),
(203, 'lang_next_day', 'pl', 'Następny dzień'),
(204, 'lang_next_day', 'en', 'Next day'),
(205, 'lang_settings', 'pl', 'Ustawienia'),
(206, 'lang_settings', 'en', 'Settings'),
(207, 'lang_daily_view', 'pl', 'Widok Dni'),
(208, 'lang_daily_view', 'en', 'Daily View'),
(209, 'lang_weekly_view', 'pl', 'Widok Tygodni'),
(210, 'lang_weekly_view', 'en', 'Weekly View'),
(211, 'lang_reservation_list', 'pl', 'Lista rezerwacji'),
(212, 'lang_reservation_list', 'en', 'Reservation List'),
(213, 'lang_date', 'pl', 'Data'),
(214, 'lang_date', 'en', 'Date'),
(215, 'lang_monday', 'pl', 'Poniedziałek'),
(216, 'lang_monday', 'en', 'Monday'),
(217, 'lang_tuesday', 'pl', 'Wtorek'),
(218, 'lang_tuesday', 'en', 'Tuesday'),
(219, 'lang_wednesday', 'pl', 'Środa'),
(220, 'lang_wednesday', 'en', 'Wednesday'),
(221, 'lang_thursday', 'pl', 'Czwartek'),
(222, 'lang_thursday', 'en', 'Thursday'),
(223, 'lang_friday', 'pl', 'Piątek'),
(224, 'lang_friday', 'en', 'Friday'),
(225, 'lang_saturday', 'pl', 'Sobota'),
(226, 'lang_saturday', 'en', 'Saturday'),
(227, 'lang_sunday', 'pl', 'Niedziela'),
(228, 'lang_sunday', 'en', 'Sunday'),
(229, 'lang_time_start', 'pl', 'Godzina start'),
(230, 'lang_time_start', 'en', 'Start time'),
(231, 'lang_time_end', 'pl', 'Godzina koniec'),
(232, 'lang_time_end', 'en', 'End time'),
(233, 'lang_title', 'pl', 'Tytuł'),
(234, 'lang_title', 'en', 'Title'),
(235, 'lang_description', 'pl', 'Opis'),
(236, 'lang_description', 'en', 'Description'),
(237, 'lang_phone', 'pl', 'Telefon'),
(238, 'lang_phone', 'en', 'Phone'),
(239, 'lang_plate', 'pl', 'Rejestracja'),
(240, 'lang_plate', 'en', 'Plate'),
(241, 'lang_vin', 'pl', 'Vin'),
(242, 'lang_vin', 'en', 'Vin'),
(243, 'lang_new_reservation_for', 'pl', 'Nowa rezerwacja dla'),
(244, 'lang_new_reservation_for', 'en', 'New reservation for'),
(245, 'lang_save_reservation', 'pl', 'Zapisz Rezerwację'),
(246, 'lang_save_reservation', 'en', 'Save Reservation'),
(247, 'lang_edit_reservation', 'pl', 'Zmień Rezerwację'),
(248, 'lang_edit_reservation', 'en', 'Edit Reservation'),
(249, 'lang_delete', 'pl', 'Usuń Rezerwację'),
(250, 'lang_delete', 'en', 'Delete'),
(251, 'lang_save_changes', 'pl', 'Zapisz Zmiany'),
(252, 'lang_save_changes', 'en', 'Save Changes'),
(253, 'lang_creation_date', 'pl', 'Data Stworzenia'),
(254, 'lang_creation_date', 'en', 'Creation Date'),
(255, 'lang_created_by', 'pl', 'Stworzony przez'),
(256, 'lang_created_by', 'en', 'Created by'),
(257, 'lang_updated_by', 'pl', 'Zmodyfikowany przez'),
(258, 'lang_updated_by', 'en', 'Updated by'),
(259, 'lang_updated_date', 'pl', 'Data Modyfikacji'),
(260, 'lang_updated_date', 'en', 'Updated date'),
(261, 'lang_cancelled', 'pl', 'Odwołana?'),
(262, 'lang_cancelled', 'en', 'Cancelled?'),
(263, 'lang_yes', 'pl', 'Tak'),
(264, 'lang_yes', 'en', 'Yes'),
(265, 'lang_no', 'pl', 'Nie'),
(266, 'lang_no', 'en', 'No'),
(267, 'lang_slot_name', 'pl', 'Nazwa Slotu'),
(268, 'lang_slot_name', 'en', 'Slot Name'),
(269, 'lang_mechanic', 'pl', 'Mechanik'),
(270, 'lang_mechanic', 'en', 'Mechanic'),
(271, 'lang_sort', 'pl', 'Sortowanie'),
(272, 'lang_sort', 'en', 'Sort'),
(273, 'lang_color', 'en', 'Color'),
(274, 'lang_color', 'pl', 'Kolor'),
(275, 'lang_work_start', 'pl', 'Start pracy'),
(276, 'lang_work_start', 'en', 'Work start'),
(277, 'lang_work_end', 'pl', 'Koniec pracy'),
(278, 'lang_work_end', 'en', 'Work End'),
(279, 'lang_change', 'pl', 'Zmień'),
(280, 'lang_change', 'en', 'Change'),
(281, 'lang_users', 'pl', 'Użytkownicy'),
(282, 'lang_users', 'en', 'Users'),
(283, 'lang_help', 'pl', 'Pomoc'),
(284, 'lang_help', 'en', 'Help'),
(285, 'lang_slot_translations', 'pl', 'Tłumaczenia'),
(286, 'lang_slot_translations', 'en', 'Translations'),
(287, 'lang_back', 'pl', 'Powrót do kalendarza'),
(288, 'lang_back', 'en', 'Back to the calendar'),
(289, 'lang_permissions', 'pl', 'Uprawnienia'),
(290, 'lang_permissions', 'en', 'Permissions'),
(291, 'lang_status', 'pl', 'Status'),
(292, 'lang_status', 'en', 'Status'),
(293, 'lang_action', 'pl', 'Akcja'),
(294, 'lang_action', 'en', 'Action'),
(295, 'lang_admin', 'pl', 'Administrator'),
(296, 'lang_admin', 'en', 'Administrator'),
(297, 'lang_user', 'pl', 'Użytkownik'),
(298, 'lang_user', 'en', 'User'),
(299, 'lang_collaborator', 'pl', 'Wspołpracownik'),
(300, 'lang_collaborator', 'en', 'Collaborato'),
(301, 'lang_acive', 'pl', 'Aktywny'),
(302, 'lang_acive', 'en', 'Active'),
(303, 'lang_inacive', 'en', 'Inactive'),
(304, 'lang_inacive', 'pl', 'Nieaktywny'),
(305, 'lang_slot', 'pl', 'Slot'),
(306, 'lang_slot', 'en', 'Slot'),
(307, 'lang_all', 'pl', 'Wszyscy'),
(308, 'lang_all', 'en', 'All'),
(309, 'lang_date_from', 'pl', 'Data od'),
(310, 'lang_date_from', 'en', 'Date from'),
(311, 'lang_date_to', 'pl', 'Data do'),
(312, 'lang_date_to', 'en', 'Date to'),
(313, 'lang_content', 'pl', 'Treść'),
(314, 'lang_content', 'en', 'Content'),
(315, 'lang_filter', 'pl', 'Filtruj'),
(316, 'lang_filter', 'en', 'Filter'),
(317, 'lang_clear_filter', 'pl', 'Wyczyść filtr'),
(318, 'lang_clear_filter', 'en', 'Clear filter'),
(319, 'lang_first', 'pl', 'Pierwsza'),
(320, 'lang_first', 'en', 'First'),
(321, 'lang_last', 'pl', 'Ostatnia'),
(322, 'lang_last', 'en', 'Last'),
(323, 'lang_calendar', 'pl', 'Kalendarz'),
(324, 'lang_calendar', 'en', 'Calendar'),
(325, 'lang_reservation_number', 'pl', 'Numer rezerwacji'),
(326, 'lang_reservation_number', 'en', 'Reservation number'),
(327, 'lang_choose_mechanic', 'pl', '-- wybierz mechanika --'),
(328, 'lang_choose_mechanic', 'en', '-- select mechanic --'),
(329, 'lang_receipt', 'pl', 'Paragon'),
(330, 'lang_receipt', 'en', 'Receipt'),
(331, 'lang_invoice', 'pl', 'Faktura'),
(332, 'lang_invoice', 'en', 'Invoice'),
(333, 'lang_state_active', 'pl', 'Aktywna'),
(334, 'lang_state_active', 'en', 'Active'),
(335, 'lang_state_cancelled', 'pl', 'Anulowana'),
(336, 'lang_state_cancelled', 'en', 'Cancelled'),
(337, 'lang_state_finished', 'pl', 'Zakończona'),
(338, 'lang_state_finished', 'en', 'Finished'),
(339, 'lang_odometer', 'pl', 'Przebieg auta'),
(340, 'lang_odometer', 'en', 'Odometer'),
(341, 'lang_mechanic_comment', 'pl', 'Komentarz mechanika'),
(342, 'lang_mechanic_comment', 'en', 'Mechanic comment'),
(343, 'lang_back_to_list', 'pl', 'Powrót do listy'),
(344, 'lang_back_to_list', 'en', 'Back to list'),
(345, 'lang_created', 'pl', 'Utworzono'),
(346, 'lang_created', 'en', 'Created'),
(347, 'lang_by', 'pl', 'przez'),
(348, 'lang_by', 'en', 'by'),
(349, 'lang_last_update', 'pl', 'Ostatnia aktualizacja'),
(350, 'lang_last_update', 'en', 'Last update'),
(351, 'lang_this_week', 'pl', 'Obecny tydzień'),
(352, 'lang_this_week', 'en', 'Current week'),
(353, 'lang_today', 'pl', 'Dzisiaj'),
(354, 'lang_today', 'en', 'Today'),
(355, 'lang_none', 'pl', 'Brak'),
(356, 'lang_none', 'en', 'None'),
(357, 'lang_close', 'pl', 'Zamknij'),
(358, 'lang_close', 'en', 'Close')
;


-- --------------------------------------------------------

--
-- Struktura tabeli dla tabeli `mechanics`
--

CREATE TABLE `mechanics` (
  `mechanic_id` int(11) NOT NULL,
  `sys_createdate` timestamp NOT NULL DEFAULT current_timestamp(),
  `sys_updatedate` datetime NOT NULL DEFAULT '0000-00-00 00:00:00' ON UPDATE current_timestamp(),
  `sys_submitter` varchar(255) NOT NULL,
  `sys_updatedby` varchar(255) NOT NULL,
  `mechanic_name` varchar(255) NOT NULL,
  `mechanic_sort` int(11) NOT NULL DEFAULT 0,
  `color` varchar(20) NOT NULL,
  `font_color` varchar(20),
  `work_start_time` time NOT NULL DEFAULT '00:00:00',
  `work_end_time` time NOT NULL DEFAULT '00:00:00'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Zrzut danych tabeli `mechanics`
--

INSERT INTO `mechanics` (`mechanic_id`, `sys_createdate`, `sys_updatedate`, `sys_submitter`, `sys_updatedby`, `mechanic_name`, `mechanic_sort`, `color`, `work_start_time`, `work_end_time`) VALUES
(1, '2026-06-04 14:41:18', '2026-06-06 06:27:07', '', '', 'Krzysiek', 1, '#cbabc8', '08:00:00', '16:00:00'),
(2, '2026-06-04 14:41:18', '2026-06-06 06:27:13', '', '', 'Jacek', 2, '#99ccff', '08:00:00', '16:00:00'),
(3, '2026-06-04 14:41:18', '2026-06-06 06:28:15', '', '', 'Marian', 3, '#ccffff', '08:00:00', '16:00:00'),
(4, '2026-06-04 14:41:18', '2026-06-06 06:27:28', '', '', 'Julek', 4, '#00cc99', '09:00:00', '17:00:00'),
(5, '2026-06-04 14:41:18', '2026-06-06 06:28:09', '', '', 'Organizacyjne', 5, '#ff8000', '08:00:00', '18:00:00');



--
-- Struktura tabeli dla tabeli `permissions`
--

CREATE TABLE `permissions` (
  `id` int(11) NOT NULL,
  `sys_createdate` datetime NOT NULL DEFAULT current_timestamp(),
  `sys_submitter` int(11) NOT NULL,
  `sys_updatedate` datetime NOT NULL DEFAULT '0000-00-00 00:00:00' ON UPDATE current_timestamp(),
  `sys_updatedby` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `mechanic_id` int(11) NOT NULL,
  `status` int(11) NOT NULL,
  `notification` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;


-- --------------------------------------------------------

--
-- Struktura tabeli dla tabeli `settings`
--

CREATE TABLE `settings` (
  `sys_id` int(11) NOT NULL,
  `sys_submiter` varchar(255) NOT NULL,
  `sys_createdate` datetime NOT NULL DEFAULT current_timestamp(),
  `sys_updatedby` varchar(255) NOT NULL,
  `sys_updatedate` datetime NOT NULL DEFAULT '0000-00-00 00:00:00' ON UPDATE current_timestamp(),
  `status` int(11) NOT NULL,
  `setting_number` int(11) NOT NULL,
  `setting_name` varchar(255) NOT NULL,
  `setting_values` varchar(255) NOT NULL,
  `setting_sort` int(11) NOT NULL,
  `setting_locale` varchar(10) NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Zrzut danych tabeli `settings`
--

INSERT INTO `settings` (`sys_id`, `sys_submiter`, `sys_createdate`, `sys_updatedby`, `sys_updatedate`, `status`, `setting_number`, `setting_name`, `setting_values`, `setting_sort`, `setting_locale`) VALUES
(1, 'InstallAdmin', '2026-01-01 00:00:03', 'InstallAdmin', '2026-01-01 00:00:03', 0, 1, 'external_link', 'https://example.com', 1, 'Strona WWW');

-- --------------------------------------------------------

--
-- Struktura tabeli dla tabeli `smtp_settings`
--

CREATE TABLE `smtp_settings` (
  `id` int(11) NOT NULL,
  `smtp_enabled` tinyint(1) NOT NULL DEFAULT 1,
  `smtp_host` varchar(255) NOT NULL,
  `smtp_port` int(5) NOT NULL DEFAULT 587,
  `smtp_encryption` varchar(10) NOT NULL DEFAULT 'tls',
  `smtp_auth` tinyint(1) NOT NULL DEFAULT 1,
  `smtp_username` varchar(255) NOT NULL,
  `smtp_password` text NOT NULL,
  `from_email` varchar(255) NOT NULL,
  `from_name` varchar(255) NOT NULL DEFAULT 'Kalendarz Mechanika',
  `reply_to_email` varchar(255) DEFAULT NULL,
  `sys_updatedby` varchar(255) DEFAULT NULL,
  `sys_updatedate` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Struktura tabeli dla tabeli `users`
--

CREATE TABLE `users` (
  `user_id` int(11) NOT NULL,
  `sys_submiter` varchar(255) NOT NULL,
  `sys_createdate` timestamp NOT NULL DEFAULT current_timestamp(),
  `sys_updatedby` varchar(255) NOT NULL,
  `sys_updatedate` datetime NOT NULL DEFAULT '0000-00-00 00:00:00' ON UPDATE current_timestamp(),
  `user_login` varchar(255) NOT NULL,
  `user_status` int(11) NOT NULL,
  `user_password` char(64) NOT NULL,
  `user_permissions` int(11) NOT NULL,
  `user_email` varchar(255) DEFAULT NULL,
  `docs_access` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'dostęp do wycen i wykonanych prac (administrator ma zawsze)',
  `requests_access` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'dostęp do zgłoszeń od klientów (administrator ma zawsze)'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_bin;

--
-- Zrzut danych tabeli `users`
--

INSERT INTO `users` (`user_id`, `sys_submiter`, `sys_createdate`, `sys_updatedby`, `sys_updatedate`, `user_login`, `user_status`, `user_password`, `user_permissions`, `user_email`) VALUES
(1, 'InstallAdmin', '2026-01-01 00:00:02', 'InstallAdmin', '2026-06-08 15:41:48', 'admin', 1, '!', 1, NULL);

--
-- Indeksy dla zrzutów tabel
--

--
-- Indeksy dla tabeli `audit`
--
ALTER TABLE `audit`
  ADD PRIMARY KEY (`sys_id`);

--
-- Indeksy dla tabeli `calendar_slots`
--
ALTER TABLE `calendar_slots`
  ADD PRIMARY KEY (`slot_id`);

--
-- Indeksy dla tabeli `language`
--
ALTER TABLE `language`
  ADD PRIMARY KEY (`id`);

--
-- Indeksy dla tabeli `mechanics`
--
ALTER TABLE `mechanics`
  ADD PRIMARY KEY (`mechanic_id`);

--
-- Indeksy dla tabeli `permissions`
--
ALTER TABLE `permissions`
  ADD PRIMARY KEY (`id`);

--
-- Indeksy dla tabeli `settings`
--
ALTER TABLE `settings`
  ADD PRIMARY KEY (`sys_id`);

--
-- Indeksy dla tabeli `smtp_settings`
--
ALTER TABLE `smtp_settings`
  ADD PRIMARY KEY (`id`);

--
-- Indeksy dla tabeli `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`user_id`),
  ADD UNIQUE KEY `user_login` (`user_login`);

--
-- AUTO_INCREMENT dla zrzuconych tabel
--

--
-- AUTO_INCREMENT dla tabeli `audit`
--
ALTER TABLE `audit`
  MODIFY `sys_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT dla tabeli `calendar_slots`
--
ALTER TABLE `calendar_slots`
  MODIFY `slot_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT dla tabeli `language`
--
ALTER TABLE `language`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=359;

--
-- AUTO_INCREMENT dla tabeli `mechanics`
--
ALTER TABLE `mechanics`
  MODIFY `mechanic_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;


--
-- AUTO_INCREMENT dla tabeli `permissions`
--
ALTER TABLE `permissions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;



--
-- AUTO_INCREMENT dla tabeli `settings`
--
ALTER TABLE `settings`
  MODIFY `sys_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=19;

--
-- AUTO_INCREMENT dla tabeli `smtp_settings`
--
ALTER TABLE `smtp_settings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT dla tabeli `users`
--
ALTER TABLE `users`
  MODIFY `user_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

-- --------------------------------------------------------
--
-- Moduł dokumentów: wycena / wykonane prace
--

CREATE TABLE IF NOT EXISTS `documents` (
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
  `phone_norm` varchar(50) NOT NULL DEFAULT '',
  `email` varchar(255) NOT NULL DEFAULT '',
  `nip` varchar(20) NOT NULL DEFAULT '',
  `address` varchar(255) NOT NULL DEFAULT '',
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
  `slot_id` int(11) DEFAULT NULL COMMENT 'rezerwacja utworzona z tego dokumentu',
  `status` varchar(10) NOT NULL DEFAULT 'draft' COMMENT 'draft / final',
  `discount_pct` decimal(5,2) NOT NULL DEFAULT 0.00 COMMENT 'rabat na cały dokument (%)',
  `price_mode` varchar(5) NOT NULL DEFAULT 'net' COMMENT 'net / gross: w jakiej cenie wpisywane są pozycje',
  `decision` varchar(10) NOT NULL DEFAULT 'pending' COMMENT 'pending / accepted / rejected (wyceny)',
  PRIMARY KEY (`document_id`),
  UNIQUE KEY `number` (`number`),
  KEY `vin_norm` (`vin_norm`),
  KEY `plate_norm` (`plate_norm`),
  KEY `phone` (`phone`),
  KEY `phone_norm` (`phone_norm`),
  KEY `doc_date` (`doc_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `document_items` (
  `item_id` int(11) NOT NULL AUTO_INCREMENT,
  `document_id` int(11) NOT NULL,
  `kind` varchar(5) NOT NULL DEFAULT 'labor',
  `description` varchar(255) NOT NULL,
  `qty` decimal(10,2) NOT NULL DEFAULT 1.00,
  `unit` varchar(10) NOT NULL DEFAULT 'szt.',
  `unit_net` decimal(12,2) NOT NULL DEFAULT 0.00,
  `unit_gross` decimal(12,2) NOT NULL DEFAULT 0.00,
  `vat_rate` decimal(5,2) NOT NULL DEFAULT 23.00,
  `discount_pct` decimal(5,2) NOT NULL DEFAULT 0.00,
  `line_net` decimal(12,2) NOT NULL DEFAULT 0.00,
  `line_gross` decimal(12,2) NOT NULL DEFAULT 0.00,
  `hours` decimal(5,2) DEFAULT NULL COMMENT 'czas pracy (godz.), opcjonalny',
  `sort` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`item_id`),
  KEY `document_id` (`document_id`),
  CONSTRAINT `document_items_doc` FOREIGN KEY (`document_id`) REFERENCES `documents` (`document_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `item_suggestions` (
  `suggestion_id` int(11) NOT NULL AUTO_INCREMENT,
  `description` varchar(255) NOT NULL,
  `kind` varchar(5) NOT NULL DEFAULT 'labor',
  `last_net` decimal(12,2) NOT NULL DEFAULT 0.00,
  `last_vat` decimal(5,2) NOT NULL DEFAULT 23.00,
  `use_count` int(11) NOT NULL DEFAULT 1,
  `last_used` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`suggestion_id`),
  UNIQUE KEY `description` (`description`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `document_settings` (
  `name` varchar(50) NOT NULL,
  `value` mediumtext DEFAULT NULL,
  PRIMARY KEY (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `requests` (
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
  `callback_at` datetime DEFAULT NULL COMMENT 'termin następnego kontaktu z klientem',
  PRIMARY KEY (`request_id`),
  KEY `status` (`status`),
  KEY `created_at` (`created_at`),
  KEY `vin_norm` (`vin_norm`),
  KEY `phone_norm` (`phone_norm`),
  KEY `ip_created` (`ip_hash`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `request_notes` (
  `note_id` int(11) NOT NULL AUTO_INCREMENT,
  `request_id` int(11) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `author` varchar(255) NOT NULL DEFAULT '',
  `kind` varchar(15) NOT NULL DEFAULT 'note' COMMENT 'note / called / no_answer / callback / status / reservation',
  `body` text DEFAULT NULL,
  PRIMARY KEY (`note_id`),
  KEY `request_id` (`request_id`, `created_at`),
  CONSTRAINT `request_notes_req` FOREIGN KEY (`request_id`) REFERENCES `requests` (`request_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `request_throttle` (
  `throttle_id` int(11) NOT NULL AUTO_INCREMENT,
  `ip_hash` char(64) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`throttle_id`),
  KEY `ip_created` (`ip_hash`, `created_at`),
  KEY `created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `request_settings` (
  `name` varchar(50) NOT NULL,
  `value` mediumtext DEFAULT NULL,
  PRIMARY KEY (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO `request_settings` (`name`, `value`) VALUES ('requests_enabled', '0');

CREATE TABLE IF NOT EXISTS `schema_migrations` (
  `id` varchar(100) NOT NULL,
  `applied_at` datetime NOT NULL DEFAULT current_timestamp(),
  `applied_by` varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `app_meta` (
  `name` varchar(50) NOT NULL,
  `value` mediumtext DEFAULT NULL,
  PRIMARY KEY (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Świeża instalacja ma już pełny schemat aktualnej wersji, więc migracje do niej włącznie są oznaczone jako wykonane.
-- Przy każdej nowej migracji w migrations/ dopisz tu jej id.
INSERT IGNORE INTO `schema_migrations` (`id`, `applied_by`) VALUES
('0001_documents_module_and_missing_columns', 'install'),
('0002_documents_net_vat_gross', 'install'),
('0003_app_meta_installation_id', 'install'),
('0004_documents_slot_and_hours', 'install'),
('0005_documents_phone_norm', 'install'),
('0006_documents_status', 'install'),
('0007_documents_decision', 'install'),
('0008_documents_discount', 'install'),
('0009_documents_item_unit', 'install'),
('0010_documents_customer_address', 'install'),
('0011_users_docs_access', 'install'),
('0012_documents_price_mode', 'install'),
('0013_requests_module', 'install'),
('0014_requests_handling', 'install');

COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
