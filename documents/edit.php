<?php
require_once __DIR__ . '/_bootstrap.php';
/** @var mysqli $conn */
/** @var string $userName */
/** @var string $userId */




$settings = doc_settings($conn);
$id = (int)($_GET['id'] ?? 0);
$items = [];
$today = date('Y-m-d');

if ($id > 0) {
    $stmt = $conn->prepare('SELECT * FROM documents WHERE document_id = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $doc = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$doc) {
        http_response_code(404);
        die('Nie znaleziono dokumentu');
    }
    $stmt = $conn->prepare('SELECT kind, description, unit, qty, unit_net, unit_gross, vat_rate, discount_pct FROM document_items WHERE document_id = ? ORDER BY sort, item_id');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} else {
    $type = (int)($_GET['type'] ?? DOC_TYPE_QUOTE);
    if ($type !== DOC_TYPE_QUOTE && $type !== DOC_TYPE_WORK_DONE) {
        $type = DOC_TYPE_QUOTE;
    }
    $doc = [
        'document_id' => 0, 'doc_type' => $type, 'number' => '', 'doc_date' => $today,
        'valid_until' => date('Y-m-d', strtotime('+' . doc_validity_days($settings) . ' days')),
        'customer_name' => '', 'phone' => '', 'email' => '', 'nip' => '', 'address' => '',
        'vin' => '', 'plate' => '', 'make_model' => '', 'odometer' => '', 'notes' => '', 'total' => 0, 'total_net' => 0,
        'source_document_id' => null, 'discount_pct' => 0, 'price_mode' => 'net', 'status' => DOC_STATUS_DRAFT, 'decision' => DOC_DECISION_PENDING,
    ];

    // Wstępne dane z rezerwacji w kalendarzu (przycisk w modalu rezerwacji)
    $fromSlot = (int)($_GET['slot_id'] ?? 0);
    if ($fromSlot > 0) {
        $stmt = $conn->prepare('SELECT mechanic_id, reservation_title, reservation_phone, reservation_vin, reservation_plate, nip, odometer FROM calendar_slots WHERE slot_id = ?');
        $stmt->bind_param('i', $fromSlot);
        $stmt->execute();
        $slot = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($slot) {
            $doc['customer_name'] = (string)$slot['reservation_title'];
            $doc['phone'] = (string)$slot['reservation_phone'];
            $doc['vin'] = doc_clean_vin((string)$slot['reservation_vin']);
            $doc['plate'] = (string)$slot['reservation_plate'];
            $doc['nip'] = doc_clean_nip((string)($slot['nip'] ?? ''));
            $doc['odometer'] = (string)($slot['odometer'] ?? '');
        }
    }

    // Przekształcenie wyceny w wykonane prace: kopia danych i pozycji
    $fromDoc = (int)($_GET['from'] ?? 0);
    if ($fromDoc > 0 && $type === DOC_TYPE_WORK_DONE) {
        $stmt = $conn->prepare('SELECT * FROM documents WHERE document_id = ?');
        $stmt->bind_param('i', $fromDoc);
        $stmt->execute();
        $src = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($src) {
            foreach (['customer_name', 'phone', 'email', 'nip', 'address', 'vin', 'plate', 'make_model', 'odometer', 'notes', 'price_mode'] as $f) {
                $doc[$f] = $src[$f];
            }
            $doc['source_document_id'] = (int)$src['document_id'];
            $stmt = $conn->prepare('SELECT kind, description, unit, qty, unit_net, unit_gross, vat_rate, discount_pct FROM document_items WHERE document_id = ? ORDER BY sort, item_id');
            $stmt->bind_param('i', $fromDoc);
            $stmt->execute();
            $items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
        }
    }
}

