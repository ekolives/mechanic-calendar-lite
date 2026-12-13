<?php
/**
 * Aktualizator aplikacji z wydań na GitHubie.
 *
 * Wydanie = tag + pliki: mechanic-calendar-lite-X.Y.Z.zip i manifest.json (suma SHA-256 + podpis Ed25519 tym samym
 * kluczem co licencje, patrz tools/build-release.php). Podpis jest obowiązkowy: aktualizator wgrywa kod PHP,
 * więc przejęcie konta GitHub bez klucza podpisu nie wystarcza do wydania złośliwej aktualizacji.
 *
 * Aktualizacja to kolejne kroki wywoływane osobnymi żądaniami (limit czasu PHP, pasek postępu, możliwość wznowienia):
 *   download -> extract -> backup -> apply -> migrate -> verify -> finish
 * Do kroku "backup" włącznie nic w aplikacji się nie zmienia. Błąd w kolejnych krokach wycofuje pliki i bazę z migawki.
 * Kroki "apply" i "migrate" muszą być osobnymi żądaniami: migracje mają się wykonać już na nowym kodzie.
 *
 * Stan trzyma plik update-state.json w katalogu kopii (poza bazą, więc przywrócenie bazy go nie kasuje).
 * Dołączać po db_connect.php.
 */
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/migrator.php';
require_once __DIR__ . '/licence.php';
require_once __DIR__ . '/backup.php';
require_once __DIR__ . '/audit.php';

const UPDATE_REPO = 'ekolives/mechanic-calendar-lite';  // jedno miejsce na adres repozytorium (zmiana nazwy konta/repo)
const UPDATE_HOSTS = ['api.github.com', 'github.com'];
const UPDATE_HOST_SUFFIXES = ['.githubusercontent.com'];
const UPDATE_CACHE_TTL = 900;                           // 15 min - limit GitHuba to 60 zapytań/h na IP
const UPDATE_MAX_ZIP = 52428800;                        // 50 MB
const UPDATE_MAX_UNPACKED = 157286400;                  // 150 MB po rozpakowaniu (ochrona przed zip bomb)
const UPDATE_MAX_FILES = 5000;
const UPDATE_STALE_SECONDS = 1800;
const UPDATE_SIG_PREFIX = "mcl-release-v1\n";

/** Pliki, których aktualizacja nigdy nie nadpisuje ani nie usuwa. */
const UPDATE_PROTECTED_FILES = ['sys-backend/config.php', 'sys-backend/maintenance.lock'];
const UPDATE_PROTECTED_PREFIXES = ['install/', 'tools/', 'backups/', '.git/'];

const UPDATE_STEPS = [
    'download' => 'Pobieranie i weryfikacja paczki',
    'extract'  => 'Rozpakowanie i kontrola zawartości',
    'backup'   => 'Kopia zapasowa i tryb serwisowy',
    'apply'    => 'Podmiana plików',
    'migrate'  => 'Migracje bazy danych',
    'verify'   => 'Kontrola po aktualizacji',
    'finish'   => 'Zakończenie',
];

function update_is_protected(string $rel): bool
{
    if (in_array($rel, UPDATE_PROTECTED_FILES, true)) {
        return true;
    }
    foreach (UPDATE_PROTECTED_PREFIXES as $prefix) {
        if (strncmp($rel, $prefix, strlen($prefix)) === 0) {
            return true;
        }
    }
    return false;
}

function update_installed_version(): string
{
    return trim((string)@file_get_contents(backup_app_root() . '/VERSION'));
}

/* ------------------------------------------------------------------ HTTP / GitHub */

function update_url_allowed(string $url): bool
{
    $p = parse_url($url);
    if (!$p || ($p['scheme'] ?? '') !== 'https' || empty($p['host'])) {
        return false;
    }
    $host = strtolower($p['host']);
    if (in_array($host, UPDATE_HOSTS, true)) {
        return true;
    }
    foreach (UPDATE_HOST_SUFFIXES as $suffix) {
        if (substr($host, -strlen($suffix)) === $suffix) {
            return true;
        }
    }
    return false;
}

/** Nagłówki ostatniej odpowiedzi (po przekierowaniach) z listy surowych linii: nazwa małymi literami => wartość. */
function update_parse_headers(array $lines): array
{
    $h = [];
    foreach ($lines as $line) {
        $line = trim((string)$line);
        if (preg_match('#^HTTP/\S+\s+\d{3}#', $line)) {
            $h = [];  // nowa odpowiedź (np. po przekierowaniu) - zaczynamy od zera
        } elseif (strpos($line, ':') !== false) {
            [$k, $v] = explode(':', $line, 2);
            $h[strtolower(trim($k))] = trim($v);
        }
    }
    return $h;
}

/**
 * Czytelny opis błędu HTTP z GitHuba. Odróżnia wyczerpany limit zapytań (z godziną odnowienia) od innych odmów,
 * a przy innych podaje komunikat samego GitHuba, żeby nie zgadywać przyczyny.
 */
