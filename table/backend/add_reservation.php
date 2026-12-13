<?php
require_once __DIR__ . '/../../sys-backend/session_config.php';
require_once __DIR__ . '/../../sys-backend/db_connect.php';
require_once  __DIR__ . '/../../sys-backend/audit.php';
require_once __DIR__ . '/../../sys-backend/reservations_lib.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Nowa rezerwacja (logika wspólna z wyceną: sys-backend/reservations_lib.php)
    if (isset($_POST['reservation']) && is_array($_POST['reservation']) && empty($_POST['reservation']['slot_id'])) {
        $r = $_POST['reservation'];
        $result = reservation_create($conn, (int)$userId, (string)$userName, [
            'mechanic_id' => $r['mechanic_id'] ?? 0,
            'slot_date' => $r['slot_date'] ?? '',
            'slot_start' => $r['slot_start'] ?? '',
            'slot_time_end' => $r['slot_time_end'] ?? '',
            'title' => $r['title'] ?? '',
            'reservation_description' => $r['reservation_description'] ?? '',
            'phone' => $r['phone'] ?? '',
            'nip' => $r['nip'] ?? '',
            'vin' => $r['vin'] ?? '',
            'plate' => $r['plate'] ?? '',
        ]);
        if ($result['ok']) {
            $_SESSION['reservation_success'] = $result['message'];
        } else {
            $_SESSION['reservation_error'] = $result['message'];
        }
    }
}
//echo "<br>Error Message: " . ($_SESSION['reservation_error'] ?? 'No errors');
safe_referer_redirect('../index.php');
?>
