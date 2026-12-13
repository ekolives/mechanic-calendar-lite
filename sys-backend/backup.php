<?php
/**
 * Kopie zapasowe (migawki): baza danych + pliki aplikacji w jednym archiwum ZIP.
 *
 * Migawka to katalog <id>/ zawierający:
 *   backup.zip     - database.sql, manifest.json oraz files/... (pliki aplikacji)
 *   manifest.json  - metadane (wersja, schemat, installation_id, rozmiar, suma SHA-256)
 * Lista kopii jest trzymana w plikach, a nie w bazie, żeby przywrócenie bazy nie kasowało informacji o kopiach.
 *
 * Zrzut bazy powstaje w PHP (SHOW CREATE TABLE + SELECT), bo mysqldump bywa niedostępny na współdzielonym hostingu.
 * Gdzie trzymamy: stała BACKUP_DIR (opcjonalnie w config.php), inaczej ../mcl-backups, a gdy nie da się tam pisać - ./backups.
 * Katalog dostaje .htaccess z blokadą, a każda kopia losową nazwę. Kopie zawierają config.php (hasła do bazy)
 * i skróty haseł użytkowników, więc nie wolno ich udostępniać publicznie.
 *
 * Dołączać po db_connect.php.
 */
require_once __DIR__ . '/migrator.php';

const BACKUP_KEEP = 3;                                 // ile ostatnich kopii zostaje (starsze są kasowane)
const BACKUP_ID_PATTERN = '/^\d{8}-\d{6}-[0-9a-f]{8}$/';
const BACKUP_EXCLUDE_DIRS = ['.git'];                  // pomijane w każdym miejscu drzewa
const BACKUP_EXCLUDE_ROOT_DIRS = ['tools'];            // pomijane tylko w katalogu głównym (klucze podpisu licencji!)
const BACKUP_ZIP_BATCH = 250;                          // co ile plików zamykamy ZIP (limit otwartych plików)

function backup_app_root(): string
{
    return str_replace('\\', '/', realpath(__DIR__ . '/..') ?: dirname(__DIR__));
}

/** Zapytanie, które zawsze zgłasza wyjątek przy błędzie. */
function backup_query(mysqli $conn, string $sql, int $mode = MYSQLI_STORE_RESULT): mysqli_result
{
    $res = $conn->query($sql, $mode);
    if (!$res instanceof mysqli_result) {
        throw new RuntimeException('Zapytanie do bazy nie powiodło się: ' . $conn->error);
    }
    return $res;
}

/** Katalog na kopie: pierwszy z kandydatów, który istnieje (lub da się utworzyć) i jest zapisywalny. */
function backup_root(): string
{
    if (defined('BACKUP_DIR')) {
        $candidates = [(string)BACKUP_DIR];
    } else {
        $candidates = [dirname(backup_app_root()) . '/mcl-backups', backup_app_root() . '/backups'];
    }
    foreach ($candidates as $dir) {
        if (!@is_dir($dir) && !@mkdir($dir, 0750, true)) {
            continue;
        }
        if (!@is_writable($dir)) {
            continue;
        }
        if (!is_file($dir . '/.htaccess')) {
            @file_put_contents($dir . '/.htaccess', "Require all denied\n");
        }
        if (!is_file($dir . '/index.html')) {
            @file_put_contents($dir . '/index.html', '');
        }
        return str_replace('\\', '/', rtrim($dir, '/\\'));
    }
    throw new RuntimeException('Nie znaleziono katalogu, do którego można zapisać kopie zapasowe.');
}

/** Usuwa katalog z zawartością. Wywoływać tylko dla ścieżek pod backup_root(). */
function backup_rrmdir(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $item) {
        $item->isDir() && !$item->isLink() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
    }
    @rmdir($dir);
}

/** Pliki aplikacji do kopii: [[ścieżka bezwzględna, względna], ...], suma bajtów, liczba pominiętych (nieczytelnych). */
function backup_collect_files(string $appRoot, string $skipDir): array
{
    $skipDir = rtrim(str_replace('\\', '/', $skipDir), '/');
    $dirIt = new RecursiveDirectoryIterator($appRoot, FilesystemIterator::SKIP_DOTS | FilesystemIterator::UNIX_PATHS);
    $filter = new RecursiveCallbackFilterIterator($dirIt, static function (SplFileInfo $cur) use ($appRoot, $skipDir): bool {
        if (!$cur->isDir() || $cur->isLink()) {
            return true;
        }
        $path = str_replace('\\', '/', $cur->getPathname());
        if ($path === $skipDir || in_array($cur->getFilename(), BACKUP_EXCLUDE_DIRS, true)) {
            return false;
        }
        foreach (BACKUP_EXCLUDE_ROOT_DIRS as $name) {
            if ($path === $appRoot . '/' . $name) {
                return false;
            }
        }
        return true;
    });

    $files = [];
    $bytes = 0;
    $skipped = 0;
    foreach (new RecursiveIteratorIterator($filter) as $file) {
        /** @var SplFileInfo $file */
        if ($file->isLink() || !$file->isFile()) {
            continue;
        }
        $abs = str_replace('\\', '/', $file->getPathname());
        if (!is_readable($abs)) {
            $skipped++;
            continue;
        }
        $files[] = [$abs, substr($abs, strlen($appRoot) + 1)];
        $bytes += (int)$file->getSize();
    }
    return [$files, $bytes, $skipped];
}

