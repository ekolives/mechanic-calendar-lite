<?php
/** Zmiana statusu dokumentu (szkic <-> zatwierdzony). Tylko admin (require_admin w _bootstrap), zapis do audytu. */
require_once __DIR__ . '/../_bootstrap.php';
require_admin(); // blokować i odblokowywać dokumenty może tylko administrator
require_post();

$id = (int)($_POST['document_id'] ?? 0);
$new = (string)($_POST['status'] ?? '');
$back = '../edit.php?id=' . $id;
if (!in_array($new, DOC_STATUSES, true)) {
    fail_redirect('Nieprawidłowy status.', $back);
}

$conn->begin_transaction();
$stmt = $conn->prepare('SELECT `number`, status FROM documents WHERE document_id = ? FOR UPDATE');
$stmt->bind_param('i', $id);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$row) {
    $conn->rollback();
    fail_redirect('Nie znaleziono dokumentu.', '../index.php');
}
$old = (string)$row['status'];
if ($old !== $new) {
    $user = (string)$userName;
    $u = $conn->prepare('UPDATE documents SET status = ?, sys_updatedby = ? WHERE document_id = ?');
    $u->bind_param('ssi', $new, $user, $id);
    $u->execute();
    $u->close();
}
$conn->commit();

if ($old !== $new) {
    audit_log($conn, (string)$userName, 'dokument_status', $row['number'] . ': ' . $old . ' -> ' . $new);
}
flash_set('settings_ok', 'Status dokumentu ' . $row['number'] . ': ' . doc_status_label($new) . '.');
header('Location: ' . $back);
exit;
