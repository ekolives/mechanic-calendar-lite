<?php
/**
 * Pojedyncze zgłoszenie od klienta: dane, szybkie wpisy (dodzwoniłem się / nie odbiera / zaplanowany kontakt / notatka),
 * status, rezerwacja w kalendarzu, dziennik zmian oraz informacja o wcześniejszych wizytach i dokumentach tego auta.
 */
require_once __DIR__ . '/_requests_bootstrap.php';
require_once __DIR__ . '/../sys-backend/documents_lib.php';

$id = (int)($_GET['id'] ?? 0);
$stmt = $conn->prepare('SELECT * FROM requests WHERE request_id = ?');
$stmt->bind_param('i', $id);
$stmt->execute();
$rq = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$rq) {
    http_response_code(404);
    die('Nie znaleziono zgłoszenia.');
}

$stmt = $conn->prepare('SELECT created_at, author, kind, body FROM request_notes WHERE request_id = ? ORDER BY created_at DESC, note_id DESC');
$stmt->bind_param('i', $id);
$stmt->execute();
$notes = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// rezerwacja powiązana ze zgłoszeniem (tylko, jeśli użytkownik ma dostęp do tego mechanika)
$slot = null;
if ((int)$rq['slot_id'] > 0) {
    $sid = (int)$rq['slot_id'];
    $stmt = $conn->prepare('SELECT slot_id, mechanic_id, slot_date, slot_time_start, slot_time_end FROM calendar_slots WHERE slot_id = ?');
    $stmt->bind_param('i', $sid);
    $stmt->execute();
    $slot = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($slot && !user_can_access_mechanic($conn, (int)$userId, (int)$slot['mechanic_id'])) {
        $slot = ['slot_id' => $slot['slot_id'], 'hidden' => true];
    }
}

