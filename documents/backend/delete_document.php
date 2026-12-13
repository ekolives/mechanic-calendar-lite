<?php
require_once __DIR__ . '/../_bootstrap.php';
require_post();

$id = (int)($_POST['document_id'] ?? 0);
$stmt = $conn->prepare('SELECT `number`, status FROM documents WHERE document_id = ?');
$stmt->bind_param('i', $id);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$row) {
    fail_redirect('Nie znaleziono dokumentu.', '../index.php');
}

if ($row['status'] !== DOC_STATUS_DRAFT) {
    fail_redirect('Można usunąć tylko dokument w statusie „Szkic”.', '../edit.php?id=' . $id);
}

// wykonane prace utworzone z tej wyceny zostają - tylko odpinamy powiązanie
$conn->begin_transaction();
$u = $conn->prepare('UPDATE documents SET source_document_id = NULL WHERE source_document_id = ?');
$u->bind_param('i', $id);
$u->execute();
$u->close();
$d = $conn->prepare('DELETE FROM documents WHERE document_id = ?');
$d->bind_param('i', $id);
$d->execute();
$d->close();
$conn->commit();

audit_log($conn, (string)$userName, 'dokument_usuniecie', $row['number']);
flash_set('settings_ok', 'Usunięto dokument ' . $row['number'] . '.');
header('Location: ../index.php');
exit;
