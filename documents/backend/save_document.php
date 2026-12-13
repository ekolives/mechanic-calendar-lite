<?php
require_once __DIR__ . '/../_bootstrap.php';
require_post();

$id = (int)($_POST['document_id'] ?? 0);
$type = (int)($_POST['doc_type'] ?? 0);
$back = $id > 0 ? '../edit.php?id=' . $id : '../edit.php?type=' . $type;

if ($type !== DOC_TYPE_QUOTE && $type !== DOC_TYPE_WORK_DONE) {
    fail_redirect('Nieprawidłowy typ dokumentu.', '../index.php');
}

$fail = static function (string $message) use ($back): void {
    $fields = ['doc_date', 'valid_until', 'customer_name', 'phone', 'email', 'nip', 'address', 'vin', 'plate',
        'make_model', 'odometer', 'notes', 'source_document_id', 'item_kind', 'item_desc', 'item_qty', 'item_unit', 'item_price', 'item_gross', 'price_mode', 'item_vat', 'item_disc', 'discount_pct'];
    $token = bin2hex(random_bytes(16));
    $_SESSION['document_form'][$token] = array_intersect_key($_POST, array_flip($fields));
    fail_redirect($message, $back . '&form=' . $token);
};

$docDate = (string)($_POST['doc_date'] ?? '');
$validUntil = (string)($_POST['valid_until'] ?? '');
$customer = trim((string)($_POST['customer_name'] ?? ''));
$phone = trim((string)($_POST['phone'] ?? ''));
$email = trim((string)($_POST['email'] ?? ''));
$nip = trim((string)($_POST['nip'] ?? ''));
$address = trim((string)($_POST['address'] ?? ''));
$vin = trim((string)($_POST['vin'] ?? ''));
$plate = trim((string)($_POST['plate'] ?? ''));
$makeModel = trim((string)($_POST['make_model'] ?? ''));
$odometer = trim((string)($_POST['odometer'] ?? ''));
$notes = trim((string)($_POST['notes'] ?? ''));
$sourceId = (int)($_POST['source_document_id'] ?? 0);

// NIP: dokładnie 10 cyfr; VIN: dokładnie 17 znaków (litery i cyfry) zapisywany wielkimi literami. Oba pola są opcjonalne.
if ($nip !== '') {
    $nip = doc_clean_nip($nip);
    if (strlen($nip) !== 10) {
        $fail('NIP musi składać się z dokładnie 10 cyfr.');
    }
}
if ($vin !== '') {
    $vin = doc_clean_vin($vin);
    if (!preg_match('/^[A-Z0-9]{17}$/', $vin)) {
        $fail('VIN musi mieć dokładnie 17 znaków (tylko litery i cyfry).');
    }
}

if (!is_valid_date($docDate)) {
    $fail('Nieprawidłowa data dokumentu.');
}
if ($type === DOC_TYPE_QUOTE) {
    if ($validUntil !== '' && !is_valid_date($validUntil)) {
        $fail('Nieprawidłowa data ważności.');
    }
    if ($validUntil === '') {
        $validUntil = date('Y-m-d', strtotime($docDate . ' +' . doc_validity_days(doc_settings($conn)) . ' days'));
    }
} else {
    $validUntil = '';
}
if ($customer === '') {
    $fail('Nazwa klienta jest wymagana.');
}
if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $fail('Nieprawidłowy adres e-mail.');
}
$limits = ['customer' => [$customer, 255], 'telefon' => [$phone, 50], 'e-mail' => [$email, 255], 'NIP' => [$nip, 20], 'adres' => [$address, 255],
    'VIN' => [$vin, 50], 'nr rejestracyjny' => [$plate, 50], 'marka/model' => [$makeModel, 255], 'przebieg' => [$odometer, 50], 'uwagi' => [$notes, 5000]];
foreach ($limits as $label => [$val, $max]) {
    if (mb_strlen($val, 'UTF-8') > $max) {
        $fail("Pole „{$label}” jest za długie (maks. {$max} znaków).");
    }
}