function update_describe_http_error(int $code, array $headers, string $body, ?int $now = null): string
{
    $now = $now ?? time();
    $msg = '';
    $json = json_decode($body, true);
    if (is_array($json) && isset($json['message']) && is_string($json['message'])) {
        $msg = $json['message'];
    } elseif ($body !== '' && stripos($body, '<html') === false) {
        $msg = $body;
    }
    $msg = trim(preg_replace('/\s+/', ' ', mb_substr($msg, 0, 300)));

    if ($code === 404) {
        return 'Nie znaleziono wydania na GitHubie (HTTP 404).';
    }
    if ($code === 403 || $code === 429) {
        $remaining = $headers['x-ratelimit-remaining'] ?? null;
        $reset = isset($headers['x-ratelimit-reset']) ? (int)$headers['x-ratelimit-reset'] : 0;
        $retry = isset($headers['retry-after']) ? (int)$headers['retry-after'] : 0;
        $limit = $headers['x-ratelimit-limit'] ?? '60';
        $isRate = $remaining === '0' || $code === 429 || $retry > 0 || stripos($msg, 'rate limit') !== false;

        if ($isRate) {
            if ($reset > $now) {
                $when = 'Limit odnowi się za ok. ' . max(1, (int)ceil(($reset - $now) / 60)) . ' min (o ' . date('H:i', $reset) . ' czasu serwera).';
            } elseif ($retry > 0) {
                $when = 'Spróbuj ponownie za ok. ' . max(1, (int)ceil($retry / 60)) . ' min.';
            } else {
                $when = 'Spróbuj ponownie za godzinę.';
            }
            return 'Wyczerpano limit zapytań do GitHuba (' . $limit . ' na godzinę dla adresu IP tego serwera, a na współdzielonym hostingu dzieli go wiele stron). ' . $when;
        }
        return 'GitHub odrzucił zapytanie (HTTP ' . $code . ')' . ($msg !== '' ? ': ' . $msg : '')
            . '. To nie wygląda na limit zapytań - możliwa blokada adresu IP serwera lub zapory hostingu.'
            . ($remaining !== null ? ' Pozostało zapytań: ' . $remaining . '.' : '');
    }
    return 'GitHub zwrócił błąd HTTP ' . $code . ($msg !== '' ? ': ' . $msg : '') . '.';
}

/**
 * Pobiera adres HTTPS (certyfikat jest weryfikowany). Bez $dest zwraca treść, z $dest zapisuje do pliku i zwraca true.
 * Odpowiedź większa niż $maxBytes jest odrzucana.
 */
function update_http_get(string $url, int $maxBytes, ?string $dest = null)
{
    if (!update_url_allowed($url)) {
        throw new RuntimeException('Niedozwolony adres pobierania.');
    }
    $isApi = (parse_url($url, PHP_URL_HOST) === 'api.github.com');
    $out = $dest !== null ? @fopen($dest, 'wb') : null;
    if ($dest !== null && !$out) {
        throw new RuntimeException('Nie można zapisać pobieranego pliku.');
    }
    $body = '';
    $size = 0;
    $tooBig = false;
    $rawHeaders = [];

    try {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS => 5,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_TIMEOUT => 300,
                CURLOPT_USERAGENT => 'MechanicCalendarLite-Updater',
                CURLOPT_HTTPHEADER => [$isApi ? 'Accept: application/vnd.github+json' : 'Accept: */*'],
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_HEADERFUNCTION => static function ($ch, $line) use (&$rawHeaders) {
                    $rawHeaders[] = $line;
                    return strlen($line);
                },
                CURLOPT_WRITEFUNCTION => static function ($ch, $data) use (&$body, &$size, &$tooBig, $out, $maxBytes) {
                    $size += strlen($data);
                    if ($size > $maxBytes) {
                        $tooBig = true;
                        return 0;
                    }
                    if ($out) {
                        fwrite($out, $data);
                    } else {
                        $body .= $data;
                    }
                    return strlen($data);
                },
            ]);
            $ok = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $err = curl_error($ch);
            curl_close($ch);
            if ($tooBig) {
                throw new RuntimeException('Pobierany plik jest większy niż dozwolone ' . round($maxBytes / 1048576) . ' MB.');
            }
            if ($ok === false) {
                throw new RuntimeException('Nie udało się połączyć z GitHubem: ' . $err);
            }
        } elseif (ini_get('allow_url_fopen')) {
            $ctx = stream_context_create(['http' => [
                'timeout' => 300, 'follow_location' => 1, 'max_redirects' => 5, 'ignore_errors' => true,
                'user_agent' => 'MechanicCalendarLite-Updater',
                'header' => $isApi ? "Accept: application/vnd.github+json\r\n" : "Accept: */*\r\n",
            ], 'ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
            $in = @fopen($url, 'rb', false, $ctx);
            if (!$in) {
                throw new RuntimeException('Nie udało się połączyć z GitHubem.');
            }
            $code = 0;
            $rawHeaders = $http_response_header ?? [];
            foreach ($rawHeaders as $h) {
                if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) {
                    $code = (int)$m[1];  // ostatni status (po przekierowaniach)
                }
            }
            while (!feof($in)) {
                $chunk = fread($in, 65536);
                if ($chunk === false) {
                    break;
                }
                $size += strlen($chunk);
                if ($size > $maxBytes) {
                    fclose($in);
                    throw new RuntimeException('Pobierany plik jest większy niż dozwolone ' . round($maxBytes / 1048576) . ' MB.');
                }
                $out ? fwrite($out, $chunk) : $body .= $chunk;
            }
            fclose($in);
        } else {
            throw new RuntimeException('Serwer nie ma ani rozszerzenia curl, ani allow_url_fopen - nie można pobierać aktualizacji.');
        }
    } catch (Throwable $e) {
        if ($out) {
            fclose($out);
            @unlink((string)$dest);
        }
        throw $e;
    }
    if ($out) {
        fclose($out);
    }
    if ($code !== 200) {
        if ($dest !== null) {
            $body = (string)@file_get_contents($dest, false, null, 0, 4096);  // treść błędu trafiła do pliku docelowego
            @unlink($dest);
        }
        throw new RuntimeException(update_describe_http_error($code, update_parse_headers($rawHeaders), mb_substr((string)$body, 0, 4096)));
    }
    return $dest !== null ? true : $body;
}

