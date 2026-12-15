<?php
/**
 * Obsługa zgłoszenia: wpis do dziennika (notatka / rozmowa / nie odbiera / zaplanowany kontakt), zmiana statusu,
 * usunięcie terminu kontaktu, usunięcie zgłoszenia (tylko administrator). Każda zmiana trafia do dziennika zgłoszenia i do audytu.
 */
require_once __DIR__ . '/../_requests_bootstrap.php';
require_post();

$id = (int)($_POST['request_id'] ?? 0);
$action = (string)($_POST['action'] ?? '');
$back = '../request.php?id=' . $id;

$stmt = $conn->prepare('SELECT request_id, status, callback_at, slot_id FROM requests WHERE request_id = ?');
$stmt->bind_param('i', $id);
$stmt->execute();
$rq = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$rq) {
    flash_set('settings_error', 'Nie znaleziono zgłoszenia.');
    header('Location: ../request_list.php');
    exit;
}
$number = rq_number($id);
$author = (string)$userName;

if ($action === 'note') {
    $kind = (string)($_POST['kind'] ?? 'note');
    $body = trim((string)($_POST['body'] ?? ''));
    $callbackRaw = trim((string)($_POST['callback_at'] ?? ''));
    $callback = $callbackRaw === '' ? null : rq_parse_datetime($callbackRaw);

    if (!in_array($kind, RQ_MANUAL_KINDS, true)) {
        fail_redirect('Nieprawidłowy rodzaj wpisu.', $back);
    }
    if (mb_strlen($body, 'UTF-8') > 2000) {
        fail_redirect('Wpis jest za długi (maks. 2000 znaków).', $back);
    }
    if ($kind === 'note' && $body === '') {
        fail_redirect('Wpisz treść notatki.', $back);
    }
    if ($callbackRaw !== '' && $callback === null) {
        fail_redirect('Nieprawidłowa data kontaktu.', $back);
    }
    if ($kind === 'callback' && $callback === null) {
        fail_redirect('Wybierz, kiedy skontaktować się z klientem.', $back);
    }

    $conn->begin_transaction();
    // zgłoszenie "nowe" przechodzi na "w kontakcie", gdy ktoś faktycznie się nim zajął (rozmowa, próba kontaktu, plan kontaktu)
    $moveToContact = $rq['status'] === 'new' && in_array($kind, ['called', 'no_answer', 'callback'], true);
    $text = $body;
    if ($callback !== null) {
        $text .= ($text !== '' ? "\n" : '') . 'Kontakt: ' . substr($callback, 0, 16);
    }
    rq_add_note($conn, $id, $author, $kind, $text !== '' ? $text : null);

    // rozmowa odbyta: poprzedni termin kontaktu jest załatwiony (nowy tylko, jeśli go wyznaczono); pozostałe wpisy zmieniają termin tylko, gdy go podano
    if ($kind === 'called' || $callback !== null) {
        $u = $conn->prepare('UPDATE requests SET callback_at = ?, handled_by = ?, handled_at = NOW() WHERE request_id = ?');
        $u->bind_param('ssi', $callback, $author, $id);
    } else {
        $u = $conn->prepare('UPDATE requests SET handled_by = ?, handled_at = NOW() WHERE request_id = ?');
        $u->bind_param('si', $author, $id);
    }
    $u->execute();
    $u->close();

    if ($moveToContact) {
        $u = $conn->prepare("UPDATE requests SET status = 'contact' WHERE request_id = ? AND status = 'new'");
        $u->bind_param('i', $id);
        $u->execute();
        $u->close();
        rq_add_note($conn, $id, $author, 'status', 'Status: Nowe → W kontakcie');
    }
    $conn->commit();
    audit_log($conn, $author, 'zgloszenie_wpis', $number . ': ' . (RQ_KINDS[$kind] ?? $kind) . ($callback !== null ? ' (kontakt ' . substr($callback, 0, 16) . ')' : ''));
    flash_set('settings_ok', 'Zapisano wpis.');
    header('Location: ' . $back);
    exit;
}

if ($action === 'status') {
    $new = (string)($_POST['status'] ?? '');
    // "zaplanowane" nadaje tylko utworzenie rezerwacji (wtedy zgłoszenie ma slot_id)
    if (!in_array($new, ['new', 'contact', 'rejected'], true)) {
        fail_redirect('Nieprawidłowy status.', $back);
    }
    $old = (string)$rq['status'];
    if ($old === $new) {
        header('Location: ' . $back);
        exit;
    }
    $conn->begin_transaction();
    $clearCallback = $new === 'rejected';
    $u = $conn->prepare('UPDATE requests SET status = ?, callback_at = IF(?, NULL, callback_at), handled_by = ?, handled_at = NOW() WHERE request_id = ?');
    $clear = $clearCallback ? 1 : 0;
    $u->bind_param('sisi', $new, $clear, $author, $id);
    $u->execute();
    $u->close();
    $reason = trim((string)($_POST['body'] ?? ''));
    rq_add_note($conn, $id, $author, 'status', 'Status: ' . rq_status_label($old) . ' → ' . rq_status_label($new) . ($reason !== '' ? "\n" . mb_substr($reason, 0, 2000, 'UTF-8') : ''));
    $conn->commit();
    audit_log($conn, $author, 'zgloszenie_status', $number . ': ' . $old . ' -> ' . $new);
    flash_set('settings_ok', 'Zmieniono status na: ' . rq_status_label($new) . '.');
    header('Location: ' . $back);
    exit;
}

if ($action === 'clear_callback') {
    $u = $conn->prepare('UPDATE requests SET callback_at = NULL WHERE request_id = ?');
    $u->bind_param('i', $id);
    $u->execute();
    $u->close();
    rq_add_note($conn, $id, $author, 'note', 'Usunięto termin kontaktu.');
    audit_log($conn, $author, 'zgloszenie_wpis', $number . ': usunięto termin kontaktu');
    header('Location: ' . $back);
    exit;
}

if ($action === 'delete') {
    if (!$isAdmin) {
        http_response_code(403);
        echo 'Brak dostępu.';
        exit;
    }
    $u = $conn->prepare('DELETE FROM requests WHERE request_id = ?');
    $u->bind_param('i', $id);
    $u->execute();
    $u->close();
    audit_log($conn, $author, 'zgloszenie_usuniecie', $number);
    flash_set('settings_ok', 'Usunięto zgłoszenie ' . $number . '.');
    header('Location: ../request_list.php');
    exit;
}

fail_redirect('Nieznana operacja.', $back);