/** Zrzut bazy do pliku SQL (DROP + CREATE + INSERT-y wsadami). Zwraca [liczba tabel, liczba wierszy]. */
function backup_dump_database(mysqli $conn, string $file): array
{
    $fh = fopen($file, 'wb');
    if ($fh === false) {
        throw new RuntimeException('Nie można utworzyć pliku zrzutu bazy.');
    }
    $write = static function (string $s) use ($fh): void {
        if (fwrite($fh, $s) !== strlen($s)) {
            throw new RuntimeException('Błąd zapisu zrzutu bazy (brak miejsca na dysku?).');
        }
    };
    $q = static fn(string $name): string => '`' . str_replace('`', '``', $name) . '`';

    $oldTz = (string)backup_query($conn, 'SELECT @@session.time_zone')->fetch_row()[0];
    $tables = 0;
    $rows = 0;
    try {
        // strefa UTC, żeby kolumny TIMESTAMP wróciły z tą samą wartością niezależnie od strefy serwera
        $conn->query("SET time_zone = '+00:00'");

        $write("-- Mechanic Calendar Lite: zrzut bazy " . date('c') . "\n");
        $write("SET NAMES utf8mb4;\nSET time_zone = '+00:00';\nSET FOREIGN_KEY_CHECKS = 0;\nSET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\n\n");

        $res = backup_query($conn, "SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'");
        $names = [];
        while ($r = $res->fetch_row()) {
            $names[] = $r[0];
        }
        $res->free();

        foreach ($names as $table) {
            $tables++;
            $write('DROP TABLE IF EXISTS ' . $q($table) . ";\n");
            $create = backup_query($conn, 'SHOW CREATE TABLE ' . $q($table));
            $write($create->fetch_row()[1] . ";\n\n");
            $create->free();

            $data = backup_query($conn, 'SELECT * FROM ' . $q($table), MYSQLI_USE_RESULT);
            $cols = implode(', ', array_map(static fn($f) => $q($f->name), $data->fetch_fields()));
            $buf = [];
            $len = 0;
            $flush = static function () use (&$buf, &$len, $write, $q, $table, $cols): void {
                if ($buf) {
                    $write('INSERT INTO ' . $q($table) . " ($cols) VALUES\n" . implode(",\n", $buf) . ";\n");
                    $buf = [];
                    $len = 0;
                }
            };
            while ($r = $data->fetch_row()) {
                $vals = [];
                foreach ($r as $v) {
                    $vals[] = $v === null ? 'NULL' : "'" . $conn->real_escape_string($v) . "'";
                }
                $line = '(' . implode(',', $vals) . ')';
                $buf[] = $line;
                $len += strlen($line);
                $rows++;
                if (count($buf) >= 200 || $len >= 1048576) {
                    $flush();
                }
            }
            $data->free();
            $flush();
            $write("\n");
        }
        $write("SET FOREIGN_KEY_CHECKS = 1;\n");
    } finally {
        fclose($fh);
        $conn->query("SET time_zone = '" . $conn->real_escape_string($oldTz) . "'");
    }
    return [$tables, $rows];
}

/** Rozmiar danych i indeksów w bazie (bajty) - do oszacowania miejsca. */
function backup_db_bytes(mysqli $conn): int
{
    $res = backup_query($conn, 'SELECT COALESCE(SUM(DATA_LENGTH + INDEX_LENGTH), 0) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()');
    $n = (int)$res->fetch_row()[0];
    $res->free();
    return $n;
}

