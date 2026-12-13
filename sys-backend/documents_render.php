<?php
/**
 * Renderowanie dokumentu (wycena / wykonane prace) do HTML z szablonu documents/templates/print.html.
 * Używane przez wydruk (documents/print.php) i wysyłkę e-mailem (documents/backend/send_email.php),
 * dzięki czemu mail wygląda tak samo jak wydruk.
 */

/**
 * @param bool $forEmail true: bez przycisku "Drukuj" i bez logo (klienci pocztowi blokują obrazy data:, a nazwa firmy jest w nagłówku)
 * @return string|null HTML dokumentu albo null, gdy dokument nie istnieje
 */
function doc_render_html(mysqli $conn, int $id, bool $forEmail = false): ?string
{
    $stmt = $conn->prepare('SELECT * FROM documents WHERE document_id = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $doc = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$doc) {
        return null;
    }
    $stmt = $conn->prepare('SELECT kind, description, unit, qty, unit_net, unit_gross, vat_rate, discount_pct, line_net, line_gross FROM document_items WHERE document_id = ? ORDER BY sort, item_id');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $s = doc_settings($conn);
    $e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $fmtQty = static fn($q): string => rtrim(rtrim(number_format((float)$q, 2, ',', ''), '0'), ',');
    $isQuote = (int)$doc['doc_type'] === DOC_TYPE_QUOTE;

    $sourceLine = '';
    if (!empty($doc['source_document_id'])) {
        $stmt = $conn->prepare('SELECT `number` FROM documents WHERE document_id = ?');
        $sid = (int)$doc['source_document_id'];
        $stmt->bind_param('i', $sid);
        $stmt->execute();
        $srcNumber = $stmt->get_result()->fetch_assoc()['number'] ?? '';
        $stmt->close();
        if ($srcNumber !== '') {
            $sourceLine = ' &middot; Na podstawie wyceny: ' . $e($srcNumber);
        }
    }

    $docDisc = (float)$doc['discount_pct'];
    $isGross = ($doc['price_mode'] ?? 'net') === 'gross';
    $rows = '';
    foreach ($items as $i => $it) {
        $rows .= '<tr><td>' . ($i + 1) . '</td><td>' . $e($it['description']) . '</td>'
            . '<td>' . ($it['kind'] === 'part' ? 'Towar' : 'Usługa') . '</td>'
            . '<td class="r">' . $e($fmtQty($it['qty']) . ' ' . $it['unit']) . '</td><td class="r">' . $e(doc_money($isGross ? $it['unit_gross'] : $it['unit_net'])) . '</td>'
            . '<td class="r">' . ((float)$it['discount_pct'] > 0 ? $e($fmtQty($it['discount_pct'])) . '%' : '&ndash;') . '</td>'
            . '<td class="r">' . $e($fmtQty($it['vat_rate'])) . '%</td><td class="r">' . $e(doc_money($it['line_gross'])) . '</td></tr>';
    }

    $logo = '';
    if (!$forEmail && !empty($s['logo_data']) && preg_match('#^data:image/(png|jpeg|gif|webp);base64,[A-Za-z0-9+/=]+$#', $s['logo_data'])) {
        $logo = '<img src="' . $e($s['logo_data']) . '" alt="">';
    }

    $vals = [
        'price_header' => $isGross ? 'Cena brutto' : 'Cena netto',
        'doc_title' => $e(doc_type_label((int)$doc['doc_type'])),
        'number' => $e($doc['number']),
        'doc_date' => $e($doc['doc_date']),
        'valid_line' => ($isQuote && $doc['valid_until']) ? ' &middot; Wycena ważna do: ' . $e($doc['valid_until']) : '',
        'source_line' => $sourceLine,
        'discount_line' => $docDisc > 0 ? 'Rabat na cały dokument: ' . $e($fmtQty($docDisc)) . '%<br>' : '',
        'total_net' => $e(doc_money($doc['total_net'])),
        'total_vat' => $e(doc_money((float)$doc['total'] - (float)$doc['total_net'])),
        'total' => $e(doc_money($doc['total'])),
        'customer_name' => $e($doc['customer_name']),
        'phone' => $e($doc['phone']),
        'email' => $e($doc['email']),
        'nip' => $e($doc['nip']),
        'address' => $e($doc['address'] ?? ''),
        'vin' => $e($doc['vin']),
        'plate' => $e($doc['plate']),
        'make_model' => $e($doc['make_model']),
        'odometer' => $e($doc['odometer']),
        'notes' => nl2br($e($doc['notes'])),
        'items' => $rows,
        'company_logo' => $logo,
        'company_name' => $e($s['company_name'] ?? ''),
        'company_address' => $e($s['company_address'] ?? ''),
        'company_nip' => $e($s['company_nip'] ?? ''),
        'company_phone' => $e($s['company_phone'] ?? ''),
        'company_email' => $e($s['company_email'] ?? ''),
        'rodo_clause' => (($s['print_rodo'] ?? '1') === '1')
            ? '<div class="rodo">' . $e(doc_rodo_short($s)) . ' <a href="' . $e(doc_privacy_url()) . '">' . $e(doc_privacy_url()) . '</a></div>' : '',
        'company_footer' => nl2br($e($s['company_footer'] ?? '')),
    ];
    $map = [];
    foreach ($vals as $k => $v) {
        $map['{{' . $k . '}}'] = $v;
    }
    $tpl = file_get_contents(__DIR__ . '/../documents/templates/print.html');
    $html = strtr($tpl, $map);
    if ($forEmail) {
        $html = preg_replace('#<div class="noprint">.*?</div>#s', '', $html) ?? $html;
    }
    return $html;
}
