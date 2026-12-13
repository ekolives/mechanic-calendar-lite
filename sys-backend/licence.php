<?php
/**
 * Licencja na aktualizacje z panelu.
 *
 * Klucz licencji to: base64url(JSON{id, exp, plan, kid}) . base64url(podpis Ed25519 tego JSON-a).
 * Aplikacja zawiera tylko klucze PUBLICZNE, więc może sprawdzać licencje, ale nie może ich wystawiać.
 * Tajny klucz podpisu trzyma wyłącznie właściciel (tools/, poza serwerami klientów).
 *
 * Wygaśnięcie licencji blokuje wyłącznie aktualizacje z panelu - sama aplikacja działa dalej.
 * Wymaga rozszerzenia sodium (wbudowane w PHP od 7.2). Dołączać po db_connect.php.
 */

/**
 * Klucze publiczne Ed25519 (base64url bez dopełnienia), indeksowane numerem klucza `kid` z licencji.
 * Wklej tu wynik tools/generate-keys.php. Nowy klucz = nowy numer; stare zostają, dopóki chcesz honorować stare licencje.
 */
const LICENCE_PUBLIC_KEYS = [
    1 => 'AcH0o8-rrWFVCQrGsE8qo2Ry20ndlzJO1gu1sBjVZxA'
];

const LICENCE_WARN_DAYS = 30;

/** Odczyt wartości z app_meta (null, gdy brak). */
function app_meta_get(mysqli $conn, string $name): ?string
{
    $stmt = $conn->prepare('SELECT `value` FROM app_meta WHERE `name` = ?');
    $stmt->bind_param('s', $name);
    $stmt->execute();
    $stmt->bind_result($value);
    $found = $stmt->fetch();
    $stmt->close();
    return $found ? (string)$value : null;
}

function app_meta_set(mysqli $conn, string $name, string $value): void
{
    $stmt = $conn->prepare('INSERT INTO app_meta (`name`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)');
    $stmt->bind_param('ss', $name, $value);
    $stmt->execute();
    $stmt->close();
}

/** Identyfikator instalacji. Zwykle tworzy go migracja; tu awaryjnie, gdyby go brakowało. */
function licence_installation_id(mysqli $conn): string
{
    $id = app_meta_get($conn, 'installation_id');
    if ($id === null || $id === '') {
        $new = bin2hex(random_bytes(16));
        $stmt = $conn->prepare("INSERT IGNORE INTO app_meta (`name`, `value`) VALUES ('installation_id', ?)");
        $stmt->bind_param('s', $new);
        $stmt->execute();
        $stmt->close();
        $id = app_meta_get($conn, 'installation_id') ?? $new;
    }
    return $id;
}

/**
 * Sprawdza klucz licencji względem identyfikatora instalacji.
 * Zwraca ['state' => ..., 'exp' => ?string, 'plan' => ?string, 'days_left' => ?int].
 * Stany: valid, expired, mismatch (inna instalacja), invalid (zły format/podpis), unavailable (z polem 'reason': no_sodium | no_keys).
 */
function licence_verify(string $licenceKey, string $installationId, ?DateTimeImmutable $today = null): array
{
    $out = ['state' => 'invalid', 'exp' => null, 'plan' => null, 'days_left' => null];

    // 'unavailable' ma dwie różne przyczyny, które trzeba odróżnić w komunikacie: brak sodium na serwerze albo brak kluczy w aplikacji
    if (!function_exists('sodium_crypto_sign_verify_detached')) {
        $out['state'] = 'unavailable';
        $out['reason'] = 'no_sodium';
        return $out;
    }
    if (!LICENCE_PUBLIC_KEYS) {
        $out['state'] = 'unavailable';
        $out['reason'] = 'no_keys';
        return $out;
    }

    $parts = explode('.', trim($licenceKey));
    if (count($parts) !== 2) {
        return $out;
    }
    try {
        $payload = sodium_base642bin($parts[0], SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
        $sig = sodium_base642bin($parts[1], SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
    } catch (Throwable $e) {
        return $out;
    }
    if (strlen($sig) !== SODIUM_CRYPTO_SIGN_BYTES) {
        return $out;
    }

    $data = json_decode($payload, true);
    if (!is_array($data) || !isset($data['id'], $data['exp'], $data['kid'])
        || !is_string($data['id']) || !is_string($data['exp']) || !is_int($data['kid'])) {
        return $out;
    }

    $publicB64 = LICENCE_PUBLIC_KEYS[$data['kid']] ?? null;
    if ($publicB64 === null) {
        return $out;
    }
    try {
        $public = sodium_base642bin($publicB64, SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
    } catch (Throwable $e) {
        return $out;
    }
    if (strlen($public) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES
        || !sodium_crypto_sign_verify_detached($sig, $payload, $public)) {
        return $out;
    }

    // podpis poprawny - dane można uznać za wiarygodne
    $exp = DateTimeImmutable::createFromFormat('!Y-m-d', $data['exp']);
    if (!$exp || $exp->format('Y-m-d') !== $data['exp']) {
        return $out;
    }
    $out['exp'] = $data['exp'];
    $out['plan'] = isset($data['plan']) && is_string($data['plan']) ? $data['plan'] : null;

    if (!hash_equals($installationId, $data['id'])) {
        $out['state'] = 'mismatch';
        return $out;
    }

    $today = $today ?? new DateTimeImmutable('today');
    $out['days_left'] = (int)$today->diff($exp)->format('%r%a');
    $out['state'] = $out['days_left'] >= 0 ? 'valid' : 'expired';
    return $out;
}

/** Czytelny opis, dlaczego sprawdzanie licencji jest niedostępne (dla stanu 'unavailable'). */
function licence_unavailable_message(?string $reason): string
{
    if ($reason === 'no_sodium') {
        return 'Na serwerze brakuje rozszerzenia PHP „sodium” (PHP ' . PHP_VERSION . '). Włącz je w ustawieniach PHP hostingu lub poproś o to administratora serwera. '
            . 'Bez niego nie da się sprawdzić licencji ani podpisu aktualizacji.';
    }
    return 'W tej wersji aplikacji nie wpisano klucza publicznego licencji (LICENCE_PUBLIC_KEYS w sys-backend/licence.php).';
}

/** Status licencji zapisanej w bazie: jak licence_verify() plus stan 'none', gdy klucza nie wpisano. */
function licence_status(mysqli $conn): array
{
    $key = app_meta_get($conn, 'licence_key');
    if ($key === null || $key === '') {
        return ['state' => 'none', 'exp' => null, 'plan' => null, 'days_left' => null];
    }
    return licence_verify($key, licence_installation_id($conn));
}

/** Czy aktualizacje z panelu są dozwolone. Do użycia także po stronie serwera, nie tylko w interfejsie. */
function licence_allows_updates(mysqli $conn): bool
{
    return licence_status($conn)['state'] === 'valid';
}
