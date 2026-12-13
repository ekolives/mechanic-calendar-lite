<?php
/**
 * Wspólna logika rezerwacji w kalendarzu: tworzenie rezerwacji (jedna ścieżka zapisu dla kalendarza i dla wyceny)
 * oraz obliczanie zajętości (miesiąc / dzień) do graficznego wyboru terminu.
 * Dołączać po db_connect.php.
 */
require_once __DIR__ . '/audit.php';
require_once __DIR__ . '/mailer.php';

/**
 * Tworzy rezerwację. Walidacja godzin pracy mechanika, kolizji i uprawnień oraz powiadomienia e-mail
 * są takie same jak w kalendarzu (table/backend/add_reservation.php używa tej funkcji).
 *
 * @param array $r klucze: mechanic_id, slot_date, slot_start, slot_time_end, title, reservation_description,
 *                 phone, nip, vin, plate, odometer (opcjonalnie)
 * @return array{ok: bool, message: string, slot_id: int}
 */
function reservation_create(mysqli $conn, int $userId, string $userName, array $r): array
{
    $fail = static fn(string $m): array => ['ok' => false, 'message' => $m, 'slot_id' => 0];

    $mechanicId = (int)($r['mechanic_id'] ?? 0);
    $slotDate = (string)($r['slot_date'] ?? '');
    $slotStart = (string)($r['slot_start'] ?? '');
    $slotEnd = (string)($r['slot_time_end'] ?? '');
    $title = trim((string)($r['title'] ?? ''));
    $reservation_description = trim((string)($r['reservation_description'] ?? ''));
    $phone = trim((string)($r['phone'] ?? ''));
    $nip = trim((string)($r['nip'] ?? ''));
    $vin = trim((string)($r['vin'] ?? ''));
    $plate = trim((string)($r['plate'] ?? ''));
    // calendar_slots.odometer jest liczbą całkowitą, a w dokumencie przebieg to tekst ("200 000", "200000 km"):
    // bierzemy same cyfry, a przy braku cyfr (lub wartości spoza zakresu int) zostawiamy pole puste
    $odometerDigits = preg_replace('/\D+/', '', (string)($r['odometer'] ?? '')) ?? '';
    $odometerParam = ($odometerDigits !== '' && strlen($odometerDigits) <= 9) ? (int)$odometerDigits : null;

    $mechanic = null;
    if ($mechanicId > 0) {
        $stmt = $conn->prepare('SELECT mechanic_name, work_start_time, work_end_time FROM mechanics WHERE mechanic_id = ?');
        $stmt->bind_param('i', $mechanicId);
        $stmt->execute();
        $mechanic = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    }

    if ($mechanicId > 0 && !user_can_access_mechanic($conn, $userId, $mechanicId)) {
        return $fail('Nie masz uprawnień do rezerwacji u tego mechanika.');
    }
    if ($slotDate !== '' && !is_valid_date($slotDate)) {
        return $fail('Nieprawidłowa data rezerwacji.');
    }
    if (!($mechanicId > 0 && $mechanic && $slotDate && $slotStart && $slotEnd)) {
        return $fail('Nieprawidłowe dane rezerwacji. Upewnij się, że wszystkie wymagane pola są wypełnione i poprawne.');
    }

    $workStart = DateTime::createFromFormat('H:i:s', $mechanic['work_start_time'] ?? '08:00:00') ?: DateTime::createFromFormat('H:i', substr($mechanic['work_start_time'] ?? '08:00:00', 0, 5));
    $workEnd = DateTime::createFromFormat('H:i:s', $mechanic['work_end_time'] ?? '16:00:00') ?: DateTime::createFromFormat('H:i', substr($mechanic['work_end_time'] ?? '16:00:00', 0, 5));
    $slotStartTime = DateTime::createFromFormat('H:i', $slotStart);
    $slotEndTime = DateTime::createFromFormat('H:i', $slotEnd);
    $state = 0;

    if (!($slotStartTime && $slotEndTime && $slotStartTime < $slotEndTime && $slotStartTime >= $workStart && $slotEndTime <= $workEnd)) {
        return $fail('Godzina rezerwacji musi mieścić się w godzinach pracy wybranego mechanika.');
    }

    $conflictStmt = $conn->prepare(
        'SELECT COUNT(*) AS conflict_count FROM calendar_slots
         WHERE mechanic_id = ? AND slot_date = ? AND slot_time_start < ? AND slot_time_end > ?'
    );
    $conflictStmt->bind_param('isss', $mechanicId, $slotDate, $slotEnd, $slotStart);
    $conflictStmt->execute();
    $conflictRow = $conflictStmt->get_result()->fetch_assoc();
    $conflictStmt->close();
    if (!empty($conflictRow['conflict_count'])) {
        return $fail('Wybrany termin jest już zajęty dla tego mechanika.');
    }

    $stmt = $conn->prepare(
        'INSERT INTO calendar_slots
            (mechanic_id, slot_date, slot_time_start, slot_time_end, reservation_title, reservation_description,
             reservation_phone, reservation_vin, reservation_plate, reservation_state, nip, odometer,
             sys_updatedby, sys_submiter, sys_createdate, sys_updatedate)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())'
    );
    $stmt->bind_param('issssssssiiiii', $mechanicId, $slotDate, $slotStart, $slotEnd, $title, $reservation_description,
        $phone, $vin, $plate, $state, $nip, $odometerParam, $userId, $userId);
    if (!$stmt->execute()) {
        $stmt->close();
        return $fail('Nie udało się zapisać rezerwacji.');
    }
    $slotId = (int)$conn->insert_id;
    $stmt->close();

    $audit_log_data = "mechanicId = $mechanicId,slotDate = $slotDate,slotStart = $slotStart,slotEnd = $slotEnd,title = $title,reservation_description = $reservation_description,phone = $phone,nip = $nip,vin = $vin,plate = $plate";
    audit_log($conn, $userName, 'Create reservation', $audit_log_data);

    // powiadomienie o stworzonej rezerwacji
    $notifyStmt = $conn->prepare(
        "SELECT u.user_login, u.user_email
         FROM permissions p
         INNER JOIN users u ON u.user_id = p.user_id
         WHERE p.mechanic_id = ? AND p.status = 1 AND p.notification = 1 AND u.user_status = 1
           AND u.user_email IS NOT NULL AND u.user_email != ''"
    );
    $notifyStmt->bind_param('i', $mechanicId);
    $notifyStmt->execute();
    $notifyResult = $notifyStmt->get_result();

    $mechanicNameSafe = htmlspecialchars($mechanic['mechanic_name'] ?? '', ENT_QUOTES, 'UTF-8');
    $slotDateSafe = htmlspecialchars($slotDate, ENT_QUOTES, 'UTF-8');
    $slotStartSafe = htmlspecialchars($slotStart, ENT_QUOTES, 'UTF-8');
    $slotEndSafe = htmlspecialchars($slotEnd, ENT_QUOTES, 'UTF-8');
    $titleSafe = htmlspecialchars($title ?: '-', ENT_QUOTES, 'UTF-8');
    $descSafe = nl2br(htmlspecialchars($reservation_description ?: '-', ENT_QUOTES, 'UTF-8'));
    $phoneSafe = htmlspecialchars($phone ?: '-', ENT_QUOTES, 'UTF-8');
    $plateSafe = htmlspecialchars($plate ?: '-', ENT_QUOTES, 'UTF-8');
    $vinSafe = htmlspecialchars($vin ?: '-', ENT_QUOTES, 'UTF-8');
    $authorSafe = htmlspecialchars($userName ?: '-', ENT_QUOTES, 'UTF-8');

    $emailSubject = "Nowa rezerwacja: {$mechanic['mechanic_name']} ({$slotDate} {$slotStart}-{$slotEnd})";
    $emailHtmlBody = "
        <h3>Utworzono nową rezerwację w kalendarzu</h3>
        <table border='1' cellpadding='6' cellspacing='0' style='border-collapse: collapse; font-family: Arial, sans-serif;'>
            <tr><th align='left' style='background:#f2f2f2;'>Mechanik / Slot</th><td>{$mechanicNameSafe}</td></tr>
            <tr><th align='left' style='background:#f2f2f2;'>Data</th><td>{$slotDateSafe}</td></tr>
            <tr><th align='left' style='background:#f2f2f2;'>Godziny</th><td>{$slotStartSafe} – {$slotEndSafe}</td></tr>
            <tr><th align='left' style='background:#f2f2f2;'>Tytuł</th><td>{$titleSafe}</td></tr>
            <tr><th align='left' style='background:#f2f2f2;'>Opis</th><td>{$descSafe}</td></tr>
            <tr><th align='left' style='background:#f2f2f2;'>Telefon</th><td>{$phoneSafe}</td></tr>
            <tr><th align='left' style='background:#f2f2f2;'>Nr rejestracyjny</th><td>{$plateSafe}</td></tr>
            <tr><th align='left' style='background:#f2f2f2;'>VIN</th><td>{$vinSafe}</td></tr>
            <tr><th align='left' style='background:#f2f2f2;'>Utworzył(a)</th><td>{$authorSafe}</td></tr>
        </table>
    ";
    while ($notifyRow = $notifyResult->fetch_assoc()) {
        sendEmailNotification($conn, $notifyRow['user_email'], $notifyRow['user_login'], $emailSubject, $emailHtmlBody);
        audit_log($conn, $userName, 'Notification sent to ' . $notifyRow['user_email'], $audit_log_data);
    }
    $notifyStmt->close();

    return ['ok' => true, 'message' => 'Rezerwacja została pomyślnie dodana.', 'slot_id' => $slotId];
}

