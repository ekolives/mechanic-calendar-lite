<?php
/**
 * Wysyłka dokumentu do klienta e-mailem (istniejący silnik: sys-backend/mailer.php, ustawienia SMTP z panelu).
 * Treść maila = ten sam szablon co wydruk. Tylko admin (require_admin w _bootstrap), wpis do audytu.
 */
require_once __DIR__ . '/../_bootstrap.php';
require_once __DIR__ . '/../../sys-backend/mailer.php';
require_once __DIR__ . '/../../sys-backend/documents_render.php';
require_post();

$id = (int)($_POST['document_id'] ?? 0);
$back = '../edit.php?id=' . $id;

$stmt = $conn->prepare('SELECT `number`, doc_type, customer_name, email FROM documents WHERE document_id = ?');
$stmt->bind_param('i', $id);
$stmt->execute();
$doc = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$doc) {
    fail_redirect('Nie znaleziono dokumentu.', '../index.php');
}

// adres: z pola w formularzu (można go poprawić przed wysyłką), a w razie braku z dokumentu
$to = trim((string)($_POST['to_email'] ?? ''));
if ($to === '') {
    $to = (string)$doc['email'];
}
if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
    fail_redirect('Podaj poprawny adres e-mail klienta.', $back);
}

$html = doc_render_html($conn, $id, true);
if ($html === null) {
    fail_redirect('Nie znaleziono dokumentu.', '../index.php');
}

$s = doc_settings($conn);
$company = trim((string)($s['company_name'] ?? ''));
$subject = doc_type_label((int)$doc['doc_type']) . ' ' . $doc['number'] . ($company !== '' ? ' – ' . $company : '');

if (!sendEmailNotification($conn, $to, (string)$doc['customer_name'], $subject, $html)) {
    audit_log($conn, (string)$userName, 'dokument_email_blad', $doc['number'] . ' -> ' . $to);
    fail_redirect('Nie udało się wysłać e-maila. Sprawdź ustawienia SMTP (Ustawienia → SMTP) i adres odbiorcy.', $back);
}

audit_log($conn, (string)$userName, 'dokument_email', $doc['number'] . ' -> ' . $to);
flash_set('settings_ok', 'Wysłano ' . $doc['number'] . ' na adres ' . $to . '.');
header('Location: ' . $back);
exit;
