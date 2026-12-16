<?php
require_once __DIR__ . '/../_bootstrap.php';
require_admin();
/** @var mysqli $conn */
/** @var string $userName */
require_post();



$back = '../../settings/index.php?tab=5&section=documents';
$text = ['company_name' => 255, 'company_address' => 255, 'company_nip' => 30, 'company_phone' => 50, 'company_email' => 255, 'company_footer' => 2000];
foreach ($text as $key => $max) {
    $val = trim((string)($_POST[$key] ?? ''));
    if (mb_strlen($val, 'UTF-8') > $max) {
        fail_redirect('Pole jest za długie (' . $key . ', maks. ' . $max . ' znaków).', $back);
    }
    if ($key === 'company_email' && $val !== '' && !filter_var($val, FILTER_VALIDATE_EMAIL)) {
        fail_redirect('Nieprawidłowy adres e-mail firmy.', $back);
    }
    if ($key === 'company_nip' && $val !== '') {
        $val = doc_clean_nip($val);
        if (strlen($val) !== 10) {
            fail_redirect('NIP firmy musi składać się z dokładnie 10 cyfr.', $back);
        }
    }
    $text[$key] = $val;
}
$privacy = trim((string)($_POST['privacy_text'] ?? ''));
if (mb_strlen($privacy, 'UTF-8') > 20000) {
    fail_redirect('Polityka prywatności jest za długa (maks. 20000 znaków).', $back);
}
$printRodo = !empty($_POST['print_rodo']) ? '1' : '0';
$days = (int)($_POST['validity_days'] ?? DOC_DEFAULT_VALIDITY_DAYS);
if ($days < 1 || $days > 365) {
    fail_redirect('Ważność wyceny musi mieścić się w zakresie 1–365 dni.', $back);
}

// logo: tylko rastrowe formaty, weryfikowane po zawartości (nie po rozszerzeniu); SVG odrzucamy (możliwy skrypt)
$logo = null;
$removeLogo = !empty($_POST['remove_logo']);
if (!empty($_FILES['logo']) && $_FILES['logo']['error'] !== UPLOAD_ERR_NO_FILE) {
    $f = $_FILES['logo'];
    if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
        fail_redirect('Nie udało się wgrać logo.', $back);
    }
    if ($f['size'] > 500 * 1024) {
        fail_redirect('Logo jest za duże (maks. 500 KB).', $back);
    }
    $bytes = file_get_contents($f['tmp_name']);
    $info = @getimagesizefromstring($bytes);
    $allowed = [IMAGETYPE_PNG => 'image/png', IMAGETYPE_JPEG => 'image/jpeg', IMAGETYPE_GIF => 'image/gif', IMAGETYPE_WEBP => 'image/webp'];
    if (!$info || !isset($allowed[$info[2]])) {
        fail_redirect('Nieobsługiwany format logo (dozwolone: PNG, JPG, GIF, WebP).', $back);
    }
    $logo = 'data:' . $allowed[$info[2]] . ';base64,' . base64_encode($bytes);
}

foreach ($text as $key => $val) {
    doc_setting_set($conn, $key, $val);
}
doc_setting_set($conn, 'validity_days', (string)$days);
doc_setting_set($conn, 'privacy_text', $privacy);
doc_setting_set($conn, 'print_rodo', $printRodo);
if ($logo !== null) {
    doc_setting_set($conn, 'logo_data', $logo);
} elseif ($removeLogo) {
    doc_setting_set($conn, 'logo_data', '');
}

audit_log($conn, (string)$userName, 'dokumenty_ustawienia', 'zapis');
flash_set('settings_ok', 'Zapisano ustawienia dokumentów.');
header('Location: ' . $back);
exit;