/** Tworzy migawkę. Zwraca jej manifest. Przy błędzie zgłasza wyjątek i sprząta po sobie. */
function backup_create(mysqli $conn, string $user, string $reason = 'manual'): array
{
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('Brak rozszerzenia zip w PHP - nie można utworzyć kopii.');
    }
    @set_time_limit(0);
    ignore_user_abort(true);

    $root = backup_root();
    $appRoot = backup_app_root();
    [$files, $appBytes, $skipped] = backup_collect_files($appRoot, realpath($root) ?: $root);
    $dbBytes = backup_db_bytes($conn);

    // wolne miejsce: ok. 3x (aplikacja + baza) - zrzut, archiwum i zapas
    $free = @disk_free_space($root);
    if ($free !== false && $free < 3 * ($appBytes + $dbBytes)) {
        throw new RuntimeException('Za mało wolnego miejsca na dysku (potrzeba ok. ' . round(3 * ($appBytes + $dbBytes) / 1048576) . ' MB, jest '
            . round($free / 1048576) . ' MB).');
    }

    $id = date('Ymd-His') . '-' . bin2hex(random_bytes(4));
    $work = $root . '/.tmp-' . $id;
    if (!@mkdir($work, 0750)) {
        throw new RuntimeException('Nie można utworzyć katalogu kopii.');
    }

    try {
        $sqlFile = $work . '/database.sql';
        [$tables, $rows] = backup_dump_database($conn, $sqlFile);

        $installationId = null;
        if (mig_table_exists($conn, 'app_meta')) {
            $r = backup_query($conn, "SELECT `value` FROM app_meta WHERE `name` = 'installation_id'");
            $row = $r->fetch_row();
            $installationId = $row ? (string)$row[0] : null;
            $r->free();
        }
        $manifest = [
            'id' => $id,
            'created_at' => date('c'),
            'created_by' => $user,
            'reason' => $reason,
            'app_version' => trim((string)@file_get_contents($appRoot . '/VERSION')),
            'installation_id' => $installationId,
            'applied_migrations' => migrator_applied($conn),
            'db_tables' => $tables,
            'db_rows' => $rows,
            'files_count' => count($files),
            'files_skipped' => $skipped,
            'breaking_schema' => false,
        ];

        $zipFile = $work . '/backup.zip';
        $zip = new ZipArchive();
        if ($zip->open($zipFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Nie można utworzyć archiwum ZIP.');
        }
        $zip->addFile($sqlFile, 'database.sql');
        $zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $n = 0;
        foreach ($files as [$abs, $rel]) {
            $zip->addFile($abs, 'files/' . $rel);
            // libzip trzyma otwarte pliki do zamknięcia archiwum - zamykamy co partię, żeby nie przekroczyć limitu
            if (++$n % BACKUP_ZIP_BATCH === 0) {
                if (!$zip->close() || $zip->open($zipFile) !== true) {
                    throw new RuntimeException('Błąd zapisu archiwum ZIP.');
                }
            }
        }
        if (!$zip->close()) {
            throw new RuntimeException('Błąd zapisu archiwum ZIP (brak miejsca na dysku?).');
        }
        @unlink($sqlFile);

        $manifest['zip_bytes'] = (int)filesize($zipFile);
        $manifest['zip_sha256'] = hash_file('sha256', $zipFile);
        if (file_put_contents($work . '/manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) === false) {
            throw new RuntimeException('Nie można zapisać manifestu kopii.');
        }
        if (!@rename($work, $root . '/' . $id)) {
            throw new RuntimeException('Nie można sfinalizować kopii.');
        }
    } catch (Throwable $e) {
        backup_rrmdir($work);
        throw $e;
    }

    backup_prune(BACKUP_KEEP);
    return $manifest;
}

/** Lista migawek (najnowsze pierwsze) - manifesty z dysku. */
function backup_list(): array
{
    $root = backup_root();
    $out = [];
    foreach (scandir($root) ?: [] as $name) {
        if (!preg_match(BACKUP_ID_PATTERN, $name) || !is_file($root . '/' . $name . '/manifest.json')) {
            continue;
        }
        $m = json_decode((string)@file_get_contents($root . '/' . $name . '/manifest.json'), true);
        if (is_array($m) && ($m['id'] ?? null) === $name) {
            $out[] = $m;
        }
    }
    usort($out, static fn($a, $b) => strcmp($b['id'], $a['id']));
    return $out;
}

/** Ścieżka do archiwum migawki albo null (id spoza wzorca, brak kopii). Chroni przed ../ w identyfikatorze. */
function backup_zip_path(string $id): ?string
{
    if (!preg_match(BACKUP_ID_PATTERN, $id)) {
        return null;
    }
    $zip = backup_root() . '/' . $id . '/backup.zip';
    return is_file($zip) ? $zip : null;
}

function backup_delete(string $id): bool
{
    if (!preg_match(BACKUP_ID_PATTERN, $id)) {
        return false;
    }
    $dir = backup_root() . '/' . $id;
    if (!is_dir($dir)) {
        return false;
    }
    backup_rrmdir($dir);
    return !is_dir($dir);
}

/** Zostawia $keep najnowszych migawek; kasuje też porzucone katalogi tymczasowe starsze niż doba. */
function backup_prune(int $keep): void
{
    $root = backup_root();
    foreach (array_slice(backup_list(), $keep) as $m) {
        backup_delete($m['id']);
    }
    foreach (scandir($root) ?: [] as $name) {
        if (strncmp($name, '.tmp-', 5) === 0 && is_dir($root . '/' . $name) && filemtime($root . '/' . $name) < time() - 86400) {
            backup_rrmdir($root . '/' . $name);
        }
    }
}
