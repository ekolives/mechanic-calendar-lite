<?php
/**
 * Utworzenie rezerwacji w kalendarzu ze zgłoszenia (okno wyboru terminu). Zapis idzie przez tę samą funkcję co kalendarz
 * (reservation_create): godziny pracy, kolizje, uprawnienia do mechanika, audyt i powiadomienia. Odpowiedź JSON.
 * Zgłoszenie zapamiętuje slot_id i dostaje status "zaplanowane"; drugie kliknięcie nie tworzy duplikatu.
 */
define('RQ_JSON', 1);
require_once __DIR__ . '/../_requests_bootstrap.php';
require_once __DIR__ . '/../../sys-backend/reservations_lib.php';
require_post();
header('Content-Type: application/json; charset=utf-8');

$reply = static function (bool $ok, string $message, array $extra = []): void {
    echo json_encode(array_merge(['ok' => $ok, 'message' => $message], $extra), JSON_UNESCAPED_UNICODE);
    exit;
};

$id = (int)($_POST['request_id'] ?? 0);
$stmt = $conn->prepare('SELECT request_id, `name`, phone, vin, plate, odometer, drivable, preferred_time, description, status, slot_id FROM requests WHERE request_id = ?');
$stmt->bind_param('i', $id);
$stmt->execute();
$rq = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$rq) {
    $reply(false, 'Nie znaleziono zgłoszenia.');
}
if ($rq['status'] === 'rejected') {
    $reply(false, 'Zgłoszenie jest odrzucone. Zmień jego status, jeśli chcesz utworzyć rezerwację.');
}

$replace = !empty($_POST['replace']);
$oldSlot = (int)$rq['slot_id'];
if ($oldSlot > 0 && !$replace) {
    $chk = $conn->prepare('SELECT 1 FROM calendar_slots WHERE slot_id = ?');
    $chk->bind_param('i', $oldSlot);
    $chk->execute();
    $stillThere = $chk->get_result()->num_rows > 0;
    $chk->close();
    if ($stillThere) {
        $reply(false, 'Dla tego zgłoszenia istnieje już rezerwacja REQ' . str_pad((string)$oldSlot, 7, '0', STR_PAD_LEFT) . '.', ['existing' => $oldSlot]);
    }
}

$number = rq_number((int)$rq['request_id']);
$lines = ['Zgłoszenie ' . $number];
if ($rq['drivable'] !== null) {
    $lines[] = 'Auto na chodzie: ' . ((int)$rq['drivable'] === 1 ? 'tak' : 'nie');
}
if (trim((string)$rq['preferred_time']) !== '') {
    $lines[] = 'Preferowany termin: ' . trim((string)$rq['preferred_time']);
}
$lines[] = '';
$lines[] = trim((string)$rq['description']);
$description = implode("\n", $lines);

$conn->begin_transaction();
$res = reservation_create($conn, (int)$userId, (string)$userName, [
    'mechanic_id' => $_POST['mechanic_id'] ?? 0,
    'slot_date' => $_POST['slot_date'] ?? '',
    'slot_start' => $_POST['slot_start'] ?? '',
    'slot_time_end' => $_POST['slot_time_end'] ?? '',
    'title' => $rq['name'],
    'reservation_description' => $description,
    'phone' => $rq['phone'],
    'nip' => '',
    'vin' => $rq['vin'],
    'plate' => $rq['plate'],
    'odometer' => $rq['odometer'] === null ? '' : (string)$rq['odometer'],
]);
if (!$res['ok']) {
    $conn->rollback();
    $reply(false, $res['message']);
}
$slotId = (int)$res['slot_id'];
$reqNo = 'REQ' . str_pad((string)$slotId, 7, '0', STR_PAD_LEFT);

// 3 zmienne: slot_id (i), handled_by (s), request_id (i) = 3 znaki typów = 3 znaki ?
$u = $conn->prepare("UPDATE requests SET slot_id = ?, status = 'planned', callback_at = NULL, handled_by = ?, handled_at = NOW() WHERE request_id = ?");
$u->bind_param('isi', $slotId, $userName, $id);
$u->execute();
$u->close();
rq_add_note($conn, $id, (string)$userName, 'reservation',
    ($oldSlot > 0 && $replace ? 'Nowy termin: ' : 'Utworzono rezerwację ') . $reqNo
    . ' (' . (string)($_POST['slot_date'] ?? '') . ' ' . (string)($_POST['slot_start'] ?? '') . '-' . (string)($_POST['slot_time_end'] ?? '') . ')');
$conn->commit();

audit_log($conn, (string)$userName, 'zgloszenie_rezerwacja', $number . ' -> ' . $reqNo . ($oldSlot > 0 && $replace ? ' (zamiast REQ' . $oldSlot . ')' : ''));
$reply(true, 'Utworzono rezerwację ' . $reqNo . '.', ['slot_id' => $slotId]);
