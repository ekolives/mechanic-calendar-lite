<?php
/**
 * Wspólne funkcje modułu dokumentów (wycena / wykonane prace).
 * Dołączać po db_connect.php.
 */

const DOC_TYPE_QUOTE = 1;      // wycena
const DOC_TYPE_WORK_DONE = 2;  // wykonane prace
const DOC_DEFAULT_VALIDITY_DAYS = 14;
const DOC_DEFAULT_VAT = 23;
const DOC_VAT_RATES = [23, 8, 5, 0];

/** Polecenia CREATE TABLE modułu (te same co w install/structure.sql). */
function documents_schema_sql(): array
{
    return [
        "CREATE TABLE IF NOT EXISTS `documents` (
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
          `email` varchar(255) NOT NULL DEFAULT '',
          `nip` varchar(20) NOT NULL DEFAULT '',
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
          PRIMARY KEY (`document_id`),
          UNIQUE KEY `number` (`number`),
          KEY `vin_norm` (`vin_norm`),
          KEY `plate_norm` (`plate_norm`),
          KEY `phone` (`phone`),
          KEY `doc_date` (`doc_date`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

        "CREATE TABLE IF NOT EXISTS `document_items` (
          `item_id` int(11) NOT NULL AUTO_INCREMENT,
          `document_id` int(11) NOT NULL,
          `kind` varchar(5) NOT NULL DEFAULT 'labor',
          `description` varchar(255) NOT NULL,
          `qty` decimal(10,2) NOT NULL DEFAULT 1.00,
          `unit_net` decimal(12,2) NOT NULL DEFAULT 0.00,
          `vat_rate` decimal(5,2) NOT NULL DEFAULT 23.00,
          `line_net` decimal(12,2) NOT NULL DEFAULT 0.00,
          `line_gross` decimal(12,2) NOT NULL DEFAULT 0.00,
          `sort` int(11) NOT NULL DEFAULT 0,
          PRIMARY KEY (`item_id`),
          KEY `document_id` (`document_id`),
          CONSTRAINT `document_items_doc` FOREIGN KEY (`document_id`) REFERENCES `documents` (`document_id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

        "CREATE TABLE IF NOT EXISTS `item_suggestions` (
          `suggestion_id` int(11) NOT NULL AUTO_INCREMENT,
          `description` varchar(255) NOT NULL,
          `kind` varchar(5) NOT NULL DEFAULT 'labor',
          `last_net` decimal(12,2) NOT NULL DEFAULT 0.00,
          `last_vat` decimal(5,2) NOT NULL DEFAULT 23.00,
          `use_count` int(11) NOT NULL DEFAULT 1,
          `last_used` datetime NOT NULL DEFAULT current_timestamp(),
          PRIMARY KEY (`suggestion_id`),
          UNIQUE KEY `description` (`description`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

        "CREATE TABLE IF NOT EXISTS `document_settings` (
          `name` varchar(50) NOT NULL,
          `value` mediumtext DEFAULT NULL,
          PRIMARY KEY (`name`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
    ];
}

/** Czy tabela ma kolumnę. */
function doc_column_exists(mysqli $conn, string $table, string $column): bool
{
    $res = $conn->query('SHOW COLUMNS FROM `' . str_replace('`', '', $table) . "` LIKE '" . $conn->real_escape_string($column) . "'");
    $ok = $res && $res->num_rows > 0;
    if ($res) {
        $res->free();
    }
    return $ok;
}

/**
 * Migracja ze starego układu (jedna cena + tryb brutto/netto) do układu netto + VAT + brutto.
 * Idempotentna - uruchamia się tylko, gdy brakuje kolumny vat_rate.
 */
function documents_migrate(mysqli $conn): void
{
    if (doc_column_exists($conn, 'document_items', 'vat_rate')) {
        return;
    }
    $rate = DOC_DEFAULT_VAT;
    // stare dokumenty "brutto": cena pozycji była brutto, więc przeliczamy ją na netto
    if (doc_column_exists($conn, 'documents', 'price_mode')) {
        $conn->query("UPDATE document_items i JOIN documents d ON d.document_id = i.document_id
                      SET i.unit_price = ROUND(i.unit_price / (1 + $rate / 100), 2) WHERE d.price_mode = 'gross'");
    }
    $conn->query("ALTER TABLE document_items CHANGE `unit_price` `unit_net` decimal(12,2) NOT NULL DEFAULT 0.00,
        ADD `vat_rate` decimal(5,2) NOT NULL DEFAULT 23.00 AFTER `unit_net`,
        ADD `line_net` decimal(12,2) NOT NULL DEFAULT 0.00 AFTER `vat_rate`,
        ADD `line_gross` decimal(12,2) NOT NULL DEFAULT 0.00 AFTER `line_net`");
    $conn->query("UPDATE document_items SET line_net = ROUND(qty * unit_net, 2), line_gross = ROUND(ROUND(qty * unit_net, 2) * (1 + vat_rate / 100), 2)");

    if (!doc_column_exists($conn, 'documents', 'total_net')) {
        $conn->query("ALTER TABLE documents ADD `total_net` decimal(12,2) NOT NULL DEFAULT 0.00 AFTER `notes`");
    }
    if (doc_column_exists($conn, 'documents', 'price_mode')) {
        $conn->query("ALTER TABLE documents DROP COLUMN `price_mode`");
    }
    $conn->query("UPDATE documents d SET
        d.total_net = COALESCE((SELECT SUM(line_net) FROM document_items WHERE document_id = d.document_id), 0),
        d.total = COALESCE((SELECT SUM(line_gross) FROM document_items WHERE document_id = d.document_id), 0)");

    if (doc_column_exists($conn, 'item_suggestions', 'last_price')) {
        $conn->query("ALTER TABLE item_suggestions CHANGE `last_price` `last_net` decimal(12,2) NOT NULL DEFAULT 0.00,
            ADD `last_vat` decimal(5,2) NOT NULL DEFAULT 23.00 AFTER `last_net`");
        // stara cena podpowiedzi mogła być brutto - bierzemy ostatnią cenę netto z pozycji dokumentów
        $conn->query("UPDATE item_suggestions s SET s.last_net = COALESCE(
            (SELECT i.unit_net FROM document_items i WHERE i.description = s.description ORDER BY i.item_id DESC LIMIT 1), s.last_net)");
    }
}

/** Tworzy brakujące tabele i uruchamia migrację (dla instalacji sprzed dodania modułu). Tania, idempotentna. */
function documents_ensure_schema(mysqli $conn): void
{
    $res = $conn->query("SHOW TABLES LIKE 'document_settings'");
    $exists = $res && $res->num_rows > 0;
    if ($res) {
        $res->free();
    }
    if (!$exists) {
        foreach (documents_schema_sql() as $sql) {
            $conn->query($sql);
        }
        return;
    }
    documents_migrate($conn);
}

/** Kwoty pozycji: netto = ilość * cena netto, brutto = netto + VAT (zaokrąglone do groszy). */
function doc_line_amounts(float $qty, float $unitNet, float $vatRate): array
{
    $net = round($qty * $unitNet, 2);
    return [$net, round($net * (1 + $vatRate / 100), 2)];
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
