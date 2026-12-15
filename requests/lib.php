<?php
/**
 * Funkcje wspólne formularza zgłoszeń. Dodatek jest samodzielny: nie ładuje żadnych plików kalendarza
 * (session_config.php i db_connect.php wymuszają logowanie). Łączy się z bazą własnym, ograniczonym kontem.
 */
if (!defined('REQ_FORM')) {
    http_response_code(404);
    exit;
}

/** Konfiguracja z config.php (pusta tablica, gdy pliku brak). */
function req_config(): array
{
    static $cfg = null;
    if ($cfg === null) {
        $file = __DIR__ . '/config.php';
        $loaded = is_file($file) ? require $file : [];
        $cfg = is_array($loaded) ? $loaded : [];
    }
    return $cfg;
}

/** Czy konfiguracja nadaje się do pracy (jest sensowny klucz podpisu). */
function req_configured(): bool
{
    $c = req_config();
    return strlen((string)($c['secret'] ?? '')) >= 32 && !empty($c['db_host']) && !empty($c['db_name']) && !empty($c['db_user']);
}

function req_secret(): string
{
    return (string)(req_config()['secret'] ?? '');
}

function req_e($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function req_is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

/** Połączenie z bazą (wyjątki przy błędach). */
function req_db(): mysqli
{
    $c = req_config();
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $db = new mysqli((string)$c['db_host'], (string)$c['db_user'], (string)($c['db_pass'] ?? ''), (string)$c['db_name']);
    $db->set_charset('utf8mb4');
    return $db;
}

/** Publiczne ustawienia z tabeli request_settings (wyłącznik, nazwa i telefon firmy). */
function req_settings(mysqli $db): array
{
    $out = [];
    $res = $db->query("SELECT `name`, `value` FROM `request_settings` WHERE `name` IN ('requests_enabled','company_name','company_phone')");
    while ($row = $res->fetch_assoc()) {
        $out[$row['name']] = (string)$row['value'];
    }
    return $out;
}

/** Adres klienta. Nagłówek proxy tylko wtedy, gdy administrator wskazał go w config.php. */
function req_client_ip(): string
{
    $header = (string)(req_config()['ip_header'] ?? '');
    if ($header !== '' && !empty($_SERVER[$header])) {
        $first = trim(explode(',', (string)$_SERVER[$header])[0]);
        if (filter_var($first, FILTER_VALIDATE_IP)) {
            return $first;
        }
    }
    return (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
}

/** Skrót adresu IP (surowego adresu nie przechowujemy). */
function req_ip_hash(): string
{
    return hash_hmac('sha256', req_client_ip(), req_secret());
}

function req_b64e(string $s): string
{
    return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
}

function req_b64d(string $s): string
{
    $d = base64_decode(strtr($s, '-_', '+/'), true);
    return $d === false ? '' : $d;
}

/** Token formularza: czas wyświetlenia podpisany razem z adresem klienta (zastępuje sesję i CSRF). */
function req_form_token(): string
{
    $ts = (string)time();
    return $ts . '.' . hash_hmac('sha256', 'form|' . $ts . '|' . req_ip_hash(), req_secret());
}

/** Wynik sprawdzenia tokenu: 'ok' | 'fast' (za szybko) | 'bad' (brak, podrobiony lub wygasły). */
function req_check_form_token(string $token, int $minSeconds, int $maxSeconds = 7200): string
{
    $parts = explode('.', $token, 2);
    if (count($parts) !== 2 || !ctype_digit($parts[0])) {
        return 'bad';
    }
    $expected = hash_hmac('sha256', 'form|' . $parts[0] . '|' . req_ip_hash(), req_secret());
    if (!hash_equals($expected, $parts[1])) {
        return 'bad';
    }
    $age = time() - (int)$parts[0];
    if ($age > $maxSeconds || $age < 0) {
        return 'bad';
    }
    return $age < $minSeconds ? 'fast' : 'ok';
}

/**
 * Ciasteczko pozwalające obejrzeć ekran potwierdzenia: podpisany numer zgłoszenia i czas, ważne godzinę.
 * Sam numer (ZGL00001) niczego nie otwiera, bo numeracja jest kolejna i łatwa do zgadnięcia; liczy się podpis.
 * Numer 0 oznacza zgłoszenie odrzucone po cichu (bot): ekran potwierdzenia bez numeru.
 */
function req_set_done_cookie(int $id): void
{
    $ts = time();
    $value = $id . '.' . $ts . '.' . hash_hmac('sha256', 'done|' . $id . '|' . $ts, req_secret());
    setcookie('zgl_ok', $value, [
        'expires' => $ts + 3600,
        'path' => '/',
        'secure' => req_is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

/** Numer zgłoszenia z ważnego ciasteczka (0 = zgłoszenie bota) albo null, gdy brak lub podrobione. */
function req_read_done_cookie(): ?int
{
    $parts = explode('.', (string)($_COOKIE['zgl_ok'] ?? ''), 3);
    if (count($parts) !== 3 || !ctype_digit($parts[0]) || !ctype_digit($parts[1])) {
        return null;
    }
    if (!hash_equals(hash_hmac('sha256', 'done|' . $parts[0] . '|' . $parts[1], req_secret()), $parts[2])) {
        return null;
    }
    if (time() - (int)$parts[1] > 3600) {
        return null;
    }
    return (int)$parts[0];
}

/** Numer zgłoszenia w postaci ZGL00001. */
function req_number(int $id): string
{
    return 'ZGL' . str_pad((string)$id, 5, '0', STR_PAD_LEFT);
}

/** VIN i tablica do porównań: bez spacji, myślników i kropek, wielkie litery (tak samo jak w kalendarzu). */
function req_normalize(string $value): string
{
    return mb_strtoupper(preg_replace('/[\s\-\.]+/u', '', $value) ?? '', 'UTF-8');
}

/** Telefon do porównań: same cyfry, bez 00 i prefiksu 48 (tak samo jak w kalendarzu). */
function req_normalize_phone(string $value): string
{
    $digits = preg_replace('/\D+/', '', $value) ?? '';
    if (strpos($digits, '00') === 0) {
        $digits = substr($digits, 2);
    }
    if (strlen($digits) === 11 && strpos($digits, '48') === 0) {
        $digits = substr($digits, 2);
    }
    return $digits;
}

/** Nagłówki bezpieczeństwa: strona jest publiczna, więc zamykamy ją ściśle i chowamy przed wyszukiwarkami. */
function req_send_headers(): void
{
    header('X-Robots-Tag: noindex, nofollow');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: no-referrer');
    header("Content-Security-Policy: default-src 'none'; style-src 'self'; script-src 'self'; img-src 'self' data:; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
    header('Cache-Control: no-store');
}

/** Początek strony HTML (wspólny dla wszystkich ekranów formularza). */
function req_head(string $title): void
{
    $tz = (string)(req_config()['timezone'] ?? 'Europe/Warsaw');
    @date_default_timezone_set($tz !== '' ? $tz : 'Europe/Warsaw');
    echo '<!DOCTYPE html><html lang="pl"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex, nofollow">'
        . '<title>' . req_e($title) . '</title>'
        . '<link rel="stylesheet" href="form.css"></head><body><main>';
}

function req_foot(): void
{
    echo '</main><script src="form.js"></script></body></html>';
}

/** Ekran "formularz niedostępny" (wyłączony w ustawieniach kalendarza, brak konfiguracji lub awaria bazy). */
function req_render_unavailable(array $settings = []): void
{
    http_response_code(503);
    header('Retry-After: 3600');
    req_head('Formularz zgłoszeń');
    echo '<h1>Formularz jest chwilowo niedostępny</h1>';
    $phone = trim((string)($settings['company_phone'] ?? ''));
    echo '<p class="lead">Spróbuj ponownie później'
        . ($phone !== '' ? ' albo zadzwoń: <b>' . req_e($phone) . '</b>' : '') . '.</p>';
    req_foot();
}
