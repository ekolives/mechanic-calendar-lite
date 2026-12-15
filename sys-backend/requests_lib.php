<?php
/**
 * Moduł zgłoszeń od klientów - strona kalendarza (lista, obsługa, rezerwacja).
 * Samo zgłoszenie przyjmuje osobny dodatek requests/ na osobnej subdomenie; tu tylko je obsługujemy.
 * Wymaga migracji 0013 (tabele) i 0014 (requests_access, callback_at, request_notes).
 */
require_once __DIR__ . '/migrator.php';

/** Statusy zgłoszenia (klucz w bazie => etykieta). */
const RQ_STATUSES = [
    'new' => 'Nowe',
    'contact' => 'W kontakcie',
    'planned' => 'Zaplanowane',
    'rejected' => 'Odrzucone',
];

/** Rodzaje wpisów w dzienniku zgłoszenia. */
const RQ_KINDS = [
    'note' => 'Notatka',
    'called' => 'Rozmowa z klientem',
    'no_answer' => 'Nie odbiera',
    'callback' => 'Zaplanowany kontakt',
    'status' => 'Zmiana statusu',
    'reservation' => 'Rezerwacja',
];

/** Rodzaje, które użytkownik może dodać ręcznie. */
const RQ_MANUAL_KINDS = ['note', 'called', 'no_answer', 'callback'];

/** Numer zgłoszenia w postaci ZGL00001 (ten sam format co w formularzu publicznym). */
function rq_number(int $id): string
{
    return 'ZGL' . str_pad((string)$id, 5, '0', STR_PAD_LEFT);
}

/** Wartość z request_settings. Brak tabeli lub wpisu = $default (bez wyjątku). */
function rq_setting(mysqli $conn, string $name, string $default = ''): string
{
    try {
        $stmt = $conn->prepare('SELECT `value` FROM `request_settings` WHERE `name` = ?');
        $stmt->bind_param('s', $name);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    } catch (Throwable $e) {
        return $default;
    }
    return $row ? (string)$row['value'] : $default;
}

/** Zapis ustawienia (wstaw lub zmień). */
function rq_set_setting(mysqli $conn, string $name, string $value): void
{
    $stmt = $conn->prepare('INSERT INTO `request_settings` (`name`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)');
    $stmt->bind_param('ss', $name, $value);
    $stmt->execute();
    $stmt->close();
}

/** Czy moduł jest włączony w ustawieniach (domyślnie nie). Wynik jest pamiętany w obrębie żądania. */
function rq_enabled(mysqli $conn): bool
{
    static $cache = null;
    if ($cache === null) {
        $cache = rq_setting($conn, 'requests_enabled', '0') === '1';
    }
    return $cache;
}

/** Dostęp do zgłoszeń: administrator zawsze, pracownik tylko z zaznaczonym "Dostęp do zgłoszeń" w profilu. */
function rq_user_can_access(mysqli $conn, int $userId, int $permissions): bool
{
    if ($permissions === 1) {
        return true;
    }
    if ($userId <= 0 || !mig_column_exists($conn, 'users', 'requests_access')) {
        return false;
    }
    $stmt = $conn->prepare('SELECT requests_access FROM users WHERE user_id = ? AND user_status = 1');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row && (int)$row['requests_access'] === 1;
}

/** Zmiana dostępu użytkownika do zgłoszeń. Zwraca poprzednią wartość (null, gdy kolumny jeszcze nie ma). */
function rq_set_user_access(mysqli $conn, int $userId, bool $allowed): ?int
{
    if (!mig_column_exists($conn, 'users', 'requests_access')) {
        return null;
    }
    $stmt = $conn->prepare('SELECT requests_access FROM users WHERE user_id = ?');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $old = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $new = $allowed ? 1 : 0;
    $stmt = $conn->prepare('UPDATE users SET requests_access = ? WHERE user_id = ?');
    $stmt->bind_param('ii', $new, $userId);
    $stmt->execute();
    $stmt->close();
    return $old ? (int)$old['requests_access'] : null;
}

/**
 * Liczniki na ikonie w pasku narzędzi: nowe zgłoszenia oraz zaległe (termin kontaktu minął, a zgłoszenie jest nadal otwarte).
 * @return array{new: int, overdue: int}
 */
