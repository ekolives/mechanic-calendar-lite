<?php
/** Decyzja klienta dotycząca wyceny (oczekuje / zaakceptowana / odrzucona). Tylko admin, zapis do audytu. Działa też na zatwierdzonej wycenie. */
require_once __DIR__ . '/../_bootstrap.php';
require_post();

$id = (int)($_POST['document_id'] ?? 0);
$new = (string)($_POST['decision'] ?? '');
$back = '../edit.php?id=' . $id;
if (!in_array($new, DOC_DECISIONS, true)) {
    fail_redirect('Nieprawidłowa decyzja.', $back);
}

$conn->begin_transaction();
$stmt = $conn->prepare('SELECT `number`, decision, doc_type, status FROM documents WHERE document_id = ? FOR UPDATE');
$stmt->bind_param('i', $id);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$row || (int)$row['doc_type'] !== DOC_TYPE_QUOTE) {
    $conn->rollback();
    fail_redirect('Decyzję można ustawić tylko dla wyceny.', '../index.php');
}
if ($row['status'] !== DOC_STATUS_DRAFT) {
    $conn->rollback();
    fail_redirect('Dokument jest zablokowany - decyzję można zmienić dopiero po odblokowaniu przez administratora.', $back);
}
$old = (string)$row['decision'];
if ($old !== $new) {
    $user = (string)$userName;
    $u = $conn->prepare('UPDATE documents SET decision = ?, sys_updatedby = ? WHERE document_id = ?');
    $u->bind_param('ssi', $new, $user, $id);
    $u->execute();
    $u->close();
}
$conn->commit();

if ($old !== $new) {
    audit_log($conn, (string)$userName, 'dokument_decyzja', $row['number'] . ': ' . $old . ' -> ' . $new);
}
flash_set('settings_ok', 'Decyzja dla ' . $row['number'] . ': ' . doc_decision_label($new) . '.');
header('Location: ' . $back);
exit;
