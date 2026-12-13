<?php
/**
 * JSON dla graficznego wyboru terminu (okno "Rezerwacja w kalendarzu" w edycji wyceny).
 *   ?kind=month&month=YYYY-MM[&mechanic_id=N]  - zajętość dni miesiąca (wolne / wszystkie minuty)
 *   ?kind=day&date=YYYY-MM-DD[&mechanic_id=N]  - oś czasu dnia: mechanicy, godziny pracy, rezerwacje
 * Tylko mechanicy dostępni dla zalogowanego użytkownika (permissions).
 */
require_once __DIR__ . '/../_bootstrap.php';
require_once __DIR__ . '/../../sys-backend/reservations_lib.php';
header('Content-Type: application/json; charset=utf-8');

$ids = permitted_mechanic_ids($conn, (int)$userId);
$only = (int)($_GET['mechanic_id'] ?? 0);
if ($only > 0) {
    $ids = in_array($only, $ids, true) ? [$only] : [];
}

$kind = (string)($_GET['kind'] ?? '');
if ($kind === 'month') {
    $month = (string)($_GET['month'] ?? date('Y-m'));
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
        $month = date('Y-m');
    }
    $mechs = [];
    foreach (res_mechanics($conn, permitted_mechanic_ids($conn, (int)$userId)) as $m) {
        $mechs[] = ['id' => $m['id'], 'name' => $m['name'], 'color' => $m['color']];
    }
    echo json_encode(['month' => $month, 'today' => date('Y-m-d'), 'mechanics' => $mechs,
        'days' => res_availability_month($conn, $ids, $month)], JSON_UNESCAPED_UNICODE);
} elseif ($kind === 'day') {
    echo json_encode(res_availability_day($conn, $ids, (string)($_GET['date'] ?? '')), JSON_UNESCAPED_UNICODE);
} else {
    http_response_code(400);
    echo '{}';
}