$formToken = $_GET['form'] ?? '';
$formData = is_string($formToken) ? ($_SESSION['document_form'][$formToken] ?? null) : null;
if (is_array($formData)) {
    unset($_SESSION['document_form'][$formToken]);
    foreach (['doc_date', 'valid_until', 'customer_name', 'phone', 'email', 'nip', 'address', 'vin', 'plate',
        'make_model', 'odometer', 'notes', 'source_document_id', 'discount_pct', 'price_mode'] as $field) {
        if (isset($formData[$field]) && is_string($formData[$field])) {
            $doc[$field] = $formData[$field];
        }
    }
    $items = [];
    foreach ((array)($formData['item_desc'] ?? []) as $i => $description) {
        if (!is_string($description)) {
            continue;
        }
        $items[] = [
            'kind' => $formData['item_kind'][$i] ?? 'part',
            'description' => $description,
            'unit' => $formData['item_unit'][$i] ?? '',
            'qty' => $formData['item_qty'][$i] ?? '',
            'unit_net' => $formData['item_price'][$i] ?? '',
            'unit_gross' => $formData['item_gross'][$i] ?? '',
            'vat_rate' => $formData['item_vat'][$i] ?? DOC_DEFAULT_VAT,
            'discount_pct' => $formData['item_disc'][$i] ?? '',
        ];
    }
}

if (!$items) {
    $items = [['kind' => 'part', 'description' => '', 'unit' => 'szt.', 'qty' => '1', 'unit_net' => '', 'unit_gross' => '', 'vat_rate' => DOC_DEFAULT_VAT, 'discount_pct' => '']];
}

$isQuote = (int)$doc['doc_type'] === DOC_TYPE_QUOTE;
$locked = $id > 0 && ($doc['status'] ?? DOC_STATUS_DRAFT) !== DOC_STATUS_DRAFT;
$related = $id > 0 ? doc_find_for_vehicle($conn, (string)$doc['vin'], (string)$doc['plate'], $id) : [];
$reservations = $id > 0 ? doc_find_reservations($conn, (int)$userId, (string)$doc['vin'], (string)$doc['plate']) : [];

// z którego dokumentu powstał ten (do linku) oraz czy ma już "wykonane prace"
$sourceNumber = null;
if (!empty($doc['source_document_id'])) {
    $stmt = $conn->prepare('SELECT `number` FROM documents WHERE document_id = ?');
    $sid = (int)$doc['source_document_id'];
    $stmt->bind_param('i', $sid);
    $stmt->execute();
    $sourceNumber = $stmt->get_result()->fetch_assoc()['number'] ?? null;
    $stmt->close();
}
$derived = [];
$existingCopies = [];
if ($id === 0 && !empty($doc['source_document_id'])) {
    // nowe wykonane prace z wyceny: sprawdź, czy kopia już istnieje
    $stmt = $conn->prepare('SELECT document_id, `number` FROM documents WHERE source_document_id = ?');
    $sid = (int)$doc['source_document_id'];
    $stmt->bind_param('i', $sid);
    $stmt->execute();
    $existingCopies = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}
