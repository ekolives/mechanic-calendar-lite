<?php
/**
 * Migracje bazy danych.
 *
 * - Każda migracja to plik migrations/NNNN_nazwa.php zwracający tablicę ['description' => string, 'up' => callable(mysqli)].
 * - Wykonane migracje zapisują się w tabeli schema_migrations; uruchamiane są po kolei, każda najwyżej raz.
 * - Migracje są pisane w PHP (nie w czystym SQL) i sprawdzają stan bazy przez information_schema,
 *   więc działają zarówno na MySQL, jak i MariaDB (bez składni typu ADD COLUMN IF NOT EXISTS).
 * - Każda migracja musi być idempotentna: bazy utworzone przed wprowadzeniem migratora mają już część zmian.
 * - Zmiany tylko "w przód" i addytywne. Nie piszemy migracji "w dół" - od cofania jest kopia zapasowa.
 *
 * Dołączać po db_connect.php.
 */

const MIGRATIONS_DIR = __DIR__ . '/../migrations';
const MIGRATIONS_LOCK = 'mcl_migrate';

/** Wykonuje zapytanie i zawsze zgłasza wyjątek przy błędzie (niezależnie od ustawień mysqli_report). */
function mig_exec(mysqli $conn, string $sql): void
{
    try {
        $ok = $conn->query($sql);
    } catch (mysqli_sql_exception $e) {
        throw new RuntimeException($e->getMessage(), 0, $e);
    }
    if ($ok === false) {
        throw new RuntimeException($conn->error);
    }
}

/** Czy tabela istnieje w bieżącej bazie. */
function mig_table_exists(mysqli $conn, string $table): bool
{
    $stmt = $conn->prepare('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? LIMIT 1');
    $stmt->bind_param('s', $table);
    $stmt->execute();
    $stmt->store_result();
    $found = $stmt->num_rows > 0;
    $stmt->close();
    return $found;
}

/** Czy tabela ma kolumnę. */
function mig_column_exists(mysqli $conn, string $table, string $column): bool
{
    $stmt = $conn->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 1');
    $stmt->bind_param('ss', $table, $column);
    $stmt->execute();
    $stmt->store_result();
    $found = $stmt->num_rows > 0;
    $stmt->close();
    return $found;
}

/** Dodaje kolumnę, jeśli jej jeszcze nie ma. $definition np. "varchar(20) DEFAULT NULL". Nazwy pochodzą z kodu migracji, nie od użytkownika. */
function mig_add_column(mysqli $conn, string $table, string $column, string $definition): void
{
    if (!mig_column_exists($conn, $table, $column)) {
        mig_exec($conn, "ALTER TABLE `$table` ADD `$column` $definition");
    }
}

/** Lista migracji z dysku: id (nazwa pliku bez .php) => ścieżka, posortowana rosnąco. */
function migrator_available(): array
{
    $files = glob(MIGRATIONS_DIR . '/[0-9][0-9][0-9][0-9]_*.php') ?: [];
    sort($files, SORT_STRING);
    $out = [];
    foreach ($files as $file) {
        $out[basename($file, '.php')] = $file;
    }
    return $out;
}

/** Id wykonanych migracji (pusta lista, gdy tabela schema_migrations jeszcze nie istnieje). */
function migrator_applied(mysqli $conn): array
{
    if (!mig_table_exists($conn, 'schema_migrations')) {
        return [];
    }
    $ids = [];
    $res = $conn->query('SELECT id FROM schema_migrations');
    if ($res) {
        while ($row = $res->fetch_row()) {
            $ids[] = $row[0];
        }
        $res->free();
    }
    return $ids;
}

/** Migracje, których jeszcze nie wykonano: id => ścieżka. */
function migrator_pending(mysqli $conn): array
{
    return array_diff_key(migrator_available(), array_flip(migrator_applied($conn)));
}

function migrator_is_current(mysqli $conn): bool
{
    return migrator_pending($conn) === [];
}

/**
 * Wykonuje wszystkie brakujące migracje po kolei. Zatrzymuje się na pierwszym błędzie.
 * Zwraca ['done' => [id => opis], 'error' => ?string, 'failed' => ?string].
 */
function migrator_run(mysqli $conn, string $user): array
{
    $result = ['done' => [], 'error' => null, 'failed' => null];

    // blokada na czas migracji - dwóch administratorów naraz nie uruchomi tych samych zmian
    $lockStmt = $conn->prepare('SELECT GET_LOCK(?, 0)');
    $lockName = MIGRATIONS_LOCK;
    $lockStmt->bind_param('s', $lockName);
    $lockStmt->execute();
    $lockStmt->bind_result($got);
    $lockStmt->fetch();
    $lockStmt->close();
    if ((int)$got !== 1) {
        $result['error'] = 'Migracje są właśnie uruchomione przez kogoś innego. Spróbuj za chwilę.';
        return $result;
    }

    try {
        mig_exec($conn, "CREATE TABLE IF NOT EXISTS `schema_migrations` (
            `id` varchar(100) NOT NULL,
            `applied_at` datetime NOT NULL DEFAULT current_timestamp(),
            `applied_by` varchar(255) NOT NULL DEFAULT '',
            PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

        // lista po uzyskaniu blokady, żeby nie powtórzyć migracji wykonanej chwilę wcześniej przez inną sesję
        foreach (migrator_pending($conn) as $id => $file) {
            try {
                $migration = require $file;
                if (!is_array($migration) || !isset($migration['up']) || !is_callable($migration['up'])) {
                    throw new RuntimeException('Plik migracji nie zwraca poprawnej definicji.');
                }
                $migration['up']($conn);

                $stmt = $conn->prepare('INSERT INTO schema_migrations (id, applied_by) VALUES (?, ?)');
                $stmt->bind_param('ss', $id, $user);
                $stmt->execute();
                $stmt->close();
                $result['done'][$id] = (string)($migration['description'] ?? '');
            } catch (Throwable $e) {
                $result['failed'] = $id;
                $result['error'] = $e->getMessage();
                break;
            }
        }
    } catch (Throwable $e) {
        $result['error'] = $e->getMessage();
    } finally {
        $relStmt = $conn->prepare('SELECT RELEASE_LOCK(?)');
        $relStmt->bind_param('s', $lockName);
        $relStmt->execute();
        $relStmt->close();
    }

    return $result;
}

/**
 * Bramka dla stron zależnych od aktualnego schematu: przy brakujących migracjach pokazuje komunikat
 * z linkiem do ekranu migracji zamiast błędu SQL. $linkPrefix - ścieżka do katalogu głównego aplikacji.
 */
function migrator_gate(mysqli $conn, string $linkPrefix = '../'): void
{
    $pending = migrator_pending($conn);
    if (!$pending) {
        return;
    }
    $url = htmlspecialchars($linkPrefix . 'settings/migrate.php', ENT_QUOTES, 'UTF-8');
    http_response_code(503);
    echo '<!DOCTYPE html><html lang="pl"><head><meta charset="utf-8"><title>Wymagana aktualizacja bazy</title></head><body>'
        . '<h2>Wymagana aktualizacja bazy danych</h2>'
        . '<p>Do wykonania: ' . count($pending) . ' migracji. Uruchom je jako administrator: <a href="' . $url . '">Aktualizacja bazy</a>.</p>'
        . '</body></html>';
    exit;
}