/**
 * Najnowsze wydanie z GitHuba (bez wersji roboczych i pre-release). Wynik jest cache'owany w app_meta.
 * Zwraca ['data' => [...], 'fetched_at' => int, 'cached' => bool].
 */
function update_fetch_release(?mysqli $conn, bool $force = false): array
{
    if ($conn && !$force) {
        try {
            $c = json_decode((string)app_meta_get($conn, 'update_cache'), true);
            if (is_array($c) && isset($c['data'], $c['fetched_at']) && time() - (int)$c['fetched_at'] < UPDATE_CACHE_TTL) {
                return ['data' => $c['data'], 'fetched_at' => (int)$c['fetched_at'], 'cached' => true];
            }
        } catch (Throwable $e) {
            // brak tabeli app_meta (niewykonane migracje) - działamy bez cache
        }
    }

    $json = update_http_get('https://api.github.com/repos/' . UPDATE_REPO . '/releases/latest', 1048576);
    $r = json_decode((string)$json, true);
    if (!is_array($r) || empty($r['tag_name'])) {
        throw new RuntimeException('Nieprawidłowa odpowiedź GitHuba.');
    }
    $version = ltrim((string)$r['tag_name'], 'vV');
    if (!preg_match('/^\d+\.\d+\.\d+$/', $version) || !empty($r['draft']) || !empty($r['prerelease'])) {
        throw new RuntimeException('Najnowsze wydanie ma nieobsługiwany numer wersji (' . $r['tag_name'] . ').');
    }
    $manifestUrl = $zipUrl = null;
    $zipSize = 0;
    foreach ((array)($r['assets'] ?? []) as $a) {
        $name = (string)($a['name'] ?? '');
        $url = (string)($a['browser_download_url'] ?? '');
        if ($name === 'manifest.json' && update_url_allowed($url)) {
            $manifestUrl = $url;
        } elseif ($name === 'mechanic-calendar-lite-' . $version . '.zip' && update_url_allowed($url)) {
            $zipUrl = $url;
            $zipSize = (int)($a['size'] ?? 0);
        }
    }
    $data = [
        'version' => $version,
        'tag' => (string)$r['tag_name'],
        'name' => mb_substr((string)($r['name'] ?? ''), 0, 200),
        'published_at' => (string)($r['published_at'] ?? ''),
        'body' => mb_substr((string)($r['body'] ?? ''), 0, 20000),
        'manifest_url' => $manifestUrl,
        'zip_url' => $zipUrl,
        'zip_size' => $zipSize,
        'assets_ok' => $manifestUrl !== null && $zipUrl !== null,
    ];
    $now = time();
    if ($conn) {
        try {
            app_meta_set($conn, 'update_cache', json_encode(['data' => $data, 'fetched_at' => $now]));
        } catch (Throwable $e) {
            // cache jest tylko optymalizacją
        }
    }
    return ['data' => $data, 'fetched_at' => $now, 'cached' => false];
}

function update_is_newer(string $version, string $installed): bool
{
    return $installed === '' || version_compare($version, $installed, '>');
}