// pozycje
$kinds = (array)($_POST['item_kind'] ?? []);
$descs = (array)($_POST['item_desc'] ?? []);
$qtys = (array)($_POST['item_qty'] ?? []);
$units = (array)($_POST['item_unit'] ?? []);
$prices = (array)($_POST['item_price'] ?? []);
$priceMode = (($_POST['price_mode'] ?? 'net') === 'gross') ? 'gross' : 'net';
if ($priceMode === 'gross') {
    $prices = (array)($_POST['item_gross'] ?? []); // w trybie brutto użytkownik wpisuje cenę brutto, netto jest wyliczane
}
$vats = (array)($_POST['item_vat'] ?? []);
$discs = (array)($_POST['item_disc'] ?? []);
$docDiscRaw = trim((string)($_POST['discount_pct'] ?? ''));
$docDisc = $docDiscRaw === '' ? 0.0 : doc_parse_number($docDiscRaw);
if ($docDisc === null || $docDisc < 0 || $docDisc > 100) {
    $fail('Rabat na dokument musi być z zakresu 0–100%.');
}
$docDisc = round($docDisc, 2);
$items = [];
$totalNet = 0.0;
$total = 0.0;
foreach ($descs as $i => $d) {
    $desc = trim((string)$d);
    $qtyRaw = trim((string)($qtys[$i] ?? ''));
    $priceRaw = trim((string)($prices[$i] ?? ''));
    if ($desc === '' && $priceRaw === '') {
        continue; // pusty wiersz
    }
    if ($desc === '') {
        $fail('Pozycja z ceną musi mieć opis.');
    }
    if (mb_strlen($desc, 'UTF-8') > 255) {
        $fail('Opis pozycji jest za długi (maks. 255 znaków).');
    }
    $qty = $qtyRaw === '' ? 1.0 : doc_parse_number($qtyRaw);
    $price = $priceRaw === '' ? 0.0 : doc_parse_number($priceRaw);
    if ($qty === null || $qty <= 0 || $qty > 99999999) {
        $fail('Nieprawidłowa ilość w pozycji „' . $desc . '”.');
    }
    if ($price === null || $price < 0 || $price > 9999999999) {
        $fail('Nieprawidłowa cena w pozycji „' . $desc . '”.');
    }
    $vat = doc_parse_number($vats[$i] ?? DOC_DEFAULT_VAT);
    if ($vat === null || !in_array((int)$vat, DOC_VAT_RATES, true)) {
        $fail('Nieprawidłowa stawka VAT w pozycji „' . $desc . '”.');
    }
    $kind = (($kinds[$i] ?? '') === 'part') ? 'part' : 'labor';
    $unit = (string)($units[$i] ?? '');
    if (!in_array($unit, DOC_UNITS, true)) {
        $unit = doc_default_unit($kind);
    }
    $discRaw = trim((string)($discs[$i] ?? ''));
    $disc = $discRaw === '' ? 0.0 : doc_parse_number($discRaw);
    if ($disc === null || $disc < 0 || $disc > 100) {
        $fail('Rabat w pozycji „' . $desc . '” musi być z zakresu 0–100%.');
    }
    $disc = round($disc, 2);
    $qty = round($qty, 2);
    $price = round($price, 2);
    if ($priceMode === 'gross') {
        $unitGross = $price;
        $unitNet = round($price / (1 + $vat / 100), 2);
        [$lineNet, $lineGross] = doc_line_amounts_gross($qty, $unitGross, (float)$vat, $disc);
        // sumy dokumentu: rabat na całość nakładany osobno na każdą pozycję (od brutto, netto = brutto / (1 + VAT))
        [$finalNet, $finalGross] = doc_apply_doc_discount($lineGross, (float)$vat, $docDisc, 'gross');
    } else {
        $unitNet = $price;
        $unitGross = round($price * (1 + $vat / 100), 2);
        [$lineNet, $lineGross] = doc_line_amounts($qty, $unitNet, (float)$vat, $disc);
        // sumy dokumentu: rabat na całość nakładany osobno na każdą pozycję (VAT liczony od zaokrąglonej netto pozycji)
        [$finalNet, $finalGross] = doc_apply_doc_discount($lineNet, (float)$vat, $docDisc);
    }
    $items[] = [$kind, $desc, $unit, $qty, $unitNet, $unitGross, (float)$vat, $disc, $lineNet, $lineGross];
    $totalNet += $finalNet;
    $total += $finalGross;
}
if (!$items) {
    $fail('Dodaj co najmniej jedną pozycję.');
}
$totalNet = round($totalNet, 2);
$total = round($total, 2);
if ($total > 9999999999) {
    $fail('Suma dokumentu jest zbyt duża.');
}

$vinNorm = doc_normalize($vin);
$phoneNorm = doc_normalize_phone($phone);
$plateNorm = doc_normalize($plate);
$user = (string)$userName;
$validParam = $validUntil === '' ? null : $validUntil;
$sourceParam = $sourceId > 0 ? $sourceId : null;