if ($id > 0 && $isQuote) {
    $stmt = $conn->prepare('SELECT document_id, `number` FROM documents WHERE source_document_id = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $derived = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

$pageTitle = ($id > 0 ? $doc['number'] . ' - ' : 'Nowa: ') . doc_type_label((int)$doc['doc_type']);
include __DIR__ . '/_header.php';
?>
<form method="post" action="backend/save_document.php" class="settings-form" id="docForm">
    <?php echo csrf_field(); ?>
    <input type="hidden" name="document_id" value="<?php echo (int)$id; ?>">
    <input type="hidden" name="doc_type" value="<?php echo (int)$doc['doc_type']; ?>">
    <input type="hidden" name="source_document_id" value="<?php echo (int)($doc['source_document_id'] ?? 0); ?>">

    <fieldset class="docs-fieldset" <?php echo $locked ? 'disabled' : ''; ?>>
    <section class="settings-card">
        <div class="settings-card-head">
            <h2><?php echo $h(doc_type_label((int)$doc['doc_type'])); ?><?php echo $id > 0 ? ' ' . $h($doc['number']) : ' (nowa)'; ?><?php if ($id > 0): ?> <span class="docs-badge <?php echo $locked ? 'docs-badge-done' : 'docs-badge-draft'; ?>"><?php echo $h(doc_status_label((string)$doc['status'])); ?></span><?php endif; ?></h2>
            <?php if ($locked): ?><p>Dokument jest zablokowany – nikt nie może go edytować ani usuwać.<?php echo $isAdmin ? ' Administrator może odblokować edycję przyciskiem poniżej.' : ' Odblokować go może tylko administrator.'; ?></p><?php endif; ?>
            <?php if ($existingCopies): ?><p class="settings-hint" style="color:#991b1b"><strong>Uwaga:</strong> z tej wyceny powstały już wykonane prace:
                <?php foreach ($existingCopies as $c): ?><a href="edit.php?id=<?php echo (int)$c['document_id']; ?>"><?php echo $h($c['number']); ?></a> <?php endforeach; ?>
                Zapisanie utworzy kolejny dokument.</p><?php endif; ?>
            <?php if ($sourceNumber): ?><p>Utworzone na podstawie wyceny <a href="edit.php?id=<?php echo (int)$doc['source_document_id']; ?>"><?php echo $h($sourceNumber); ?></a></p><?php endif; ?>
        </div>

        <div class="docs-grid-3">
            <div class="settings-field">
                <label for="doc_date">Data dokumentu</label>
                <input id="doc_date" type="date" name="doc_date" value="<?php echo $h($doc['doc_date']); ?>" required>
            </div>
            <?php if ($isQuote): ?>
                <div class="settings-field">
                    <label for="valid_until">Ważna do</label>
                    <input id="valid_until" type="date" name="valid_until" value="<?php echo $h($doc['valid_until']); ?>">
                </div>
            <?php endif; ?>
        </div>
    </section>

    <section class="settings-card">
        <div class="settings-card-head"><h2>Klient i pojazd</h2></div>
        <div class="docs-grid-3">
            <div class="settings-field">
                <label for="customer_name">Klient</label>
                <input id="customer_name" type="text" name="customer_name" value="<?php echo $h($doc['customer_name']); ?>" maxlength="255" required autocomplete="off">
            </div>
            <div class="settings-field">
                <label for="phone">Telefon</label>
                <input id="phone" type="text" name="phone" value="<?php echo $h($doc['phone']); ?>" maxlength="50" autocomplete="off">
            </div>
            <div class="settings-field">
                <label for="email">E-mail</label>
                <input id="email" type="email" name="email" value="<?php echo $h($doc['email']); ?>" maxlength="255">
            </div>
            <div class="settings-field">
                <label for="nip">NIP</label>
                <input id="nip" type="text" name="nip" value="<?php echo $h($doc['nip']); ?>" maxlength="10" inputmode="numeric" pattern="[0-9]{10}" title="NIP: dokładnie 10 cyfr" autocomplete="off">
            </div>
            <div class="settings-field">
                <label for="address">Adres</label>
                <input id="address" type="text" name="address" value="<?php echo $h($doc['address'] ?? ''); ?>" maxlength="255" autocomplete="off" placeholder="ulica, kod, miasto (opcjonalnie)">
            </div>
            <div class="settings-field">
                <label for="vin">VIN</label>
                <input id="vin" type="text" name="vin" value="<?php echo $h($doc['vin']); ?>" maxlength="17" pattern="[A-Za-z0-9]{17}" title="VIN: dokładnie 17 znaków (litery i cyfry)" autocomplete="off" autocapitalize="characters" style="text-transform: uppercase">
            </div>
            <div class="settings-field">
                <label for="plate">Nr rejestracyjny</label>
                <input id="plate" type="text" name="plate" value="<?php echo $h($doc['plate']); ?>" maxlength="50" autocomplete="off">
            </div>
            <div class="settings-field">
                <label for="make_model">Marka / model</label>
                <input id="make_model" type="text" name="make_model" value="<?php echo $h($doc['make_model']); ?>" maxlength="255">
            </div>
            <div class="settings-field">
                <label for="odometer">Przebieg</label>
                <input id="odometer" type="text" name="odometer" value="<?php echo $h($doc['odometer']); ?>" maxlength="50">
            </div>
        </div>
        <p class="settings-hint" id="prefillHint" hidden></p>
    </section>

    <section class="settings-card">
        <div class="settings-card-head"><h2>Pozycje</h2></div>
        <div class="docs-pricemode" role="radiogroup" aria-label="Ceny w">
            <span>Ceny w:</span>
            <label><input type="radio" name="price_mode" value="net" <?php echo ($doc['price_mode'] ?? 'net') !== 'gross' ? 'checked' : ''; ?>> netto</label>
            <label><input type="radio" name="price_mode" value="gross" <?php echo ($doc['price_mode'] ?? 'net') === 'gross' ? 'checked' : ''; ?>> brutto</label>
        </div>
        <table class="docs-items" id="itemsTable">
            <thead>
                <tr>
                    <th class="col-kind">Rodzaj</th>
                    <th>Opis</th>
                    <th class="col-qty">Ilość</th>
                    <th class="col-unit">Jedn.</th>
                    <th class="col-price">Cena netto</th>
                    <th class="col-gross">Cena brutto</th>
                    <th class="col-disc">Rabat %</th>
                    <th class="col-vat">VAT</th>
                    <th class="col-sum">Wartość brutto</th>
                    <th class="col-del"></th>
                </tr>
            </thead>
            <tbody id="itemsBody">
                <?php foreach ($items as $it): ?>
                    <tr class="docs-row">
                        <td class="col-kind">
                            <select name="item_kind[]">
                                <option value="part" <?php echo $it['kind'] === 'part' ? 'selected' : ''; ?>>Część</option>
                                <option value="labor" <?php echo $it['kind'] === 'labor' ? 'selected' : ''; ?>>Robocizna</option>
                            </select>
                        </td>
                        <td class="docs-cell-desc"><input type="text" name="item_desc[]" value="<?php echo $h($it['description']); ?>" maxlength="255" autocomplete="off" placeholder="Wpisz min. 3 znaki, aby zobaczyć podpowiedzi"></td>
                        <td class="col-qty"><input type="text" inputmode="decimal" name="item_qty[]" value="<?php echo $h(is_array($formData) ? $it['qty'] : rtrim(rtrim(number_format((float)$it['qty'], 2, '.', ''), '0'), '.')); ?>"></td>
                        <td class="col-unit">
                            <select name="item_unit[]">
                                <?php $curUnit = in_array($it['unit'] ?? '', DOC_UNITS, true) ? $it['unit'] : doc_default_unit((string)$it['kind']); ?>
                                <?php foreach (DOC_UNITS as $u): ?>
                                    <option value="<?php echo $h($u); ?>" <?php echo $curUnit === $u ? 'selected' : ''; ?>><?php echo $h($u); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                        <td class="col-price"><input type="text" inputmode="decimal" name="item_price[]" value="<?php echo $h(is_array($formData) || $it['unit_net'] === '' ? $it['unit_net'] : number_format((float)$it['unit_net'], 2, '.', '')); ?>"></td>
                        <td class="col-gross"><input type="text" inputmode="decimal" name="item_gross[]" value="<?php echo $h(is_array($formData) || $it['unit_gross'] === '' ? $it['unit_gross'] : number_format((float)$it['unit_gross'], 2, '.', '')); ?>"></td>
                        <td class="col-disc"><input type="text" inputmode="decimal" name="item_disc[]" value="<?php echo $h(((float)$it['discount_pct']) > 0 || is_array($formData) ? rtrim(rtrim(number_format((float)$it['discount_pct'], 2, '.', ''), '0'), '.') : ''); ?>" placeholder="0"></td>
                        <td class="col-vat">
                            <select name="item_vat[]">
                                <?php foreach (DOC_VAT_RATES as $rate): ?>
                                    <option value="<?php echo $rate; ?>" <?php echo (int)round((float)$it['vat_rate']) === $rate ? 'selected' : ''; ?>><?php echo $rate; ?>%</option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                        <td class="col-sum js-gross">0,00</td>
                        <td class="col-del"><button type="button" class="settings-btn settings-btn-danger js-del" title="Usuń pozycję">×</button></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <button type="button" class="settings-btn" id="addRow">+ Dodaj pozycję</button>
        <div class="docs-sums">
            <div class="docs-disc-doc"><label for="discount_pct">Rabat na cały dokument (%):</label>
                <input id="discount_pct" type="text" inputmode="decimal" name="discount_pct" value="<?php echo $h(((float)($doc['discount_pct'] ?? 0)) > 0 ? rtrim(rtrim(number_format((float)$doc['discount_pct'], 2, '.', ''), '0'), '.') : ''); ?>" placeholder="0">
            </div>
            <div>Razem netto: <span id="totalNet">0,00</span></div>
            <div>VAT: <span id="totalVat">0,00</span></div>
            <div class="docs-total">Razem brutto: <span id="grandTotal">0,00</span></div>
        </div>
    </section>

    </fieldset>
</form>

<?php
// pole Uwag należy do formularza zapisu (docForm) nawet, gdy stoi poza nim w zakładce
ob_start();
?>
<div class="settings-field settings-field-wide">
    <label for="notes">Uwagi (drukowane na dokumencie)</label>
    <textarea id="notes" name="notes" form="docForm" rows="3" <?php echo $locked ? 'disabled' : ''; ?>><?php echo $h($doc['notes']); ?></textarea>
</div>
<?php $notesField = ob_get_clean(); ?>

<?php if ($id > 0): ?>
<?php
// ostatnia wysyłka e-mailem (wpis w audycie: "NUMER -> adres"; sukces albo błąd)
$lastMail = null;
$mailPrefix = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], (string)$doc['number']) . ' -> %';
$stmt = $conn->prepare("SELECT sys_submiter, sys_createdate, process, value FROM audit WHERE process IN ('dokument_email', 'dokument_email_blad') AND value LIKE ? ORDER BY sys_id DESC LIMIT 1");
$stmt->bind_param('s', $mailPrefix);
$stmt->execute();
$lastMail = $stmt->get_result()->fetch_assoc();
$stmt->close();
?>
<?php
$slotLink = null;
if ($isQuote && !empty($doc['slot_id'])) {
    $stmt = $conn->prepare('SELECT slot_id, slot_date, slot_time_start, slot_time_end, mechanic_id FROM calendar_slots WHERE slot_id = ?');
    $sl = (int)$doc['slot_id'];
    $stmt->bind_param('i', $sl);
    $stmt->execute();
    $slotLink = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}