// ten sam klient / auto we wcześniejszych rezerwacjach i dokumentach (po VIN i telefonie, tak jak w module dokumentów)
$vinNorm = (string)$rq['vin_norm'];
$phoneNorm = (string)$rq['phone_norm'];
$seenDocs = [];
$seenReservations = [];
$seenRequests = [];
if ($vinNorm !== '' || $phoneNorm !== '') {
    $stmt = $conn->prepare('SELECT document_id, `number`, doc_type, doc_date FROM documents WHERE (vin_norm <> \'\' AND vin_norm = ?) OR (phone_norm <> \'\' AND phone_norm = ?) ORDER BY doc_date DESC LIMIT 6');
    $stmt->bind_param('ss', $vinNorm, $phoneNorm);
    $stmt->execute();
    $seenDocs = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $vinSql = doc_sql_normalize('reservation_vin');
    $permitted = permitted_mechanic_ids($conn, (int)$userId);
    if ($permitted) {
        $in = implode(',', array_map('intval', $permitted));
        $stmt = $conn->prepare("SELECT slot_id, slot_date, reservation_title FROM calendar_slots WHERE mechanic_id IN ($in) AND ((reservation_vin <> '' AND $vinSql = ?)) ORDER BY slot_date DESC LIMIT 6");
        $stmt->bind_param('s', $vinNorm);
        $stmt->execute();
        $seenReservations = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    }

    $stmt = $conn->prepare('SELECT request_id, created_at, status FROM requests WHERE request_id <> ? AND ((vin_norm <> \'\' AND vin_norm = ?) OR (phone_norm <> \'\' AND phone_norm = ?)) ORDER BY created_at DESC LIMIT 6');
    $stmt->bind_param('iss', $id, $vinNorm, $phoneNorm);
    $stmt->execute();
    $seenRequests = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

$status = (string)$rq['status'];
$open = in_array($status, ['new', 'contact'], true);
$overdue = $open && $rq['callback_at'] !== null && $rq['callback_at'] <= date('Y-m-d H:i:s');
$number = rq_number($id);
$pageTitle = 'Zgłoszenie ' . $number;
include __DIR__ . '/_requests_header.php';
$csrf = csrf_field();
$line = static function (string $label, string $html): void {
    echo '<div class="rq-line"><span class="rq-k">' . $label . '</span><span class="rq-v">' . $html . '</span></div>';
};
?>
<section class="settings-card">
    <div class="settings-card-head rq-head">
        <h2><?php echo $h($number); ?>
            <span class="docs-badge <?php echo $h(rq_status_badge_class($status)); ?>"><?php echo $h(rq_status_label($status)); ?></span>
        </h2>
        <p>Przyjęto <?php echo $h(substr((string)$rq['created_at'], 0, 16)); ?><?php if ($rq['handled_by'] !== ''): ?>, ostatnio obsługiwał(a): <?php echo $h($rq['handled_by']); ?><?php endif; ?></p>
    </div>

    <div class="rq-data">
        <div class="rq-col">
            <h3 class="rq-col-title">Klient</h3>
            <?php
            $line('Imię', $h($rq['name']));
            $line('Telefon', '<a href="' . $h(rq_tel_href((string)$rq['phone'])) . '"><strong>' . $h($rq['phone']) . '</strong></a>');
            if ($rq['email'] !== '') {
                $line('E-mail', '<a href="mailto:' . $h($rq['email']) . '">' . $h($rq['email']) . '</a>');
            }
            $line('Preferowany termin', $rq['preferred_time'] !== '' ? $h($rq['preferred_time']) : '<span class="docs-muted">-</span>');
            $line('Nr rejestracyjny', $rq['plate'] !== '' ? $h($rq['plate']) : '<span class="docs-muted">-</span>');
            ?>
        </div>
        <div class="rq-col">
            <h3 class="rq-col-title">Pojazd i usterka</h3>
            <?php
            $line('VIN', $h($rq['vin']));
            $line('Przebieg', $rq['odometer'] !== null ? $h(number_format((int)$rq['odometer'], 0, ',', ' ')) . ' km' : '<span class="docs-muted">-</span>');
            if ($rq['drivable'] !== null) {
                $line('Auto na chodzie', (int)$rq['drivable'] === 1 ? 'tak' : '<strong class="rq-overdue-text">nie</strong>');
            }
            $line('Opis usterki', nl2br($h($rq['description'])));
            ?>
        </div>
    </div>

    <?php if ($seenDocs || $seenReservations || $seenRequests): ?>
        <div class="docs-related rq-seen">
            <strong>Ten klient lub auto jest już w systemie:</strong>
            <ul>
                <?php foreach ($seenRequests as $o): ?>
                    <li>Zgłoszenie <a href="request.php?id=<?php echo (int)$o['request_id']; ?>"><?php echo $h(rq_number((int)$o['request_id'])); ?></a> z <?php echo $h(substr((string)$o['created_at'], 0, 10)); ?> (<?php echo $h(rq_status_label((string)$o['status'])); ?>)</li>
                <?php endforeach; ?>
                <?php foreach ($seenReservations as $o): ?>
                    <li>Rezerwacja <a href="reservation_details.php?slot_id=<?php echo (int)$o['slot_id']; ?>">REQ<?php echo str_pad((string)(int)$o['slot_id'], 7, '0', STR_PAD_LEFT); ?></a> z <?php echo $h($o['slot_date']); ?>, <?php echo $h($o['reservation_title']); ?></li>
                <?php endforeach; ?>
                <?php foreach ($seenDocs as $o): ?>
                    <li><?php echo $h(doc_type_label((int)$o['doc_type'])); ?> <a href="../documents/edit.php?id=<?php echo (int)$o['document_id']; ?>"><?php echo $h($o['number']); ?></a> z <?php echo $h($o['doc_date']); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>
</section>

<section class="settings-card docs-tabs docs-tabs-color rq-tabs" id="rqTabs" data-active="contact">
    <div class="docs-tablist" role="tablist">
        <button type="button" class="docs-tab" role="tab" data-tab="contact">Kontakt z klientem<?php if ($overdue): ?> <span class="rq-tab-dot" title="Termin kontaktu minął"></span><?php endif; ?></button>
        <button type="button" class="docs-tab" role="tab" data-tab="reserve">Rezerwacja w kalendarzu</button>
        <button type="button" class="docs-tab" role="tab" data-tab="log">Status i dziennik</button>
    </div>

    <div class="docs-tabpanel" role="tabpanel" data-panel="contact" hidden>
        <?php if ($rq['callback_at'] !== null && $open): ?>
            <p class="rq-callback-info <?php echo $overdue ? 'rq-overdue-text' : ''; ?>">
                Zaplanowany kontakt: <strong><?php echo $h(substr((string)$rq['callback_at'], 0, 16)); ?></strong><?php echo $overdue ? ' (termin minął)' : ''; ?>
            </p>
        <?php endif; ?>
    <form method="post" action="backend/request_action.php" class="rq-form">
        <?php echo $csrf; ?>
        <input type="hidden" name="request_id" value="<?php echo $id; ?>">
        <input type="hidden" name="action" value="note">
        <div class="rq-kinds" role="radiogroup" aria-label="Rodzaj wpisu">
            <label class="rq-kind"><input type="radio" name="kind" value="note" checked> <span>Notatka</span></label>
            <label class="rq-kind"><input type="radio" name="kind" value="called"> <span>Rozmowa z klientem</span></label>
            <label class="rq-kind"><input type="radio" name="kind" value="no_answer"> <span>Dzwoniłem, nie odbiera</span></label>
            <label class="rq-kind"><input type="radio" name="kind" value="callback"> <span>Zaplanowałem kontakt</span></label>
        </div>
        <div class="settings-field settings-field-wide">
            <label for="rq-body">Treść wpisu</label>
            <textarea id="rq-body" name="body" rows="3" maxlength="2000" placeholder="np. umówiony na przegląd w czwartek, prosi o wycenę, poczta głosowa"></textarea>
        </div>
        <div class="rq-callback-row" id="rq-callback-wrap">
            <label for="rq-callback">Kiedy oddzwonić <span class="docs-muted">(opcjonalnie)</span></label>
            <input id="rq-callback" type="datetime-local" name="callback_at" step="900">
            <button type="button" class="settings-btn" data-in-hours="2">Za 2 godz.</button>
            <button type="button" class="settings-btn" data-tomorrow="9">Jutro 9:00</button>
            <button type="button" class="settings-btn" data-tomorrow="14">Jutro 14:00</button>
            <button type="submit" class="settings-btn settings-btn-primary rq-save">Zapisz wpis</button>
        </div>
    </form>

    </div>

    <div class="docs-tabpanel" role="tabpanel" data-panel="reserve" hidden>
    <div class="docs-reserve-box">
        <?php if ($slot && empty($slot['hidden'])): ?>
            <a href="reservation_details.php?slot_id=<?php echo (int)$slot['slot_id']; ?>">REQ<?php echo str_pad((string)(int)$slot['slot_id'], 7, '0', STR_PAD_LEFT); ?></a>
            <span><?php echo $h($slot['slot_date']); ?>, <?php echo $h(substr((string)$slot['slot_time_start'], 0, 5)); ?>–<?php echo $h(substr((string)$slot['slot_time_end'], 0, 5)); ?></span>
        <?php elseif ($slot): ?>
            <span>REQ<?php echo str_pad((string)(int)$slot['slot_id'], 7, '0', STR_PAD_LEFT); ?> (u mechanika, do którego nie masz dostępu)</span>
        <?php elseif ((int)$rq['slot_id'] > 0): ?>
            <span class="docs-muted">rezerwacja została usunięta z kalendarza</span>
        <?php else: ?>
            <span class="docs-muted">brak</span>
        <?php endif; ?>
        <?php if ($status !== 'rejected'): ?>
            <button type="button" class="settings-btn settings-btn-primary" id="openReserve" data-replace="<?php echo (int)$rq['slot_id'] > 0 ? '1' : '0'; ?>"><?php echo (int)$rq['slot_id'] > 0 ? 'Zmień termin' : 'Znajdź termin i zarezerwuj'; ?></button>
        <?php endif; ?>
    </div>
    </div>

    <div class="docs-tabpanel" role="tabpanel" data-panel="log" hidden>
    <div class="rq-status-row">
        <form method="post" action="backend/request_action.php" class="rq-inline">
            <?php echo $csrf; ?>
            <input type="hidden" name="request_id" value="<?php echo $id; ?>">
            <input type="hidden" name="action" value="status">
            <label for="rq-status">Status</label>
            <select id="rq-status" name="status">
                <?php foreach (['new' => 'Nowe', 'contact' => 'W kontakcie', 'rejected' => 'Odrzucone'] as $k => $label): ?>
                    <option value="<?php echo $h($k); ?>" <?php echo $status === $k ? 'selected' : ''; ?>><?php echo $h($label); ?></option>
                <?php endforeach; ?>
                <?php if ($status === 'planned'): ?><option value="planned" selected disabled>Zaplanowane (ustawia rezerwacja)</option><?php endif; ?>
            </select>
            <input type="text" name="body" maxlength="200" placeholder="powód (opcjonalnie)" aria-label="Powód zmiany statusu">
            <button type="submit" class="settings-btn">Zmień status</button>
        </form>

        <?php if ($rq['callback_at'] !== null && $open): ?>
            <form method="post" action="backend/request_action.php" class="rq-inline">
                <?php echo $csrf; ?>
                <input type="hidden" name="request_id" value="<?php echo $id; ?>">
                <input type="hidden" name="action" value="clear_callback">
                <button type="submit" class="settings-btn">Usuń termin kontaktu</button>
            </form>
        <?php endif; ?>

        <?php if ($isAdmin): ?>
            <form method="post" action="backend/request_action.php" class="rq-inline" onsubmit="return confirm('Usunąć zgłoszenie <?php echo $h($number); ?> wraz z dziennikiem? Tej operacji nie można cofnąć.');">
                <?php echo $csrf; ?>
                <input type="hidden" name="request_id" value="<?php echo $id; ?>">
                <input type="hidden" name="action" value="delete">
                <button type="submit" class="settings-btn rq-danger">Usuń zgłoszenie</button>
            </form>
        <?php endif; ?>
    </div>

    <?php if (!$notes): ?>
        <p class="docs-muted">Brak wpisów. Pierwszy wpis powstanie po zapisaniu notatki lub zmianie statusu.</p>
    <?php endif; ?>
    <ul class="rq-log">
        <?php foreach ($notes as $n): ?>
            <li class="rq-log-<?php echo $h($n['kind']); ?>">
                <div class="rq-log-head">
                    <span class="docs-badge <?php echo in_array($n['kind'], ['no_answer'], true) ? 'docs-badge-expired' : (in_array($n['kind'], ['called', 'reservation'], true) ? 'docs-badge-done' : ($n['kind'] === 'callback' ? 'docs-badge-draft' : '')); ?>"><?php echo $h(RQ_KINDS[$n['kind']] ?? $n['kind']); ?></span>
                    <span class="docs-muted"><?php echo $h(substr((string)$n['created_at'], 0, 16)); ?>, <?php echo $h($n['author']); ?></span>
                </div>
                <?php if ((string)$n['body'] !== ''): ?><div class="rq-log-body"><?php echo nl2br($h($n['body'])); ?></div><?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ul>
    </div>
</section>

<?php if ($status !== 'rejected'): ?>
    <?php include __DIR__ . '/../documents/_reserve_modal.php'; ?>
    <script>window.RSV = {
        documentId: <?php echo $id; ?>,
        csrf: <?php echo json_encode(csrf_token()); ?>,
        availUrl: 'backend/request_availability.php',
        createUrl: 'backend/request_reserve.php',
        idField: 'request_id',
        replaceMessage: 'To zgłoszenie ma już rezerwację. Utworzyć nową na wybrany termin? Stara rezerwacja zostanie w kalendarzu, usuń ją ręcznie, jeśli niepotrzebna.'
    };</script>
    <script src="../documents/reservation.js?v=<?php echo filemtime(__DIR__ . '/../documents/reservation.js'); ?>"></script>
<?php endif; ?>
<script src="requests.js?v=<?php echo filemtime(__DIR__ . '/requests.js'); ?>"></script>
<?php include __DIR__ . '/_requests_footer.php'; ?>
