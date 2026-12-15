<?php
/**
 * Lista zgłoszeń od klientów (formularz publiczny na osobnej subdomenie). Domyślnie pokazuje otwarte (nowe i w kontakcie),
 * zaległe do oddzwonienia są na górze i podświetlone.
 */
require_once __DIR__ . '/_requests_bootstrap.php';
require_once __DIR__ . '/../sys-backend/documents_lib.php';

rq_purge($conn, (string)$userName);

$q = trim((string)($_GET['q'] ?? ''));
$status = (string)($_GET['status'] ?? 'open');
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 20;
if (!in_array($status, ['open', 'all', 'overdue'], true) && !isset(RQ_STATUSES[$status])) {
    $status = 'open';
}

$where = [];
$types = '';
$params = [];
if ($q !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $norm = '%' . addcslashes(doc_normalize($q), '%_\\') . '%';
    $digits = doc_normalize_phone($q);
    $num = preg_match('/^(?:ZGL)?0*(\d{1,9})$/i', $q, $m) ? (int)$m[1] : 0;
    $clauses = ['`name` LIKE ?', 'phone LIKE ?', 'vin_norm LIKE ?', 'plate LIKE ?', '`description` LIKE ?'];
    $types .= 'sssss';
    array_push($params, $like, $like, $norm, $like, $like);
    if ($digits !== '') {
        $clauses[] = 'phone_norm LIKE ?';
        $types .= 's';
        $params[] = '%' . $digits . '%';
    }
    if ($num > 0) {
        $clauses[] = 'request_id = ?';
        $types .= 'i';
        $params[] = $num;
    }
    $where[] = '(' . implode(' OR ', $clauses) . ')';
}
if ($status === 'open') {
    $where[] = "status IN ('new', 'contact')";
} elseif ($status === 'overdue') {
    $where[] = "status IN ('new', 'contact') AND callback_at IS NOT NULL AND callback_at <= NOW()";
} elseif (isset(RQ_STATUSES[$status])) {
    $where[] = 'status = ?';
    $types .= 's';
    $params[] = $status;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = $conn->prepare("SELECT COUNT(*) FROM requests $whereSql");
if ($params) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$total = (int)$stmt->get_result()->fetch_row()[0];
$stmt->close();

$pages = max(1, (int)ceil($total / $perPage));
$page = min($page, $pages);
$offset = ($page - 1) * $perPage;

// zaległe do oddzwonienia na górze, potem najstarsze nowe, reszta od najnowszych
$stmt = $conn->prepare("SELECT request_id, created_at, `name`, phone, vin, plate, `description`, status, callback_at, handled_by, slot_id,
        (status IN ('new', 'contact') AND callback_at IS NOT NULL AND callback_at <= NOW()) AS overdue,
        (SELECT COUNT(*) FROM request_notes n WHERE n.request_id = requests.request_id) AS notes_count
    FROM requests $whereSql
    ORDER BY overdue DESC, (status = 'new') DESC, created_at DESC, request_id DESC LIMIT ? OFFSET ?");
$types2 = $types . 'ii';
$params2 = array_merge($params, [$perPage, $offset]);
$stmt->bind_param($types2, ...$params2);
$stmt->execute();
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$counts = rq_counts($conn);
$pageTitle = 'Zgłoszenia od klientów';
include __DIR__ . '/_requests_header.php';
$qs = static fn(array $extra): string => http_build_query(array_merge(['q' => $q, 'status' => $status], $extra));
$short = static function (string $text, int $max = 90): string {
    $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    return mb_strlen($text, 'UTF-8') > $max ? mb_substr($text, 0, $max - 1, 'UTF-8') . '…' : $text;
};
?>
<section class="settings-card">
    <div class="settings-card-head">
        <h2>Zgłoszenia od klientów</h2>
        <p>Nowe: <strong><?php echo (int)$counts['new']; ?></strong><?php if ($counts['overdue'] > 0): ?>, do oddzwonienia (termin minął): <strong class="rq-overdue-text"><?php echo (int)$counts['overdue']; ?></strong><?php endif; ?></p>
    </div>

    <form method="get" class="docs-toolbar">
        <div class="settings-field">
            <label for="q">Szukaj (numer, imię, telefon, VIN, nr rej., opis)</label>
            <input id="q" type="text" name="q" value="<?php echo $h($q); ?>">
        </div>
        <div class="settings-field docs-field-type">
            <label for="status">Pokaż</label>
            <select id="status" name="status">
                <option value="open" <?php echo $status === 'open' ? 'selected' : ''; ?>>Otwarte (nowe i w kontakcie)</option>
                <option value="overdue" <?php echo $status === 'overdue' ? 'selected' : ''; ?>>Do oddzwonienia (termin minął)</option>
                <?php foreach (RQ_STATUSES as $key => $label): ?>
                    <option value="<?php echo $h($key); ?>" <?php echo $status === $key ? 'selected' : ''; ?>><?php echo $h($label); ?></option>
                <?php endforeach; ?>
                <option value="all" <?php echo $status === 'all' ? 'selected' : ''; ?>>Wszystkie</option>
            </select>
        </div>
        <div class="docs-toolbar-actions">
            <button type="submit" class="settings-btn">Filtruj</button>
        </div>
    </form>

    <div class="settings-table-wrap">
        <table class="settings-table rq-table">
            <thead>
                <tr>
                    <th>Numer</th>
                    <th>Przyjęto</th>
                    <th>Klient</th>
                    <th>Pojazd</th>
                    <th>Opis</th>
                    <th>Status</th>
                    <th>Kontakt</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$rows): ?>
                    <tr><td colspan="8" class="docs-empty">Brak zgłoszeń.</td></tr>
                <?php endif; ?>
                <?php foreach ($rows as $r): $over = (int)$r['overdue'] === 1; ?>
                    <tr class="<?php echo $over ? 'rq-row-overdue' : ''; ?>">
                        <td data-label="Numer"><a href="request.php?id=<?php echo (int)$r['request_id']; ?>"><strong><?php echo $h(rq_number((int)$r['request_id'])); ?></strong></a></td>
                        <td data-label="Przyjęto"><?php echo $h(substr((string)$r['created_at'], 0, 16)); ?></td>
                        <td data-label="Klient"><?php echo $h($r['name']); ?><br><a href="<?php echo $h(rq_tel_href((string)$r['phone'])); ?>"><?php echo $h($r['phone']); ?></a></td>
                        <td data-label="Pojazd"><?php echo $h($r['vin']); ?><?php if ($r['plate'] !== ''): ?><br><small><?php echo $h($r['plate']); ?></small><?php endif; ?></td>
                        <td data-label="Opis" class="rq-desc"><?php echo $h($short((string)$r['description'])); ?></td>
                        <td data-label="Status">
                            <span class="docs-badge <?php echo $h(rq_status_badge_class((string)$r['status'])); ?>"><?php echo $h(rq_status_label((string)$r['status'])); ?></span>
                            <?php if ((int)$r['notes_count'] > 0): ?><small class="docs-muted" title="Wpisy w dzienniku"><?php echo (int)$r['notes_count']; ?> wpis.</small><?php endif; ?>
                        </td>
                        <td data-label="Kontakt">
                            <?php if ($r['callback_at'] !== null && in_array($r['status'], ['new', 'contact'], true)): ?>
                                <span class="<?php echo $over ? 'rq-overdue-text' : ''; ?>"><?php echo $h(substr((string)$r['callback_at'], 0, 16)); ?><?php echo $over ? ' (zaległe)' : ''; ?></span>
                            <?php else: ?>
                                <span class="docs-muted">-</span>
                            <?php endif; ?>
                        </td>
                        <td class="settings-actions"><a class="settings-btn" href="request.php?id=<?php echo (int)$r['request_id']; ?>">Otwórz</a></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php if ($pages > 1): ?>
        <p class="docs-related">
            Strona <?php echo $page; ?> / <?php echo $pages; ?> (<?php echo $total; ?> zgł.)
            <?php if ($page > 1): ?> <a href="?<?php echo $h($qs(['page' => $page - 1])); ?>">← Poprzednia</a><?php endif; ?>
            <?php if ($page < $pages): ?> <a href="?<?php echo $h($qs(['page' => $page + 1])); ?>">Następna →</a><?php endif; ?>
        </p>
    <?php endif; ?>
</section>
<?php include __DIR__ . '/_requests_footer.php'; ?>
