<?php
/**
 * JSON dla autouzupełniania w formularzu dokumentu (tylko admin, GET).
 *   ?kind=items&q=abc      - podpowiedzi pozycji (prefiks, min. 3 znaki), z tabeli item_suggestions
 *   ?kind=customer&q=...   - dane klienta/auta z ostatnich dokumentów (po VIN / telefonie / nr rej.)
 */
require_once __DIR__ . '/../_bootstrap.php';
header('Content-Type: application/json; charset=utf-8');

$kind = (string)($_GET['kind'] ?? '');
$q = trim((string)($_GET['q'] ?? ''));
$out = [];

if ($kind === 'items') {
    if (mb_strlen($q, 'UTF-8') >= 3) {
        $like = addcslashes($q, '%_\\') . '%';
        $stmt = $conn->prepare('SELECT description, kind, last_net, last_vat, use_count FROM item_suggestions WHERE description LIKE ? ORDER BY use_count DESC, last_used DESC LIMIT 10');
        $stmt->bind_param('s', $like);
        $stmt->execute();
        $out = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    }
} elseif ($kind === 'customer') {
    $field = (string)($_GET['field'] ?? '');
    $cols = ['vin' => 'vin_norm', 'plate' => 'plate_norm', 'phone' => 'phone_norm'];
    if (isset($cols[$field]) && mb_strlen($q, 'UTF-8') >= 3) {
        $val = $field === 'phone' ? doc_normalize_phone($q) : doc_normalize($q);
        $like = addcslashes($val, '%_\\') . '%';
        $col = $cols[$field];
        $stmt = $conn->prepare("SELECT customer_name, phone, email, nip, address, vin, plate, make_model, odometer FROM documents WHERE $col LIKE ? ORDER BY document_id DESC LIMIT 30");
        $stmt->bind_param('s', $like);
        $stmt->execute();
        $seen = [];
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) {
            $key = doc_normalize($r['vin']) . '|' . doc_normalize($r['plate']) . '|' . doc_normalize_phone($r['phone']);
            if (isset($seen[$key])) {
                continue; // tylko najnowszy dokument danego auta/klienta
            }
            $seen[$key] = true;
            $out[] = $r;
            if (count($out) >= 8) {
                break;
            }
        }
        $stmt->close();
    }
}

echo json_encode($out, JSON_UNESCAPED_UNICODE);