?>
<section class="settings-card docs-tabs" id="docsTabs">
    <div class="docs-tablist" role="tablist">
        <button type="button" class="docs-tab" role="tab" data-tab="mail">Wysyłka e-mail</button>
        <?php if ($isQuote): ?><button type="button" class="docs-tab" role="tab" data-tab="reserve">Rezerwacja w kalendarzu</button><?php endif; ?>
        <button type="button" class="docs-tab" role="tab" data-tab="notes">Uwagi i akcje</button>
        <button type="button" class="docs-tab" role="tab" data-tab="decision">Decyzja i usuwanie</button>
    </div>

    <div class="docs-tabpanel" role="tabpanel" data-panel="mail" hidden>
        <form method="post" action="backend/send_email.php" class="docs-email-box" onsubmit="return confirm('Wysłać dokument e-mailem do klienta?');">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="document_id" value="<?php echo (int)$id; ?>">
            <label for="to_email">Wyślij klientowi e-mailem:</label>
            <input id="to_email" type="email" name="to_email" value="<?php echo $h($doc['email'] ?? ''); ?>" maxlength="255" placeholder="adres e-mail klienta">
            <button type="submit" class="settings-btn">Wyślij e-mailem</button>
        </form>
        <div class="docs-lastmail">
            <?php if ($lastMail): ?>
                <?php $mailTo = (string)substr((string)$lastMail['value'], strlen((string)$doc['number']) + 4); ?>
                Ostatnia wysyłka: <strong><?php echo $h($lastMail['sys_createdate']); ?></strong>,
                wysłał(a): <strong><?php echo $h($lastMail['sys_submiter']); ?></strong>,
                do: <strong><?php echo $h($mailTo); ?></strong>
                <?php if ($lastMail['process'] === 'dokument_email_blad'): ?><span class="docs-badge docs-badge-expired">nieudana</span><?php endif; ?>
            <?php else: ?>
                <span class="docs-muted">Ten dokument nie był jeszcze wysyłany e-mailem.</span>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($isQuote): ?>
    <div class="docs-tabpanel" role="tabpanel" data-panel="reserve" hidden>
        <div class="docs-reserve-box">
            <strong>Rezerwacja w kalendarzu:</strong>
            <?php if ($slotLink): ?>
                <a href="../table/reservation_details.php?slot_id=<?php echo (int)$slotLink['slot_id']; ?>">REQ<?php echo str_pad((string)(int)$slotLink['slot_id'], 7, '0', STR_PAD_LEFT); ?></a>
                <span><?php echo $h($slotLink['slot_date']); ?>, <?php echo $h(substr($slotLink['slot_time_start'], 0, 5)); ?>–<?php echo $h(substr($slotLink['slot_time_end'], 0, 5)); ?></span>
            <?php else: ?>
                <span class="docs-muted">brak</span>
            <?php endif; ?>
            <?php if (!$locked): ?>
                <button type="button" class="settings-btn" id="openReserve" data-replace="<?php echo $slotLink ? '1' : '0'; ?>"><?php echo $slotLink ? 'Zmień termin' : 'Znajdź termin i zarezerwuj'; ?></button>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

    <div class="docs-tabpanel" role="tabpanel" data-panel="notes" hidden>
        <?php echo $notesField; ?>

        <?php if ($related || $reservations || $derived): ?>
            <div class="docs-related">
                <?php if ($derived): ?>
                    <div>Wykonane prace z tej wyceny:
                        <ul><?php foreach ($derived as $d): ?><li><a href="edit.php?id=<?php echo (int)$d['document_id']; ?>"><?php echo $h($d['number']); ?></a></li><?php endforeach; ?></ul>
                    </div>
                <?php endif; ?>
                <?php if ($related): ?>
                    <div>Inne dokumenty tego auta:
                        <ul><?php foreach ($related as $d): ?><li><a href="edit.php?id=<?php echo (int)$d['document_id']; ?>"><?php echo $h($d['number']); ?></a> – <?php echo $h($d['doc_date']); ?>, <?php echo $h(doc_money($d['total'])); ?></li><?php endforeach; ?></ul>
                    </div>
                <?php endif; ?>
                <?php if ($reservations): ?>
                    <div>Rezerwacje tego auta:
                        <ul><?php foreach ($reservations as $r): ?><li><a href="../table/reservation_details.php?slot_id=<?php echo (int)$r['slot_id']; ?>">REQ<?php echo str_pad((string)(int)$r['slot_id'], 7, '0', STR_PAD_LEFT); ?></a> – <?php echo $h($r['slot_date']); ?> <?php echo $h(substr($r['slot_time_start'], 0, 5)); ?> <?php echo $h($r['reservation_title']); ?></li><?php endforeach; ?></ul>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="docs-tab-actions">
            <a href="print.php?id=<?php echo (int)$id; ?>" target="_blank" rel="noopener" class="settings-btn">Drukuj</a>
            <?php if ($isQuote): ?>
                <a href="edit.php?type=<?php echo DOC_TYPE_WORK_DONE; ?>&amp;from=<?php echo (int)$id; ?>" class="settings-btn"<?php echo $derived ? ' onclick="return confirm(\'Z tej wyceny powstały już wykonane prace. Utworzyć kolejną kopię?\');"' : ''; ?>>Przekształć w wykonane prace</a>
            <?php endif; ?>
            <?php if ($isAdmin): ?>
                <form method="post" action="backend/set_status.php" onsubmit="return confirm('Zmienić status dokumentu?');">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="document_id" value="<?php echo (int)$id; ?>">
                    <input type="hidden" name="status" value="<?php echo $locked ? DOC_STATUS_DRAFT : DOC_STATUS_FINAL; ?>">
                    <button type="submit" class="settings-btn settings-btn-lock"><?php echo $locked ? 'Odblokuj edycję' : 'Zablokuj edycję'; ?></button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <div class="docs-tabpanel" role="tabpanel" data-panel="decision" hidden>
        <?php if ($isQuote && !$locked): ?>
            <form method="post" action="backend/set_decision.php" class="docs-decision-box">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="document_id" value="<?php echo (int)$id; ?>">
                <label for="decision">Decyzja klienta:</label>
                <select id="decision" name="decision">
                    <?php foreach (DOC_DECISIONS as $d): ?>
                        <option value="<?php echo $d; ?>" <?php echo ($doc['decision'] ?? 'pending') === $d ? 'selected' : ''; ?>><?php echo $h(doc_decision_label($d)); ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if (($doc['decision'] ?? 'pending') === DOC_DECISION_PENDING && $doc['valid_until'] && $doc['valid_until'] < $today): ?><span class="docs-badge docs-badge-expired">wygasła (po terminie ważności)</span><?php endif; ?>
                <button type="submit" class="settings-btn">Zapisz decyzję</button>
            </form>
        <?php endif; ?>
        <?php if (!$locked): ?>
            <form method="post" action="backend/delete_document.php" class="docs-delete-form" onsubmit="return confirm('Usunąć ten dokument? Tej operacji nie można cofnąć.');">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="document_id" value="<?php echo (int)$id; ?>">
                <button type="submit" class="settings-btn settings-btn-danger">Skasuj</button>
            </form>
        <?php elseif (!$isQuote): ?>
            <p class="docs-muted">Brak dostępnych akcji (dokument jest zablokowany).</p>
        <?php endif; ?>
        <?php if ($locked && $isQuote): ?><p class="docs-muted">Dokument jest zablokowany – decyzji i usunięcia nie można zmienić.</p><?php endif; ?>
    </div>
