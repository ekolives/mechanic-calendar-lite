<?php
/**
 * Utworzenie rezerwacji w kalendarzu z wyceny (okno wyboru terminu). Zapis idzie przez tę samą funkcję co kalendarz
 * (reservation_create): godziny pracy, kolizje, uprawnienia, audyt i powiadomienia. Odpowiedź JSON.
 * Dokument zapamiętuje slot_id; drugie kliknięcie nie tworzy duplikatu.
 */
require_once __DIR__ . '/../_bootstrap.php';
require_once __DIR__ . '/../../sys-backend/reservations_lib.php';
require_post();
header('Content-Type: application/json; charset=utf-8');

$reply = static function (bool $ok, string $message, array $extra = []): void {
    echo json_encode(array_merge(['ok' => $ok, 'message' => $message], $extra), JSON_UNESCAPED_UNICODE);
    exit;
};

$id = (int)($_POST['document_id'] ?? 0);
$stmt = $conn->prepare('SELECT document_id, `number`, doc_type, status, customer_name, phone, nip, vin, plate, odometer, slot_id FROM documents WHERE document_id = ?');
$stmt->bind_param('i', $id);
$stmt->execute();
$doc = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$doc || (int)$doc['doc_type'] !== DOC_TYPE_QUOTE) {
    $reply(false, 'Rezerwację można utworzyć tylko z istniejącej wyceny.');
}

if ($doc['status'] !== DOC_STATUS_DRAFT) {
    $reply(false, 'Dokument jest zablokowany - rezerwację można utworzyć dopiero po odblokowaniu przez administratora.');
}

$replace = !empty($_POST['replace']);
$oldSlot = (int)$doc['slot_id'];
if ($oldSlot > 0 && !$replace) {
    $chk = $conn->prepare('SELECT 1 FROM calendar_slots WHERE slot_id = ?');
    $chk->bind_param('i', $oldSlot);
    $chk->execute();
    $stillThere = $chk->get_result()->num_rows > 0;
    $chk->close();
    if ($stillThere) {
        $reply(false, 'Dla tej wyceny istnieje już rezerwacja REQ' . str_pad((string)$oldSlot, 7, '0', STR_PAD_LEFT) . '.', ['existing' => $oldSlot]);
    }
}

// opis rezerwacji: krótka lista pozycji wyceny
$stmt = $conn->prepare('SELECT description FROM document_items WHERE document_id = ? ORDER BY sort, item_id LIMIT 8');
$stmt->bind_param('i', $id);
$stmt->execute();
$descr = [];
foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $it) {
    $descr[] = '- ' . $it['description'];
}
$stmt->close();
$description = 'Wycena ' . $doc['number'] . ($descr ? "\n" . implode("\n", $descr) : '');

$conn->begin_transaction();
$res = reservation_create($conn, (int)$userId, (string)$userName, [
    'mechanic_id' => $_POST['mechanic_id'] ?? 0,
    'slot_date' => $_POST['slot_date'] ?? '',
    'slot_start' => $_POST['slot_start'] ?? '',
    'slot_time_end' => $_POST['slot_time_end'] ?? '',
    'title' => $doc['customer_name'],
    'reservation_description' => $description,
    'phone' => $doc['phone'],
    'nip' => $doc['nip'],
    'vin' => $doc['vin'],
    'plate' => $doc['plate'],
    'odometer' => $doc['odometer'],
]);
if (!$res['ok']) {
    $conn->rollback();
    $reply(false, $res['message']);
}
$slotId = (int)$res['slot_id'];
$u = $conn->prepare('UPDATE documents SET slot_id = ? WHERE document_id = ?');
$u->bind_param('ii', $slotId, $id);
$u->execute();
$u->close();
$conn->commit();

if ($oldSlot > 0 && $replace) {
    audit_log($conn, (string)$userName, 'dokument_zmiana_terminu', $doc['number'] . ': REQ' . $oldSlot . ' -> REQ' . $slotId . ' (stara rezerwacja pozostaje w kalendarzu)');
}
audit_log($conn, (string)$userName, 'dokument_rezerwacja', $doc['number'] . ' -> REQ' . str_pad((string)$slotId, 7, '0', STR_PAD_LEFT));
$reply(true, 'Utworzono rezerwację REQ' . str_pad((string)$slotId, 7, '0', STR_PAD_LEFT) . '.', ['slot_id' => $slotId]);