$conn->begin_transaction();
try {
    if ($id > 0) {
        // typ i numer dokumentu się nie zmieniają
        $chk = $conn->prepare('SELECT status FROM documents WHERE document_id = ? AND doc_type = ? FOR UPDATE');
        $chk->bind_param('ii', $id, $type);
        $chk->execute();
        $cur = $chk->get_result()->fetch_assoc();
        $chk->close();
        if (!$cur) {
            throw new RuntimeException('Nie znaleziono dokumentu.');
        }
        if ($cur['status'] !== DOC_STATUS_DRAFT) {
            throw new DomainException('Dokument jest zatwierdzony - najpierw zmień status na „Szkic”.');
        }

        $stmt = $conn->prepare('UPDATE documents SET sys_updatedby = ?, doc_date = ?, valid_until = ?, customer_name = ?, phone = ?, phone_norm = ?, email = ?, nip = ?, address = ?,
            vin = ?, vin_norm = ?, plate = ?, plate_norm = ?, make_model = ?, odometer = ?, notes = ?, discount_pct = ?, price_mode = ?, total_net = ?, total = ? WHERE document_id = ?');
        $stmt->bind_param(str_repeat('s', 16) . 'dsddi', $user, $docDate, $validParam, $customer, $phone, $phoneNorm, $email, $nip, $address,
            $vin, $vinNorm, $plate, $plateNorm, $makeModel, $odometer, $notes, $docDisc, $priceMode, $totalNet, $total, $id);
        $stmt->execute();
        $stmt->close();

        $del = $conn->prepare('DELETE FROM document_items WHERE document_id = ?');
        $del->bind_param('i', $id);
        $del->execute();
        $del->close();
        $action = 'edycja';
    } else {
        $number = doc_next_number($conn, $type, $docDate);
        $stmt = $conn->prepare('INSERT INTO documents (sys_submiter, sys_updatedby, doc_type, `number`, doc_date, valid_until, customer_name, phone, phone_norm, email, nip, address,
            vin, vin_norm, plate, plate_norm, make_model, odometer, notes, discount_pct, price_mode, total_net, total, source_document_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $stmt->bind_param('ssi' . str_repeat('s', 16) . 'dsddi', $user, $user, $type, $number, $docDate, $validParam, $customer, $phone, $phoneNorm, $email, $nip, $address,
            $vin, $vinNorm, $plate, $plateNorm, $makeModel, $odometer, $notes, $docDisc, $priceMode, $totalNet, $total, $sourceParam);
        $stmt->execute();
        $id = (int)$conn->insert_id;
        $stmt->close();
        $action = 'utworzenie';
    }

    $ins = $conn->prepare('INSERT INTO document_items (document_id, kind, description, unit, qty, unit_net, unit_gross, vat_rate, discount_pct, line_net, line_gross, sort) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
    $bump = ($action === 'utworzenie') ? 1 : 0; // licznik użyć rośnie tylko przy nowym dokumencie, nie przy edycji
    $sug = $conn->prepare('INSERT INTO item_suggestions (description, kind, last_net, last_vat, use_count, last_used) VALUES (?,?,?,?,1,NOW())
        ON DUPLICATE KEY UPDATE kind = VALUES(kind), last_net = VALUES(last_net), last_vat = VALUES(last_vat), use_count = use_count + ' . $bump . ', last_used = NOW()');
    foreach ($items as $sort => [$kind, $desc, $unit, $qty, $unitNet, $unitGross, $vat, $disc, $lineNet, $lineGross]) {
        $ins->bind_param('isssdddddddi', $id, $kind, $desc, $unit, $qty, $unitNet, $unitGross, $vat, $disc, $lineNet, $lineGross, $sort);
        $ins->execute();
        $sug->bind_param('ssdd', $desc, $kind, $unitNet, $vat);
        $sug->execute();
    }
    $ins->close();
    $sug->close();
    $conn->commit();
} catch (DomainException $e) {
    $conn->rollback();
    $fail($e->getMessage());
} catch (Throwable $e) {
    $conn->rollback();
    error_log('save_document: ' . $e->getMessage());
    $fail('Nie udało się zapisać dokumentu.');
}

$num = $conn->query('SELECT `number` FROM documents WHERE document_id = ' . (int)$id)->fetch_assoc()['number'] ?? $id;
audit_log($conn, $user, 'dokument_' . $action, $num);
flash_set('settings_ok', 'Zapisano dokument ' . $num . '.');
header('Location: ../edit.php?id=' . $id);
exit;