/** "HH:MM" lub "HH:MM:SS" -> minuty od północy. */
function res_to_min(string $time): int
{
    return (int)substr($time, 0, 2) * 60 + (int)substr($time, 3, 2);
}

/** Minuty od północy -> "HH:MM". */
function res_from_min(int $min): string
{
    return sprintf('%02d:%02d', intdiv($min, 60), $min % 60);
}

/** Mechanicy o podanych id (kolejność jak w kalendarzu). */
function res_mechanics(mysqli $conn, array $ids): array
{
    $ids = array_values(array_filter(array_map('intval', $ids)));
    if (!$ids) {
        return [];
    }
    $in = implode(',', $ids);
    $res = $conn->query("SELECT mechanic_id, mechanic_name, color, font_color, work_start_time, work_end_time
        FROM mechanics WHERE mechanic_id IN ($in) ORDER BY mechanic_sort ASC, mechanic_name ASC");
    $out = [];
    while ($res && ($m = $res->fetch_assoc())) {
        $ws = res_to_min((string)($m['work_start_time'] ?: '08:00:00'));
        $we = res_to_min((string)($m['work_end_time'] ?: '16:00:00'));
        if ($we <= $ws) {
            continue; // brak godzin pracy - mechanik nie przyjmuje rezerwacji
        }
        $out[(int)$m['mechanic_id']] = [
            'id' => (int)$m['mechanic_id'], 'name' => (string)$m['mechanic_name'],
            'color' => trim((string)$m['color']) ?: '#a855f7', 'font' => trim((string)$m['font_color']) ?: '#000000',
            'ws' => $ws, 'we' => $we,
        ];
    }
    return $out;
}

/**
 * Zajętość dni miesiąca (pon-pt) dla wybranych mechaników: [data => ['total' => min, 'free' => min]].
 * total = suma godzin pracy, free = total minus zajęte przez rezerwacje (w godzinach pracy).
 */
function res_availability_month(mysqli $conn, array $mechanicIds, string $month): array
{
    $mechs = res_mechanics($conn, $mechanicIds);
    $first = DateTime::createFromFormat('!Y-m-d', $month . '-01');
    if (!$first || !$mechs) {
        return [];
    }
    $from = $first->format('Y-m-d');
    $to = $first->format('Y-m-t');
    $in = implode(',', array_keys($mechs));
    $busy = [];
    $res = $conn->query("SELECT mechanic_id, slot_date, slot_time_start, slot_time_end FROM calendar_slots
        WHERE mechanic_id IN ($in) AND slot_date BETWEEN '$from' AND '$to'");
    while ($res && ($s = $res->fetch_assoc())) {
        $m = $mechs[(int)$s['mechanic_id']] ?? null;
        if (!$m) {
            continue;
        }
        $overlap = min(res_to_min($s['slot_time_end']), $m['we']) - max(res_to_min($s['slot_time_start']), $m['ws']);
        if ($overlap > 0) {
            $busy[$s['slot_date']] = ($busy[$s['slot_date']] ?? 0) + $overlap;
        }
    }
    $total = 0;
    foreach ($mechs as $m) {
        $total += $m['we'] - $m['ws'];
    }
    $days = [];
    for ($d = clone $first; $d->format('Y-m-d') <= $to; $d->modify('+1 day')) {
        if ((int)$d->format('N') > 5) {
            continue; // kalendarz pokazuje pon-pt
        }
        $key = $d->format('Y-m-d');
        $days[$key] = ['total' => $total, 'free' => max(0, $total - ($busy[$key] ?? 0))];
    }
    return $days;
}

/** Oś czasu jednego dnia: mechanicy (godziny pracy) i ich rezerwacje. */
function res_availability_day(mysqli $conn, array $mechanicIds, string $date): array
{
    $mechs = res_mechanics($conn, $mechanicIds);
    if (!is_valid_date($date) || !$mechs) {
        return ['date' => $date, 'mechanics' => []];
    }
    $in = implode(',', array_keys($mechs));
    $stmt = $conn->prepare("SELECT slot_id, mechanic_id, slot_time_start, slot_time_end, reservation_title
        FROM calendar_slots WHERE mechanic_id IN ($in) AND slot_date = ? ORDER BY slot_time_start");
    $stmt->bind_param('s', $date);
    $stmt->execute();
    $slots = [];
    $r = $stmt->get_result();
    while ($s = $r->fetch_assoc()) {
        $slots[(int)$s['mechanic_id']][] = [
            'id' => (int)$s['slot_id'], 'start' => res_from_min(res_to_min($s['slot_time_start'])),
            'end' => res_from_min(res_to_min($s['slot_time_end'])), 'title' => (string)$s['reservation_title'],
        ];
    }
    $stmt->close();
    $out = [];
    foreach ($mechs as $m) {
        $out[] = [
            'id' => $m['id'], 'name' => $m['name'], 'color' => $m['color'], 'font' => $m['font'],
            'start' => res_from_min($m['ws']), 'end' => res_from_min($m['we']), 'slots' => $slots[$m['id']] ?? [],
        ];
    }
    return ['date' => $date, 'mechanics' => $out];
}