</section>
<?php else: ?>
<section class="settings-card"><?php echo $notesField; ?></section>
<?php endif; ?>

<div class="settings-form-actions settings-form-actions-split docs-main-actions">
    <a href="index.php" class="settings-btn">Powrót do listy</a>
    <div class="settings-form-actions-group">
        <?php if (!$locked): ?><button type="submit" form="docForm" class="settings-btn settings-btn-primary">Zapisz</button><?php endif; ?>
    </div>
</div>

<script>
(function () {
    var box = document.getElementById('docsTabs');
    if (!box) { return; }
    var tabs = box.querySelectorAll('.docs-tab'), panels = box.querySelectorAll('.docs-tabpanel');
    function show(name) {
        tabs.forEach(function (t) { var on = t.dataset.tab === name; t.classList.toggle('is-active', on); t.setAttribute('aria-selected', on ? 'true' : 'false'); });
        panels.forEach(function (p) { p.hidden = p.dataset.panel !== name; });
        try { sessionStorage.setItem('docsTab', name); } catch (e) {}
    }
    tabs.forEach(function (t) { t.addEventListener('click', function () { show(t.dataset.tab); }); });
    var saved = 'mail';
    try { saved = sessionStorage.getItem('docsTab') || 'mail'; } catch (e) {}
    show(box.querySelector('[data-tab="' + saved + '"]') ? saved : 'mail');
})();
</script>