/** Podpis wydania: Ed25519 po "mcl-release-v1\n<wersja>\n<sha256>" kluczem o numerze kid. */
function update_verify_signature(array $m): void
{
    $pub = LICENCE_PUBLIC_KEYS[$m['kid'] ?? 0] ?? null;
    if (!function_exists('sodium_crypto_sign_verify_detached')) {
        throw new RuntimeException('Na serwerze brakuje rozszerzenia PHP „sodium” - nie można zweryfikować podpisu wydania.');
    }
    if ($pub === null) {
        throw new RuntimeException('Wydanie jest podpisane kluczem (kid ' . (int)($m['kid'] ?? 0) . '), którego ta wersja aplikacji nie zna.');
    }
    try {
        $sig = sodium_base642bin((string)$m['signature'], SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
        $key = sodium_base642bin($pub, SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
        $ok = strlen($sig) === SODIUM_CRYPTO_SIGN_BYTES
            && sodium_crypto_sign_verify_detached($sig, UPDATE_SIG_PREFIX . $m['version'] . "\n" . $m['sha256'], $key);
    } catch (Throwable $e) {
        $ok = false;
    }
    if (!$ok) {
        throw new RuntimeException('Podpis wydania jest nieprawidłowy - aktualizacja przerwana.');
    }
}

/** Pobiera i sprawdza manifest wydania (struktura + podpis). */
function update_fetch_manifest(array $release): array
{
    if (empty($release['manifest_url'])) {
        throw new RuntimeException('Wydanie nie zawiera pliku manifest.json.');
    }
    $m = json_decode((string)update_http_get($release['manifest_url'], 262144), true);
    if (!is_array($m)
        || ($m['version'] ?? null) !== $release['version']
        || !preg_match('/^[0-9a-f]{64}$/', (string)($m['sha256'] ?? ''))
        || !is_int($m['size'] ?? null) || $m['size'] < 1 || $m['size'] > UPDATE_MAX_ZIP
        || !is_int($m['kid'] ?? null) || !is_string($m['signature'] ?? null)
        || !is_array($m['requirements'] ?? null)) {
        throw new RuntimeException('Manifest wydania jest nieprawidłowy.');
    }
    update_verify_signature($m);
    return $m;
}

/* ------------------------------------------------------------------ wymagania środowiska */

function update_ini_bytes(string $v): int
{
    $v = trim($v);
    if ($v === '-1') {
        return -1;
    }
    $n = (int)$v;
    switch (strtolower(substr($v, -1))) {
        case 'g':
            $n *= 1024;
            // no break
        case 'm':
            $n *= 1024;
            // no break
        case 'k':
            $n *= 1024;
    }
    return $n;
}

/**
 * Sprawdza wymagania (z requirements.json nowej wersji). Zwraca ['items' => [...], 'blocking' => int, 'warnings' => int].
 * Każdy element: ['label', 'required', 'actual', 'status' => ok|fail|warn].
 */
function update_check_requirements(array $req, ?mysqli $conn, string $fromVersion): array
{
    $items = [];
    $add = static function (string $label, string $required, string $actual, string $status) use (&$items): void {
        $items[] = ['label' => $label, 'required' => $required, 'actual' => $actual, 'status' => $status];
    };

    if ((int)($req['schema'] ?? 0) !== 1) {
        $add('Format wymagań', '1', (string)($req['schema'] ?? '?'), 'fail');
        $items[count($items) - 1]['hint'] = 'Ta wersja wymaga nowszego aktualizatora. Zaktualizuj aplikację ręcznie (FTP).';
        return ['items' => $items, 'blocking' => 1, 'warnings' => 0];
    }

    $phpMin = (string)($req['php']['min'] ?? '');
    if ($phpMin !== '') {
        $add('Wersja PHP', '>= ' . $phpMin, PHP_VERSION, version_compare(PHP_VERSION, $phpMin, '>=') ? 'ok' : 'fail');
    }
    foreach ((array)($req['php']['extensions'] ?? []) as $ext) {
        $has = extension_loaded((string)$ext);
        $add('Rozszerzenie PHP: ' . $ext, 'wymagane', $has ? 'jest' : 'brak', $has ? 'ok' : 'fail');
    }

    if ($conn && isset($req['database']) && is_array($req['database'])) {
        $info = (string)$conn->server_info;
        $isMaria = stripos($info, 'mariadb') !== false;
        $ver = $isMaria && preg_match('/(\d+\.\d+\.\d+)-MariaDB/i', $info, $m) ? $m[1]
            : (preg_match('/(\d+\.\d+\.\d+)/', $info, $m) ? $m[1] : '0');
        $kind = $isMaria ? 'mariadb' : 'mysql';
        $min = (string)($req['database'][$kind] ?? '');
        if ($min !== '') {
            $add('Baza danych (' . ($isMaria ? 'MariaDB' : 'MySQL') . ')', '>= ' . $min, $ver, version_compare($ver, $min, '>=') ? 'ok' : 'fail');
        }
    }

    if (isset($req['network'])) {
        $net = function_exists('curl_init') || ini_get('allow_url_fopen');
        $add('Połączenia wychodzące HTTPS', 'curl lub allow_url_fopen', $net ? 'jest' : 'brak', $net ? 'ok' : 'fail');
    }

    $root = backup_app_root();
    foreach ((array)($req['filesystem']['writable'] ?? []) as $path) {
        $abs = ((string)$path === './') ? $root : $root . '/' . trim((string)$path, '/');
        $ok = is_dir($abs) && is_writable($abs);
        $add('Zapis do katalogu: ' . $path, 'zapisywalny', $ok ? 'tak' : 'nie', $ok ? 'ok' : 'fail');
    }
    $minDisk = (int)($req['filesystem']['min_free_disk_mb'] ?? 0);
    if ($minDisk > 0) {
        $free = @disk_free_space($root);
        $freeMb = $free === false ? null : (int)floor($free / 1048576);
        $add('Wolne miejsce na dysku', '>= ' . $minDisk . ' MB', $freeMb === null ? 'nieznane' : $freeMb . ' MB',
            $freeMb === null ? 'warn' : ($freeMb >= $minDisk ? 'ok' : 'fail'));
    }

    $memMin = (int)($req['php_ini']['memory_limit_mb'] ?? 0);
    if ($memMin > 0) {
        $mem = update_ini_bytes((string)ini_get('memory_limit'));
        $add('memory_limit', '>= ' . $memMin . ' MB', $mem === -1 ? 'bez limitu' : round($mem / 1048576) . ' MB',
            ($mem === -1 || $mem >= $memMin * 1048576) ? 'ok' : 'warn');
    }
    $timeMin = (int)($req['php_ini']['max_execution_time_s'] ?? 0);
    if ($timeMin > 0) {
        $t = (int)ini_get('max_execution_time');
        $add('max_execution_time', '>= ' . $timeMin . ' s', $t === 0 ? 'bez limitu' : $t . ' s', ($t === 0 || $t >= $timeMin) ? 'ok' : 'warn');
    }

    $minFrom = (string)($req['upgrade_from']['min_version'] ?? '');
    if ($minFrom !== '' && $fromVersion !== '') {
        $ok = version_compare($fromVersion, $minFrom, '>=');
        $add('Wersja wyjściowa', '>= ' . $minFrom, $fromVersion, $ok ? 'ok' : 'fail');
        if (!$ok) {
            $items[count($items) - 1]['hint'] = 'Zaktualizuj najpierw do wersji ' . $minFrom . ' lub nowszej (ręcznie lub krokowo).';
        }
    }

    $blocking = $warnings = 0;
    foreach ($items as $i) {
        $i['status'] === 'fail' && $blocking++;
        $i['status'] === 'warn' && $warnings++;
    }
    return ['items' => $items, 'blocking' => $blocking, 'warnings' => $warnings];
}

/**
 * Sprawdzenie dostępności aktualizacji razem z oceną wymagań środowiska (bez pobierania paczki, nic nie zmienia).
 * Działa bez licencji. Wynik jest cache'owany; $force pomija cache (przycisk „Sprawdź”).
 * Zwraca ['release', 'fetched_at', 'newer', 'requirements' (lub null), 'manifest_error' (lub null), 'installed'].
 */
function update_check(mysqli $conn, bool $force = false): array
{
    if (!$force) {
        $c = json_decode((string)app_meta_get($conn, 'update_check'), true);
        if (is_array($c) && isset($c['fetched_at'], $c['installed']) && time() - (int)$c['fetched_at'] < UPDATE_CACHE_TTL
            && $c['installed'] === update_installed_version()) {
            return $c;
        }
    }
    $fetched = update_fetch_release($conn, $force);
    $rel = $fetched['data'];
    $installed = update_installed_version();
    $out = ['release' => $rel, 'fetched_at' => $fetched['fetched_at'], 'installed' => $installed,
        'newer' => update_is_newer($rel['version'], $installed), 'requirements' => null, 'manifest_error' => null];
    if ($out['newer']) {
        if (!$rel['assets_ok']) {
            $out['manifest_error'] = 'Wydanie nie zawiera kompletu plików (manifest.json i paczka ZIP).';
        } else {
            try {
                $out['requirements'] = update_check_requirements(update_fetch_manifest($rel)['requirements'], $conn, $installed);
            } catch (Throwable $e) {
                $out['manifest_error'] = $e->getMessage();
            }
        }
    }
    app_meta_set($conn, 'update_check', json_encode($out));
    return $out;
}

/* ------------------------------------------------------------------ stan aktualizacji */

function update_state_path(): string
{
    return backup_root() . '/update-state.json';
}

function update_state_load(): ?array
{
    $f = update_state_path();
    $s = is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
    return is_array($s) ? $s : null;
}

function update_state_save(array $s): void
{
    $s['updated_at'] = time();
    if (file_put_contents(update_state_path(), json_encode($s, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX) === false) {
        throw new RuntimeException('Nie można zapisać stanu aktualizacji.');
    }
}

/** Skrót stanu dla interfejsu. */
function update_status(): array
{
    $s = update_state_load();
    if (!$s) {
        return ['status' => 'none'];
    }
    $idx = (int)($s['step'] ?? 0);
    $names = array_keys(UPDATE_STEPS);
    return [
        'status' => (string)($s['status'] ?? 'none'),
        'from' => $s['from'] ?? null,
        'to' => $s['to'] ?? null,
        'step' => $names[$idx] ?? null,
        'step_label' => UPDATE_STEPS[$names[$idx] ?? ''] ?? null,
        'step_index' => $idx,
        'steps_total' => count($names),
        'error' => $s['error'] ?? null,
        'backup_id' => $s['backup_id'] ?? null,
        'updated_at' => $s['updated_at'] ?? null,
        'stale' => (($s['status'] ?? '') === 'running') && time() - (int)($s['updated_at'] ?? 0) > UPDATE_STALE_SECONDS,
    ];
}

function update_work_dir(array $s): string
{
    return backup_root() . '/.upd-' . $s['id'];
}

function update_cleanup_work(array $s): void
{
    if (!empty($s['id']) && preg_match('/^[0-9a-f]{12}$/', (string)$s['id'])) {
        backup_rrmdir(update_work_dir($s));
    }
}

/* ------------------------------------------------------------------ start */

/** Tworzy stan aktualizacji (bez sieci - samo przygotowanie). $manifest musi być już zweryfikowany. */
function update_begin(string $user, array $release, array $manifest): array
{
    $existing = update_state_load();
    if ($existing && ($existing['status'] ?? '') === 'running') {
        throw new RuntimeException('Poprzednia aktualizacja została przerwana. Wznów ją albo wycofaj, zanim zaczniesz nową.');
    }
    if ($existing && ($existing['status'] ?? '') === 'failed_rollback') {
        throw new RuntimeException('Poprzednie wycofanie nie powiodło się. Przywróć kopię ręcznie lub ponów wycofanie.');
    }
    $s = [
        'id' => bin2hex(random_bytes(6)),
        'status' => 'running',
        'step' => 0,
        'from' => update_installed_version(),
        'to' => $release['version'],
        'user' => $user,
        'started_at' => time(),
        'zip_url' => $release['zip_url'] ?? null,
        'manifest' => $manifest,
        'backup_id' => null,
        'db_touched' => false,
        'new_files' => [],
        'error' => null,
    ];
    $work = update_work_dir($s);
    if (!@mkdir($work, 0750, true) && !is_dir($work)) {
        throw new RuntimeException('Nie można utworzyć katalogu roboczego aktualizacji.');
    }
    update_state_save($s);
    return $s;
}

/**
 * Rozpoczyna aktualizację z GitHuba. Wszystkie warunki sprawdza po stronie serwera (nie ufamy przyciskowi w interfejsie).
 * Zwraca ['ok' => true, 'status' => ...] albo ['ok' => false, 'error' => ..., 'requirements' => ...].
 */
function update_start(mysqli $conn, string $user): array
{
    if (!migrator_is_current($conn)) {
        return ['ok' => false, 'error' => 'Najpierw uruchom migracje bazy danych.'];
    }
    if (!licence_allows_updates($conn)) {
        return ['ok' => false, 'error' => 'Aktualizacje z panelu wymagają ważnej licencji.'];
    }
    $rel = update_fetch_release($conn, true)['data'];
    $installed = update_installed_version();
    if (!update_is_newer($rel['version'], $installed)) {
        return ['ok' => false, 'error' => 'Masz już aktualną wersję (' . $installed . ').'];
    }
    if (!$rel['assets_ok']) {
        return ['ok' => false, 'error' => 'Wydanie ' . $rel['version'] . ' nie zawiera kompletu plików (manifest.json i paczka ZIP).'];
    }
    $manifest = update_fetch_manifest($rel);
    $req = update_check_requirements($manifest['requirements'], $conn, $installed);
    if ($req['blocking'] > 0) {
        return ['ok' => false, 'error' => 'Środowisko nie spełnia wymagań nowej wersji.', 'requirements' => $req];
    }
    update_begin($user, $rel, $manifest);
    audit_log($conn, $user, 'aktualizacja', 'start ' . $installed . ' -> ' . $rel['version']);
    return ['ok' => true, 'status' => update_status(), 'requirements' => $req];
}

/* ------------------------------------------------------------------ kroki */

function update_step_download(array &$s): string
{
    $m = $s['manifest'];
    $zip = update_work_dir($s) . '/update.zip';
    // wznowienie: poprawnie pobrana paczka nie jest pobierana drugi raz
    if (!is_file($zip) || hash_file('sha256', $zip) !== $m['sha256']) {
        if (empty($s['zip_url'])) {
            throw new RuntimeException('Brak adresu paczki.');
        }
        update_http_get($s['zip_url'], min((int)$m['size'], UPDATE_MAX_ZIP), $zip);
    }
    if (filesize($zip) !== (int)$m['size'] || !hash_equals($m['sha256'], (string)hash_file('sha256', $zip))) {
        @unlink($zip);
        throw new RuntimeException('Paczka jest uszkodzona lub podmieniona (niezgodna suma SHA-256).');
    }
    update_verify_signature($m);
    return 'Paczka pobrana, suma SHA-256 i podpis są poprawne.';
}

function update_step_extract(array &$s): string
{
    $work = update_work_dir($s);
    $dest = $work . '/new';
    backup_rrmdir($dest);
    @mkdir($dest, 0750, true);

    $zip = new ZipArchive();
    if ($zip->open($work . '/update.zip', ZipArchive::RDONLY) !== true) {
        throw new RuntimeException('Nie można otworzyć paczki ZIP.');
    }
    if ($zip->numFiles > UPDATE_MAX_FILES) {
        $zip->close();
        throw new RuntimeException('Paczka zawiera zbyt wiele plików.');
    }
    $files = [];
    $total = 0;
    try {
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $st = $zip->statIndex($i);
            $name = (string)$st['name'];
            if (substr($name, -1) === '/') {
                continue;
            }
            // Zip Slip: żadnych "..", ścieżek bezwzględnych, odwrotnych ukośników
            if (!backup_safe_rel($name)) {
                throw new RuntimeException('Paczka zawiera niebezpieczną ścieżkę: ' . $name);
            }
            $total += (int)$st['size'];
            if ($total > UPDATE_MAX_UNPACKED) {
                throw new RuntimeException('Paczka po rozpakowaniu jest zbyt duża.');
            }
            $path = $dest . '/' . $name;
            if (!is_dir(dirname($path)) && !@mkdir(dirname($path), 0750, true)) {
                throw new RuntimeException('Nie można utworzyć katalogu dla ' . $name);
            }
            $in = $zip->getStream($name);
            $out = $in ? @fopen($path, 'wb') : false;
            if (!$in || !$out) {
                throw new RuntimeException('Nie można rozpakować ' . $name);
            }
            stream_copy_to_stream($in, $out, (int)$st['size'] + 1);
            fclose($in);
            fclose($out);
            $files[] = $name;
        }
    } finally {
        $zip->close();
    }

    foreach (['VERSION', 'index.php', 'release-files.json', 'requirements.json'] as $required) {
        if (!is_file($dest . '/' . $required)) {
            throw new RuntimeException('W paczce brakuje pliku ' . $required . '.');
        }
    }
    if (trim((string)file_get_contents($dest . '/VERSION')) !== $s['to']) {
        throw new RuntimeException('Wersja w paczce nie zgadza się z wersją wydania.');
    }
    // wymagania w paczce (objęte podpisem przez SHA-256) muszą być takie same jak w manifeście, na którym podjęto decyzję
    $zipReq = json_decode((string)file_get_contents($dest . '/requirements.json'), true);
    if ($zipReq !== $s['manifest']['requirements']) {
        throw new RuntimeException('Wymagania w paczce różnią się od zapowiedzianych w manifeście.');
    }
    // kontrola składni PHP przed podmianą czegokolwiek (łapie też użycie składni nowszej niż PHP serwera)
    foreach ($files as $f) {
        if (substr($f, -4) === '.php') {
            try {
                token_get_all((string)file_get_contents($dest . '/' . $f), TOKEN_PARSE);
            } catch (ParseError $e) {
                throw new RuntimeException('Błąd składni w ' . $f . ' (linia ' . $e->getLine() . '): ' . $e->getMessage());
            }
        }
    }
    $s['new_files'] = $files;
    return 'Rozpakowano ' . count($files) . ' plików, składnia PHP jest poprawna.';
}

function update_step_backup(mysqli $conn, array &$s): string
{
    if (!licence_allows_updates($conn)) {
        throw new RuntimeException('Licencja nie jest już ważna.');
    }
    $m = backup_create($conn, (string)$s['user'], 'pre-update ' . $s['from'] . ' -> ' . $s['to']);
    $s['backup_id'] = $m['id'];
    if (!maintenance_set(true)) {
        throw new RuntimeException('Nie można włączyć trybu serwisowego (brak zapisu w sys-backend/).');
    }
    return 'Kopia ' . $m['id'] . ' utworzona, włączono tryb serwisowy.';
}

function update_step_apply(array &$s): string
{
    $root = backup_app_root();
    $src = update_work_dir($s) . '/new';
    $files = (array)$s['new_files'];
    $new = array_flip($files);

    // lista plików poprzedniej wersji - do usunięcia tych, których w nowej już nie ma (czytana przed nadpisaniem)
    $old = json_decode((string)@file_get_contents($root . '/release-files.json'), true);
    $toDelete = [];
    if (is_array($old)) {
        foreach ($old as $rel) {
            if (is_string($rel) && backup_safe_rel($rel) && !isset($new[$rel]) && !update_is_protected($rel)) {
                $toDelete[] = $rel;
            }
        }
    }

    $copied = 0;
    foreach ($files as $rel) {
        if (update_is_protected($rel)) {
            continue;
        }
        $dst = $root . '/' . $rel;
        if (!is_dir(dirname($dst)) && !@mkdir(dirname($dst), 0755, true)) {
            throw new RuntimeException('Nie można utworzyć katalogu dla ' . $rel);
        }
        $tmp = $dst . '.mclnew';
        if (!@copy($src . '/' . $rel, $tmp) || !@rename($tmp, $dst)) {
            @unlink($tmp);
            throw new RuntimeException('Nie można zapisać pliku ' . $rel);
        }
        $copied++;
    }
    $deleted = 0;
    foreach ($toDelete as $rel) {
        if (is_file($root . '/' . $rel) && @unlink($root . '/' . $rel)) {
            $deleted++;
        }
    }
    if (function_exists('opcache_reset')) {
        @opcache_reset();
    }
    return 'Podmieniono ' . $copied . ' plików, usunięto ' . $deleted . ' nieużywanych.';
}

function update_step_migrate(mysqli $conn, array &$s): string
{
    // od tego momentu przy błędzie trzeba odtworzyć też bazę
    $s['db_touched'] = true;
    update_state_save($s);

    $r = migrator_run($conn, (string)$s['user']);
    if ($r['error'] !== null) {
        throw new RuntimeException(($r['failed'] ? 'Migracja ' . $r['failed'] . ': ' : '') . $r['error']);
    }
    return $r['done'] ? 'Wykonano migracji: ' . count($r['done']) . '.' : 'Brak nowych migracji.';
}

function update_step_verify(mysqli $conn, array &$s): string
{
    if (update_installed_version() !== $s['to']) {
        throw new RuntimeException('Po podmianie plików wersja nie zgadza się z oczekiwaną.');
    }
    if (!migrator_is_current($conn)) {
        throw new RuntimeException('Po aktualizacji w bazie zostały niewykonane migracje.');
    }
    foreach (['users', 'calendar_slots', 'language', 'app_meta', 'schema_migrations'] as $table) {
        if (!mig_table_exists($conn, $table)) {
            throw new RuntimeException('W bazie brakuje tabeli ' . $table . '.');
        }
    }
    $root = backup_app_root();
    foreach ((array)$s['new_files'] as $rel) {
        if (!update_is_protected($rel) && !is_file($root . '/' . $rel)) {
            throw new RuntimeException('Po aktualizacji brakuje pliku ' . $rel . '.');
        }
    }
    return 'Wersja ' . $s['to'] . ', baza aktualna, pliki na miejscu.';
}

function update_step_finish(mysqli $conn, array &$s): string
{
    try {
        app_meta_set($conn, 'update_cache', '');
    } catch (Throwable $e) {
        // nieistotne
    }
    audit_log($conn, (string)$s['user'], 'aktualizacja', 'zakończono ' . $s['from'] . ' -> ' . $s['to'] . ' (kopia ' . $s['backup_id'] . ')');
    maintenance_set(false);
    return 'Zaktualizowano do wersji ' . $s['to'] . '.';
}

/* ------------------------------------------------------------------ przebieg i rollback */

/**
 * Wycofuje aktualizację z migawki wykonanej przed jej startem: pliki zawsze, bazę gdy ruszyły migracje.
 * Po awarii w kroku apply część plików jest nowa, a część stara - przywracamy wszystkie pliki z kopii
 * i kasujemy te, które dodała aktualizacja.
 */
function update_rollback(mysqli $conn, array &$s, string $reason): void
{
    $problems = [];
    if (!empty($s['backup_id'])) {
        try {
            backup_restore_files($s['backup_id'], 'update_is_protected', (array)$s['new_files']);
        } catch (Throwable $e) {
            $problems[] = 'pliki: ' . $e->getMessage();
        }
        if (!empty($s['db_touched'])) {
            try {
                backup_restore_database($conn, $s['backup_id']);
            } catch (Throwable $e) {
                $problems[] = 'baza: ' . $e->getMessage();
            }
        }
    }
    if (function_exists('opcache_reset')) {
        @opcache_reset();
    }
    $s['status'] = $problems ? 'failed_rollback' : 'rolled_back';
    $s['error'] = $reason . ($problems ? ' | Wycofanie nie powiodło się: ' . implode('; ', $problems) . ' - przywróć kopię ' . $s['backup_id'] . ' ręcznie.' : '');
    if (!$problems) {
        maintenance_set(false);   // przy nieudanym wycofaniu zostawiamy tryb serwisowy, żeby nikt nie pracował na uszkodzonej aplikacji
        update_cleanup_work($s);
    }
    update_state_save($s);
    try {
        audit_log($conn, (string)$s['user'], 'aktualizacja', ($problems ? 'wycofanie NIEUDANE: ' : 'wycofano: ') . $reason);
    } catch (Throwable $e) {
        // baza mogła zostać właśnie przywrócona lub niedostępna
    }
}

/**
 * Wykonuje bieżący krok. Zwraca ['ok' => bool, 'step', 'label', 'message', 'done', 'rolled_back', 'error'].
 * Błąd przed krokiem "backup" kończy się porządkami, w kolejnych - automatycznym wycofaniem.
 */
function update_run_step(mysqli $conn): array
{
    @set_time_limit(0);
    ignore_user_abort(true);

    $s = update_state_load();
    if (!$s || ($s['status'] ?? '') !== 'running') {
        return ['ok' => false, 'error' => 'Brak aktualizacji w toku.'];
    }
    $names = array_keys(UPDATE_STEPS);
    $idx = (int)$s['step'];
    $step = $names[$idx] ?? null;
    if ($step === null) {
        return ['ok' => false, 'error' => 'Nieprawidłowy stan aktualizacji.'];
    }
    if ($idx >= 2) {
        maintenance_set(true);  // odświeża znacznik czasu - tryb serwisowy nie może wygasnąć w trakcie
    }

    try {
        switch ($step) {
            case 'download':
                $msg = update_step_download($s);
                break;
            case 'extract':
                $msg = update_step_extract($s);
                break;
            case 'backup':
                $msg = update_step_backup($conn, $s);
                break;
            case 'apply':
                $msg = update_step_apply($s);
                break;
            case 'migrate':
                $msg = update_step_migrate($conn, $s);
                break;
            case 'verify':
                $msg = update_step_verify($conn, $s);
                break;
            default:
                $msg = update_step_finish($conn, $s);
        }
    } catch (Throwable $e) {
        $reason = 'Krok „' . UPDATE_STEPS[$step] . '”: ' . $e->getMessage();
        error_log('update: ' . $reason);
        if (empty($s['backup_id'])) {
            // nic jeszcze nie zmieniono w aplikacji
            $s['status'] = 'failed';
            $s['error'] = $reason;
            update_cleanup_work($s);
            update_state_save($s);
            maintenance_set(false);
            return ['ok' => false, 'step' => $step, 'error' => $reason, 'rolled_back' => false];
        }
        update_rollback($conn, $s, $reason);
        return ['ok' => false, 'step' => $step, 'error' => $s['error'], 'rolled_back' => $s['status'] === 'rolled_back'];
    }

    $s['step'] = $idx + 1;
    $done = $s['step'] >= count($names);
    if ($done) {
        $s['status'] = 'done';
        update_cleanup_work($s);
    }
    update_state_save($s);
    return ['ok' => true, 'step' => $step, 'label' => UPDATE_STEPS[$step], 'message' => $msg, 'done' => $done,
        'step_index' => $idx + 1, 'steps_total' => count($names)];
}

/** Ręczne wycofanie przerwanej aktualizacji (np. po timeoucie w środku kroku). */
function update_manual_rollback(mysqli $conn, string $user): array
{
    $s = update_state_load();
    if (!$s || !in_array($s['status'] ?? '', ['running', 'failed_rollback'], true)) {
        return ['ok' => false, 'error' => 'Brak aktualizacji do wycofania.'];
    }
    $s['user'] = $user;
    if (empty($s['backup_id'])) {
        $s['status'] = 'failed';
        $s['error'] = 'Przerwano przed wykonaniem kopii - aplikacja nie była zmieniana.';
        update_cleanup_work($s);
        update_state_save($s);
        maintenance_set(false);
        return ['ok' => true, 'message' => $s['error']];
    }
    $s['db_touched'] = $s['db_touched'] || (int)$s['step'] >= 4;  // krok migrate (index 4) mógł ruszyć bazę
    update_rollback($conn, $s, 'Wycofanie ręczne');
    return ['ok' => $s['status'] === 'rolled_back', 'message' => $s['error'], 'error' => $s['status'] === 'rolled_back' ? null : $s['error']];
}
