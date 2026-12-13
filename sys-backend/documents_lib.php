<?php
/**
 * Wspólne funkcje modułu dokumentów (wycena / wykonane prace).
 * Dołączać po db_connect.php.
 */

const DOC_TYPE_QUOTE = 1;      // wycena
const DOC_TYPE_WORK_DONE = 2;  // wykonane prace
const DOC_STATUS_DRAFT = 'draft';  // szkic: można edytować i usuwać
const DOC_STATUS_FINAL = 'final';  // zatwierdzony: zablokowany, zmiana statusu tylko przez admina
const DOC_STATUSES = [DOC_STATUS_DRAFT, DOC_STATUS_FINAL];
// decyzja klienta dotycząca wyceny (niezależna od statusu szkic/zatwierdzony)
const DOC_DECISION_PENDING = 'pending';
const DOC_DECISION_ACCEPTED = 'accepted';
const DOC_DECISION_REJECTED = 'rejected';
const DOC_DECISIONS = [DOC_DECISION_PENDING, DOC_DECISION_ACCEPTED, DOC_DECISION_REJECTED];
const DOC_DEFAULT_VALIDITY_DAYS = 14;
const DOC_DEFAULT_VAT = 23;
const DOC_VAT_RATES = [23, 8, 5, 0];
const DOC_UNITS = ['szt.', 'godz.', 'kpl.', 'usł.', 'para'];

/** Domyślna jednostka dla rodzaju pozycji: część - szt., robocizna - godz. */
function doc_default_unit(string $kind): string
{
    return $kind === 'labor' ? 'godz.' : 'szt.';
}

/** Kwoty pozycji: netto = ilość * cena netto, brutto = netto + VAT (zaokrąglone do groszy). */
function doc_line_amounts(float $qty, float $unitNet, float $vatRate, float $discountPct = 0.0): array
{
    $net = round($qty * $unitNet * (1 - $discountPct / 100), 2);
    return [$net, round($net * (1 + $vatRate / 100), 2)];
}

/**
 * Kwoty pozycji, gdy cena jest wpisywana w BRUTTO: brutto = ilość * cena brutto * (1 - rabat), netto = brutto / (1 + VAT).
 * Dzięki temu kwota brutto jest dokładnie taka, jak wpisał użytkownik (bez błędu zaokrągleń z przeliczania przez netto).
 */
function doc_line_amounts_gross(float $qty, float $unitGross, float $vatRate, float $discountPct = 0.0): array
{
    $gross = round($qty * $unitGross * (1 - $discountPct / 100), 2);
    return [round($gross / (1 + $vatRate / 100), 2), $gross];
}

/**
 * Rabat na cały dokument nałożony na pozycję (po jej własnym rabacie), osobno dla każdej pozycji: [netto, brutto].
 * $mode 'net': $lineAmount to netto pozycji, brutto liczone z VAT; 'gross': $lineAmount to brutto pozycji, netto liczone z VAT.
 */
function doc_apply_doc_discount(float $lineAmount, float $vatRate, float $docDiscountPct, string $mode = 'net'): array
{
    $amount = round($lineAmount * (1 - $docDiscountPct / 100), 2);
    if ($mode === 'gross') {
        return [round($amount / (1 + $vatRate / 100), 2), $amount];
    }
    return [$amount, round($amount * (1 + $vatRate / 100), 2)];
}

/** VIN do zapisu: wielkie litery, bez spacji i myślników. */
function doc_clean_vin(string $value): string
{
    return mb_strtoupper(preg_replace('/[\s\-]+/u', '', $value) ?? '', 'UTF-8');
}

/** NIP do zapisu: same cyfry (usuwa spacje, myślniki i prefiks PL). */
function doc_clean_nip(string $value): string
{
    $value = preg_replace('/^\s*PL/i', '', $value) ?? '';
    return preg_replace('/\D+/', '', $value) ?? '';
}

/** Normalizacja VIN / numeru rejestracyjnego do porównań: wielkie litery, bez spacji, myślników i kropek. */
function doc_normalize(string $value): string
{
    return mb_strtoupper(preg_replace('/[\s\-\.]+/u', '', $value) ?? '', 'UTF-8');
}