function rq_counts(mysqli $conn): array
{
    try {
        $row = $conn->query(
            "SELECT COALESCE(SUM(status = 'new'), 0) AS n,
                    COALESCE(SUM(status IN ('new', 'contact') AND callback_at IS NOT NULL AND callback_at <= NOW()), 0) AS o
             FROM requests"
        )->fetch_assoc();
    } catch (Throwable $e) {
        return ['new' => 0, 'overdue' => 0];
    }
    return ['new' => (int)$row['n'], 'overdue' => (int)$row['o']];
}

/** Liczba do czerwonej kropki na ikonie: nowe + zaległe do oddzwonienia (zgłoszenie nowe i zaległe liczy się raz). */
function rq_badge_count(mysqli $conn): int
{
    try {
        return (int)$conn->query(
            "SELECT COUNT(*) FROM requests
             WHERE status = 'new' OR (status = 'contact' AND callback_at IS NOT NULL AND callback_at <= NOW())"
        )->fetch_row()[0];
    } catch (Throwable $e) {
        return 0;
    }
}

/** Dopisuje wpis do dziennika zgłoszenia. */
function rq_add_note(mysqli $conn, int $requestId, string $author, string $kind, ?string $body): void
{
    if (!isset(RQ_KINDS[$kind])) {
        $kind = 'note';
    }
    $stmt = $conn->prepare('INSERT INTO `request_notes` (`request_id`, `author`, `kind`, `body`) VALUES (?, ?, ?, ?)');
    $stmt->bind_param('isss', $requestId, $author, $kind, $body);
    $stmt->execute();
    $stmt->close();
}

/** Tekst z pola datetime-local lub "Y-m-d H:i" => "Y-m-d H:i:s", albo null, gdy niepoprawny. */
function rq_parse_datetime(string $value): ?string
{
    $value = trim($value);
    foreach (['Y-m-d\TH:i', 'Y-m-d H:i', 'Y-m-d\TH:i:s'] as $format) {
        $d = DateTime::createFromFormat($format, $value);
        if ($d && $d->format($format) === $value) {
            return $d->format('Y-m-d H:i:s');
        }
    }
    return null;
}

/** Etykieta statusu. */
function rq_status_label(string $status): string
{
    return RQ_STATUSES[$status] ?? $status;
}

/** Klasa plakietki statusu (te same style co w module dokumentów). */
function rq_status_badge_class(string $status): string
{
    switch ($status) {
        case 'contact':
            return 'docs-badge-draft';
        case 'planned':
            return 'docs-badge-done';
        case 'rejected':
            return 'docs-badge-expired';
        default:
            return '';
    }
}

/**
 * Sprzątanie danych: odrzucone zgłoszenia po upływie okresu przechowywania (request_settings.retention_days, domyślnie 90, 0 = wyłączone)
 * oraz stare wpisy limitera (formularz publiczny nie ma uprawnień do kasowania). Wywoływane przy otwarciu listy.
 */
function rq_purge(mysqli $conn, string $userName): void
{
    try {
        $days = (int)rq_setting($conn, 'retention_days', '90');
        if ($days > 0) {
            $stmt = $conn->prepare("DELETE FROM `requests` WHERE `status` = 'rejected' AND COALESCE(`handled_at`, `created_at`) < (NOW() - INTERVAL ? DAY)");
            $stmt->bind_param('i', $days);
            $stmt->execute();
            $removed = $stmt->affected_rows;
            $stmt->close();
            if ($removed > 0) {
                require_once __DIR__ . '/audit.php';
                audit_log($conn, $userName, 'zgloszenia_czyszczenie', 'usunięto odrzucone zgłoszenia starsze niż ' . $days . ' dni: ' . $removed);
            }
        }
        $conn->query('DELETE FROM `request_throttle` WHERE `created_at` < (NOW() - INTERVAL 2 DAY)');
    } catch (Throwable $e) {
        error_log('rq_purge: ' . $e->getMessage());
    }
}

/** Telefon do linku tel: (cyfry i ewentualny plus na początku). */
function rq_tel_href(string $phone): string
{
    $clean = preg_replace('/[^\d+]/', '', $phone) ?? '';
    return 'tel:' . $clean;
}
