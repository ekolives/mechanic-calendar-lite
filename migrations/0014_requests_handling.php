<?php
/**
 * 0014: obsługa zgłoszeń od klientów w kalendarzu.
 *  - users.requests_access: dostęp pracownika do zgłoszeń (administrator ma zawsze). Domyślnie 0, więc nikomu poza administratorami nic się nie zmienia.
 *  - requests.callback_at: termin następnego kontaktu z klientem (oddzwonić o...).
 *  - request_notes: dziennik wpisów przy zgłoszeniu (notatka, dodzwonienie się, brak odpowiedzi, zaplanowany kontakt, zmiany statusu, rezerwacja).
 * Zmiany tylko addytywne, idempotentne. Tabela request_notes nie jest dostępna dla konta formularza publicznego (req_form).
 */
return [
    'description' => 'Zgłoszenia: obsługa w kalendarzu (requests_access, callback_at, request_notes)',
    'up' => static function (mysqli $conn): void {
        mig_add_column($conn, 'users', 'requests_access', "tinyint(1) NOT NULL DEFAULT 0 COMMENT 'dostęp do zgłoszeń od klientów (administrator ma zawsze)'");
        mig_add_column($conn, 'requests', 'callback_at', "datetime DEFAULT NULL COMMENT 'termin następnego kontaktu z klientem'");

        mig_exec($conn, "CREATE TABLE IF NOT EXISTS `request_notes` (
          `note_id` int(11) NOT NULL AUTO_INCREMENT,
          `request_id` int(11) NOT NULL,
          `created_at` datetime NOT NULL DEFAULT current_timestamp(),
          `author` varchar(255) NOT NULL DEFAULT '',
          `kind` varchar(15) NOT NULL DEFAULT 'note' COMMENT 'note / called / no_answer / callback / status / reservation',
          `body` text DEFAULT NULL,
          PRIMARY KEY (`note_id`),
          KEY `request_id` (`request_id`, `created_at`),
          CONSTRAINT `request_notes_req` FOREIGN KEY (`request_id`) REFERENCES `requests` (`request_id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
    },
];