<?php if ($id > 0): ?>
<div class="details-meta">
    <div>Utworzono: <strong><?php echo $h($doc['sys_createdate'] ?? ''); ?></strong> przez <strong><?php echo $h($doc['sys_submiter'] ?? '-'); ?></strong></div>
    <div>Ostatnia aktualizacja: <strong><?php echo $h($doc['sys_updatedate'] ?? ''); ?></strong> przez <strong><?php echo $h($doc['sys_updatedby'] ?? '-'); ?></strong></div>
</div>
<?php endif; ?>

<?php if ($id > 0 && $isQuote && !$locked): ?>
<div class="rsv-overlay" id="rsvOverlay" hidden>
    <div class="rsv-modal" role="dialog" aria-modal="true" aria-labelledby="rsvTitle">
        <div class="rsv-head">
            <h2 id="rsvTitle">Wybierz termin rezerwacji</h2>
            <button type="button" class="rsv-close" id="rsvClose" aria-label="Zamknij">×</button>
        </div>
        <div class="rsv-chips" id="rsvChips"></div>
        <div class="rsv-body">
            <div class="rsv-month">
                <div class="rsv-month-nav">
                    <button type="button" class="settings-btn" id="rsvPrev" aria-label="Poprzedni miesiąc">‹</button>
                    <strong id="rsvMonthLabel"></strong>
                    <button type="button" class="settings-btn" id="rsvNext" aria-label="Następny miesiąc">›</button>
                </div>
                <div class="rsv-dow"><span>Pn</span><span>Wt</span><span>Śr</span><span>Cz</span><span>Pt</span></div>
                <div class="rsv-grid" id="rsvGrid"></div>
                <div class="rsv-legend">
                    <span><i class="rsv-dot rsv-free"></i> dużo wolnego</span>
                    <span><i class="rsv-dot rsv-some"></i> mało</span>
                    <span><i class="rsv-dot rsv-full"></i> brak</span>
                </div>
            </div>
            <div class="rsv-day">
                <div class="rsv-day-head" id="rsvDayHead">Wybierz dzień z kalendarza</div>
                <div class="rsv-timeline" id="rsvTimeline"></div>
                <p class="settings-hint" id="rsvHint" hidden>Zaznacz myszą (lub palcem) wolny przedział u wybranego mechanika, albo wpisz godziny poniżej.</p>
            </div>
        </div>
        <form class="rsv-foot" id="rsvForm">
            <div class="rsv-summary" id="rsvSummary">Nie wybrano terminu.</div>
            <label>Od <input type="time" id="rsvStart" step="1800" required></label>
            <label>Do <input type="time" id="rsvEnd" step="1800" required></label>
            <button type="submit" class="settings-btn settings-btn-primary" id="rsvSubmit" disabled>Zarezerwuj</button>
        </form>
        <div class="rsv-error" id="rsvError" role="alert" hidden></div>
    </div>
</div>
<script>window.RSV = {documentId: <?php echo (int)$id; ?>, csrf: <?php echo json_encode(csrf_token()); ?>};</script>
<script src="reservation.js?v=<?php echo filemtime(__DIR__ . '/reservation.js'); ?>"></script>
<?php endif; ?>
<script src="documents.js?v=<?php echo filemtime(__DIR__ . '/documents.js'); ?>"></script>
<?php include __DIR__ . '/_footer.php'; ?>
