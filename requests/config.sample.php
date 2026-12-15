<?php
/**
 * Konfiguracja formularza zgłoszeń. Skopiuj ten plik jako config.php i uzupełnij.
 * config.php NIE trafia do repozytorium (jest w .gitignore) i jest zablokowany w .htaccess.
 *
 * Użyj osobnego użytkownika bazy z minimalnymi uprawnieniami (patrz README.md), nie konta kalendarza.
 */
return [
    'db_host' => 'localhost',
    'db_name' => 'NAZWA_BAZY_KALENDARZA',
    'db_user' => 'req_form',
    'db_pass' => 'HASŁO_UŻYTKOWNIKA_req_form',

    // Tajny klucz do podpisywania tokenów formularza i skrótów IP: min. 32 znaki, losowy.
    // Wygeneruj np.:  php -r "echo bin2hex(random_bytes(32));"
    'secret' => '',

    // Strefa czasowa do wyświetlania daty na potwierdzeniu.
    'timezone' => 'Europe/Warsaw',

    // Opcjonalnie: adres strony z polityką prywatności (np. https://kalendarz.example.com/privacy.php). Puste = bez linku.
    'privacy_url' => '',

    // Tylko gdy formularz stoi za serwerem pośredniczącym (proxy / CDN), który podaje prawdziwy adres klienta w nagłówku,
    // np. 'HTTP_X_FORWARDED_FOR'. Puste = używany jest REMOTE_ADDR. Nie ustawiaj, jeśli nie masz pewności:
    // nagłówek podany przez klienta można podrobić i obejść limity.
    'ip_header' => '',

    // Limity (zgłoszeń z jednego adresu IP oraz łącznie) i minimalny czas wypełnienia formularza.
    'limit_per_hour' => 3,
    'limit_per_day'  => 10,
    'limit_global_per_day' => 100,
    'min_fill_seconds' => 3,
];