/** Pełny adres publicznej strony z polityką prywatności (do linku na wydruku i w ustawieniach). Wywoływać ze stron w documents/. */
function doc_privacy_url(): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
    if (!preg_match('/^[A-Za-z0-9.\-:\[\]]+$/', $host)) {
        $host = 'localhost';
    }
    // aplikacja może stać w podkatalogu: documents/xxx.php -> katalog nadrzędny dokumentów
    $root = rtrim(str_replace('\\', '/', dirname(dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/documents/x.php')))), '/');
    return ($https ? 'https://' : 'http://') . $host . $root . '/privacy.php';
}

/** Krótka klauzula informacyjna RODO drukowana na dokumencie (zawsze ta sama, z danymi firmy i linkiem do pełnej polityki). */
function doc_rodo_short(array $s): string
{
    $name = trim((string)($s['company_name'] ?? ''));
    return 'Administratorem danych osobowych jest ' . ($name !== '' ? $name : 'zakład wystawiający dokument')
        . '. Dane przetwarzamy w celu realizacji zlecenia, rozliczeń i dochodzenia roszczeń (art. 6 ust. 1 lit. b, c, f RODO).'
        . ' Pełna informacja o przetwarzaniu danych i prawach osoby, której dane dotyczą:';
}

/** Domyślna treść polityki prywatności (do dopracowania przez właściciela i księgową; nie jest poradą prawną). */
function doc_privacy_default(): string
{
    return "1. Administrator danych\nAdministratorem Twoich danych osobowych jest firma wskazana w nagłówku strony (dane kontaktowe poniżej).\n\n"
        . "2. Jakie dane i po co\nPrzetwarzamy dane podane przez Ciebie przy zleceniu lub zgłoszeniu naprawy: imię i nazwisko lub nazwę firmy, numer telefonu, adres e-mail, adres, NIP oraz dane pojazdu (VIN, numer rejestracyjny, marka i model, przebieg). Wykorzystujemy je do przygotowania wyceny, umówienia i wykonania naprawy, kontaktu z Tobą, wystawienia dokumentów oraz rozliczenia usługi.\n\n"
        . "3. Podstawa prawna\nArt. 6 ust. 1 lit. b RODO (wykonanie umowy lub działania przed jej zawarciem na Twoje żądanie), lit. c (obowiązki prawne, np. księgowe i podatkowe) oraz lit. f (nasz prawnie uzasadniony interes: obrona przed roszczeniami i dochodzenie ich, obsługa gwarancji).\n\n"
        . "4. Jak długo przechowujemy dane\nDane z dokumentów rozliczeniowych przechowujemy przez okres wymagany przepisami (zwykle 5 lat od końca roku podatkowego), a dane potrzebne do ewentualnych roszczeń i gwarancji – do czasu ich przedawnienia. Po tym okresie dane usuwamy.\n\n"
        . "5. Komu przekazujemy dane\nDane mogą być powierzane podmiotom, które wspierają nas w działalności (np. biuro rachunkowe, dostawca systemu informatycznego i hostingu), wyłącznie w zakresie niezbędnym do ich zadań. Nie sprzedajemy danych i nie przekazujemy ich poza Europejski Obszar Gospodarczy.\n\n"
        . "6. Twoje prawa\nMasz prawo dostępu do danych, ich sprostowania, usunięcia, ograniczenia przetwarzania, przenoszenia oraz sprzeciwu wobec przetwarzania opartego na prawnie uzasadnionym interesie. Usunięcie danych może być ograniczone obowiązkiem przechowywania dokumentów rozliczeniowych. Aby skorzystać z praw, skontaktuj się z nami (dane poniżej).\n\n"
        . "7. Skarga\nMasz prawo wnieść skargę do Prezesa Urzędu Ochrony Danych Osobowych (ul. Stawki 2, 00-193 Warszawa).\n\n"
        . "8. Dobrowolność\nPodanie danych jest dobrowolne, ale niezbędne do przyjęcia i realizacji zlecenia.";
}

/**
 * Czy użytkownik ma dostęp do wycen i wykonanych prac: administrator zawsze, pozostali tylko z zaznaczonym
 * "docs_access" w profilu (settings/edit_user.php). Przed migracją 0011 (brak kolumny) tylko administrator.
 */
function doc_user_can_access(mysqli $conn, int $userId, int $permissions): bool
{
    if ($permissions === 1) {
        return true;
    }
    require_once __DIR__ . '/migrator.php';
    if ($userId <= 0 || !mig_column_exists($conn, 'users', 'docs_access')) {
        return false;
    }
    $stmt = $conn->prepare('SELECT docs_access FROM users WHERE user_id = ? AND user_status = 1');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row && (int)$row['docs_access'] === 1;
}

/** Zapis flagi dostępu do dokumentów w profilu użytkownika (nic nie robi przed migracją 0011). Zwraca poprzednią wartość lub null. */
function doc_set_user_access(mysqli $conn, int $userId, bool $allowed): ?int
{
    require_once __DIR__ . '/migrator.php';
    if (!mig_column_exists($conn, 'users', 'docs_access')) {
        return null;
    }
    $stmt = $conn->prepare('SELECT docs_access FROM users WHERE user_id = ?');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $old = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $new = $allowed ? 1 : 0;
    $stmt = $conn->prepare('UPDATE users SET docs_access = ? WHERE user_id = ?');
    $stmt->bind_param('ii', $new, $userId);
    $stmt->execute();
    $stmt->close();
    return $old ? (int)$old['docs_access'] : null;
}

/** Etykieta statusu dokumentu. */
function doc_status_label(string $status): string
{
    return $status === DOC_STATUS_FINAL ? 'Zatwierdzony' : 'Szkic';
}

/** Etykieta decyzji klienta. */
function doc_decision_label(string $decision): string
{
    return ['accepted' => 'Zaakceptowana', 'rejected' => 'Odrzucona'][$decision] ?? 'Oczekuje';
}

/** Normalizacja telefonu do porównań: same cyfry, bez prefiksu kraju 48 / 0048 (+48 600 100 200 == 600100200). */
function doc_normalize_phone(string $value): string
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

/** Ten sam wyraz w SQL dla kolumn bez kolumny *_norm (calendar_slots). */
function doc_sql_normalize(string $column): string
{
    return "UPPER(REPLACE(REPLACE(REPLACE(REPLACE({$column},' ',''),'-',''),'.',''),CHAR(9),''))";
}

/** Liczba z formularza ("12,50" / "12.50") -> float lub null, gdy niepoprawna. */
function doc_parse_number($value): ?float
{
    $v = str_replace([' ', "\xC2\xA0"], '', trim((string)$value));
    $v = str_replace(',', '.', $v);
    if ($v === '' || !preg_match('/^-?\d+(\.\d+)?$/', $v)) {
        return null;
    }
    return (float)$v;
}

function doc_type_label(int $type): string
{
    return $type === DOC_TYPE_QUOTE ? 'Wycena' : 'Wykonane prace';
}

function doc_type_prefix(int $type): string
{
    return $type === DOC_TYPE_QUOTE ? 'WYC' : 'PRC';
}

/** Następny numer dokumentu (np. WYC/2026/0001). Wywoływać w transakcji. */
function doc_next_number(mysqli $conn, int $type, string $docDate): string
{
    $year = substr($docDate, 0, 4);
    $prefix = doc_type_prefix($type) . '/' . $year . '/';
    $like = $prefix . '%';
    $stmt = $conn->prepare('SELECT MAX(CAST(SUBSTRING(`number`, ?) AS UNSIGNED)) AS m FROM documents WHERE `number` LIKE ? FOR UPDATE');
    $from = strlen($prefix) + 1;
    $stmt->bind_param('is', $from, $like);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $prefix . str_pad((string)(((int)($row['m'] ?? 0)) + 1), 4, '0', STR_PAD_LEFT);
}

/** Ustawienia firmy / dokumentów jako tablica name => value. */
function doc_settings(mysqli $conn): array
{
    $out = [];
    $res = $conn->query('SELECT `name`, `value` FROM document_settings');
    while ($res && ($r = $res->fetch_assoc())) {
        $out[$r['name']] = (string)$r['value'];
    }
    return $out;
}

function doc_setting_set(mysqli $conn, string $name, ?string $value): void
{
    $stmt = $conn->prepare('INSERT INTO document_settings (`name`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)');
    $stmt->bind_param('ss', $name, $value);
    $stmt->execute();
    $stmt->close();
}

function doc_validity_days(array $settings): int
{
    $d = (int)($settings['validity_days'] ?? DOC_DEFAULT_VALIDITY_DAYS);
    return ($d >= 1 && $d <= 365) ? $d : DOC_DEFAULT_VALIDITY_DAYS;
}

/** Dokumenty pasujące do auta: po VIN, a gdy VIN pusty (po którejkolwiek stronie) - po numerze rejestracyjnym. */
function doc_find_for_vehicle(mysqli $conn, string $vin, string $plate, int $excludeId = 0, int $limit = 20): array
{
    $v = doc_normalize($vin);
    $p = doc_normalize($plate);
    if ($v === '' && $p === '') {
        return [];
    }
    $stmt = $conn->prepare(
        "SELECT document_id, doc_type, `number`, doc_date, total FROM documents
         WHERE document_id <> ?
           AND ( (? <> '' AND vin_norm = ?)
              OR ((? = '' OR vin_norm = '') AND ? <> '' AND plate_norm = ?) )
         ORDER BY doc_date DESC, document_id DESC LIMIT ?"
    );
    $stmt->bind_param('isssssi', $excludeId, $v, $v, $v, $p, $p, $limit);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

/** Rezerwacje pasujące do auta (tylko u mechaników dostępnych dla użytkownika), tą samą regułą co wyżej. */
function doc_find_reservations(mysqli $conn, int $userId, string $vin, string $plate, int $limit = 20): array
{
    $v = doc_normalize($vin);
    $p = doc_normalize($plate);
    $ids = permitted_mechanic_ids($conn, $userId);
    if (($v === '' && $p === '') || !$ids) {
        return [];
    }
    $in = implode(',', array_map('intval', $ids));
    $nv = doc_sql_normalize('reservation_vin');
    $np = doc_sql_normalize('reservation_plate');
    $stmt = $conn->prepare(
        "SELECT slot_id, slot_date, slot_time_start, reservation_title FROM calendar_slots
         WHERE mechanic_id IN ($in)
           AND ( (? <> '' AND $nv = ?)
              OR ((? = '' OR COALESCE(reservation_vin,'') = '') AND ? <> '' AND $np = ?) )
         ORDER BY slot_date DESC, slot_time_start DESC LIMIT ?"
    );
    $stmt->bind_param('sssssi', $v, $v, $v, $p, $p, $limit);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

/** Formatowanie kwoty: 1 234,50 (spacja jako separator tysięcy) */
function doc_money($value): string
{
    return number_format((float)$value, 2, ',', ' ');
}
