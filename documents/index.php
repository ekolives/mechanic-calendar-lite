<?php
require_once __DIR__ . '/_bootstrap.php';

$q = trim((string)($_GET['q'] ?? ''));
$type = (int)($_GET['type'] ?? 0);
$decision = (string)($_GET['decision'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 50;

$where = [];
$types = '';
$params = [];
if ($q !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $norm = '%' . addcslashes(doc_normalize($q), '%_\\') . '%';
    $phoneDigits = doc_normalize_phone($q);
    if ($phoneDigits !== '') {
        $where[] = '(customer_name LIKE ? OR phone LIKE ? OR phone_norm LIKE ? OR `number` LIKE ? OR vin_norm LIKE ? OR plate_norm LIKE ? OR make_model LIKE ?)';
        $types .= 'sssssss';
        array_push($params, $like, $like, '%' . $phoneDigits . '%', $like, $norm, $norm, $like);
    } else {
        $where[] = '(customer_name LIKE ? OR phone LIKE ? OR `number` LIKE ? OR vin_norm LIKE ? OR plate_norm LIKE ? OR make_model LIKE ?)';
        $types .= 'ssssss';
        array_push($params, $like, $like, $like, $norm, $norm, $like);
    }
}
if ($type === DOC_TYPE_QUOTE || $type === DOC_TYPE_WORK_DONE) {
    $where[] = 'doc_type = ?';
    $types .= 'i';
    $params[] = $type;
}
if ($decision === 'expired') {
    $where[] = 'doc_type = ? AND decision = ? AND valid_until < CURDATE()';
    $types .= 'is';
    array_push($params, DOC_TYPE_QUOTE, DOC_DECISION_PENDING);
} elseif (in_array($decision, DOC_DECISIONS, true)) {
    $where[] = 'doc_type = ? AND decision = ?';
    $types .= 'is';
    array_push($params, DOC_TYPE_QUOTE, $decision);
} else {
    $decision = '';
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = $conn->prepare("SELECT COUNT(*) AS c FROM documents $whereSql");
if ($params) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$total = (int)$stmt->get_result()->fetch_assoc()['c'];
$stmt->close();

$pages = max(1, (int)ceil($total / $perPage));
$page = min($page, $pages);
$offset = ($page - 1) * $perPage;

$stmt = $conn->prepare("SELECT document_id, doc_type, status, decision, `number`, (SELECT s.`number` FROM documents s WHERE s.document_id = documents.source_document_id) AS source_number, doc_date, valid_until, customer_name, phone, make_model, total
    FROM documents $whereSql ORDER BY doc_date DESC, document_id DESC LIMIT ? OFFSET ?");
$types2 = $types . 'ii';
$params2 = array_merge($params, [$perPage, $offset]);
$stmt->bind_param($types2, ...$params2);
$stmt->execute();
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$pageTitle = 'Dokumenty';
include __DIR__ . '/_header.php';
$today = date('Y-m-d');
$qs = static fn(array $extra): string => http_build_query(array_merge(['q' => $q, 'type' => $type ?: '', 'decision' => $decision], $extra));
?>
<section class="settings-card">
    <div class="settings-card-head">
        <h2>Wyceny i wykonane prace</h2>
    </div>

    <form method="get" class="docs-toolbar">
        <div class="settings-field">
            <label for="q">Szukaj (klient, telefon, VIN, nr rej., numer)</label>
            <input id="q" type="text" name="q" value="<?php echo $h($q); ?>" autofocus>
        </div>
        <div class="settings-field docs-field-type">
            <label for="type">Typ</label>
            <select id="type" name="type">
                <option value="0">Wszystkie</option>
                <option value="<?php echo DOC_TYPE_QUOTE; ?>" <?php echo $type === DOC_TYPE_QUOTE ? 'selected' : ''; ?>>Wyceny</option>
                <option value="<?php echo DOC_TYPE_WORK_DONE; ?>" <?php echo $type === DOC_TYPE_WORK_DONE ? 'selected' : ''; ?>>Wykonane prace</option>
            </select>
        </div>
        <div class="settings-field docs-field-type">
            <label for="decision">Decyzja</label>
            <select id="decision" name="decision">
                <option value="">Wszystkie</option>
                <option value="pending" <?php echo $decision === 'pending' ? 'selected' : ''; ?>>Oczekujące</option>
                <option value="accepted" <?php echo $decision === 'accepted' ? 'selected' : ''; ?>>Zaakceptowane</option>
                <option value="rejected" <?php echo $decision === 'rejected' ? 'selected' : ''; ?>>Odrzucone</option>
                <option value="expired" <?php echo $decision === 'expired' ? 'selected' : ''; ?>>Wygasłe</option>
            </select>
        </div>
        <div class="docs-toolbar-actions">
            <button type="submit" class="settings-btn">Filtruj</button>
            <a href="edit.php?type=<?php echo DOC_TYPE_QUOTE; ?>" class="settings-btn settings-btn-primary">+ Nowa wycena</a>
        </div>
    </form>

    <div class="settings-table-wrap">
        <table class="settings-table">
            <thead>
                <tr>
                    <th>Numer</th>
                    <th>Typ</th>
                    <th>Data</th>
                    <th>Klient</th>
                    <th>Telefon</th>
                    <th>Pojazd</th>
                    <th class="docs-num">Brutto</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$rows): ?>
                    <tr><td colspan="8" class="docs-empty">Brak dokumentów.</td></tr>
                <?php endif; ?>
                <?php foreach ($rows as $r):
                    $isQuote = (int)$r['doc_type'] === DOC_TYPE_QUOTE;
                    $expired = $isQuote && $r['decision'] === DOC_DECISION_PENDING && $r['valid_until'] && $r['valid_until'] < $today;
                ?>
                    <tr>
                        <td><a href="edit.php?id=<?php echo (int)$r['document_id']; ?>"><strong><?php echo $h($r['number']); ?></strong></a><?php if (!empty($r['source_number'])): ?><br><small>z <?php echo $h($r['source_number']); ?></small><?php endif; ?></td>
                        <td>
                            <span class="docs-badge <?php echo $isQuote ? '' : 'docs-badge-done'; ?>"><?php echo $h(doc_type_label((int)$r['doc_type'])); ?></span>
                            <span class="docs-badge <?php echo $r['status'] === DOC_STATUS_FINAL ? 'docs-badge-done' : 'docs-badge-draft'; ?>"><?php echo $h(doc_status_label((string)$r['status'])); ?></span>
                            <?php if ($isQuote && $r['decision'] === DOC_DECISION_ACCEPTED): ?><span class="docs-badge docs-badge-done">zaakceptowana</span><?php endif; ?>
                            <?php if ($isQuote && $r['decision'] === DOC_DECISION_REJECTED): ?><span class="docs-badge docs-badge-expired">odrzucona</span><?php endif; ?>
                            <?php if ($expired): ?><span class="docs-badge docs-badge-expired">wygasła</span><?php endif; ?>
                        </td>
                        <td><?php echo $h($r['doc_date']); ?></td>
                        <td><?php echo $h($r['customer_name']); ?></td>
                        <td><?php echo $h($r['phone']); ?></td>
                        <td><?php echo $h($r['make_model']); ?></td>
                        <td class="docs-num"><strong><?php echo $h(doc_money($r['total'])); ?></strong></td>
                        <td class="settings-actions">
                            <a class="settings-btn" href="edit.php?id=<?php echo (int)$r['document_id']; ?>">Edytuj</a>
                            <a class="settings-btn" href="print.php?id=<?php echo (int)$r['document_id']; ?>" target="_blank" rel="noopener">Drukuj</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php if ($pages > 1): ?>
        <p class="docs-related">
            Strona <?php echo $page; ?> / <?php echo $pages; ?> (<?php echo $total; ?> dok.)
            <?php if ($page > 1): ?> <a href="?<?php echo $h($qs(['page' => $page - 1])); ?>">← Poprzednia</a><?php endif; ?>
            <?php if ($page < $pages): ?> <a href="?<?php echo $h($qs(['page' => $page + 1])); ?>">Następna →</a><?php endif; ?>
        </p>
    <?php endif; ?>
</section>
<?php include __DIR__ . '/_footer.php'; ?>
