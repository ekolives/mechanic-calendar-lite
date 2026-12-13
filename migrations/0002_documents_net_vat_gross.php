<?php
/**
 * 0002: migracja ze starego układu dokumentów (jedna cena + tryb brutto/netto) do układu netto + VAT + brutto.
 * Dotyczy tylko baz z wczesnej wersji deweloperskiej modułu; na pozostałych nic nie robi.
 * Idempotentna - uruchamia się tylko, gdy w document_items brakuje kolumny vat_rate.
 */
return [
    'description' => 'Dokumenty: układ netto + VAT + brutto',
    'up' => static function (mysqli $conn): void {
        if (mig_column_exists($conn, 'document_items', 'vat_rate')) {
            return;
        }
        $rate = 23; // dawna stawka domyślna (DOC_DEFAULT_VAT)

        // stare dokumenty "brutto": cena pozycji była brutto, więc przeliczamy ją na netto
        if (mig_column_exists($conn, 'documents', 'price_mode')) {
            mig_exec($conn, "UPDATE document_items i JOIN documents d ON d.document_id = i.document_id
                SET i.unit_price = ROUND(i.unit_price / (1 + $rate / 100), 2) WHERE d.price_mode = 'gross'");
        }
        mig_exec($conn, "ALTER TABLE document_items CHANGE `unit_price` `unit_net` decimal(12,2) NOT NULL DEFAULT 0.00,
            ADD `vat_rate` decimal(5,2) NOT NULL DEFAULT 23.00 AFTER `unit_net`,
            ADD `line_net` decimal(12,2) NOT NULL DEFAULT 0.00 AFTER `vat_rate`,
            ADD `line_gross` decimal(12,2) NOT NULL DEFAULT 0.00 AFTER `line_net`");
        mig_exec($conn, "UPDATE document_items SET line_net = ROUND(qty * unit_net, 2),
            line_gross = ROUND(ROUND(qty * unit_net, 2) * (1 + vat_rate / 100), 2)");

        mig_add_column($conn, 'documents', 'total_net', 'decimal(12,2) NOT NULL DEFAULT 0.00 AFTER `notes`');
        if (mig_column_exists($conn, 'documents', 'price_mode')) {
            mig_exec($conn, 'ALTER TABLE documents DROP COLUMN `price_mode`');
        }
        mig_exec($conn, "UPDATE documents d SET
            d.total_net = COALESCE((SELECT SUM(line_net) FROM document_items WHERE document_id = d.document_id), 0),
            d.total = COALESCE((SELECT SUM(line_gross) FROM document_items WHERE document_id = d.document_id), 0)");

        if (mig_column_exists($conn, 'item_suggestions', 'last_price')) {
            mig_exec($conn, "ALTER TABLE item_suggestions CHANGE `last_price` `last_net` decimal(12,2) NOT NULL DEFAULT 0.00,
                ADD `last_vat` decimal(5,2) NOT NULL DEFAULT 23.00 AFTER `last_net`");
            // stara cena podpowiedzi mogła być brutto - bierzemy ostatnią cenę netto z pozycji dokumentów
            mig_exec($conn, "UPDATE item_suggestions s SET s.last_net = COALESCE(
                (SELECT i.unit_net FROM document_items i WHERE i.description = s.description ORDER BY i.item_id DESC LIMIT 1), s.last_net)");
        }
    },
];
