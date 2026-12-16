<?php
/**
 * Publiczna strona "Polityka prywatności" (bez logowania) - na nią kieruje link / kod QR z wydruku dokumentu.
 * Dane firmy i treść pochodzą z ustawień dokumentów w głównym panelu ustawień.
 */
// Strona publiczna: celowo bez session_config.php / db_connect.php (te wymagają zalogowania). Tylko odczyt ustawień firmy.
require_once __DIR__ . '/sys-backend/config.php';
require_once __DIR__ . '/sys-backend/documents_lib.php';

$conn = @new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    http_response_code(503);
    die('Strona chwilowo niedostępna.');
}
$conn->set_charset('utf8mb4');

$s = doc_settings($conn);
$e = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$text = trim((string)($s['privacy_text'] ?? ''));
if ($text === '') {
    $text = doc_privacy_default();
}
$name = trim((string)($s['company_name'] ?? ''));
$title = 'Polityka prywatności' . ($name !== '' ? ' – ' . $name : '');
?>
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title><?php echo $e($title); ?></title>
    <style>
        body { font: 16px/1.6 Arial, Helvetica, sans-serif; color: #111; background: #f5f5f5; margin: 0; }
        main { max-width: 760px; margin: 0 auto; padding: 24px 18px 48px; background: #fff; min-height: 100vh; box-sizing: border-box; }
        h1 { font-size: 26px; margin: 0 0 4px; }
        .sub { color: #555; margin: 0 0 22px; }
        .body { white-space: pre-line; }
        .contact { margin-top: 28px; padding: 14px 16px; border: 1px solid #ccc; border-radius: 6px; background: #fafafa; }
        .contact h2 { font-size: 16px; margin: 0 0 6px; }
    </style>
</head>
<body>
<main>
    <h1>Polityka prywatności</h1>
    <p class="sub"><?php echo $e($name); ?></p>
    <div class="body"><?php echo $e($text); ?></div>
    <div class="contact">
        <h2>Dane kontaktowe administratora</h2>
        <?php if ($name !== ''): ?><strong><?php echo $e($name); ?></strong><br><?php endif; ?>
        <?php if (!empty($s['company_address'])): ?><?php echo $e($s['company_address']); ?><br><?php endif; ?>
        <?php if (!empty($s['company_nip'])): ?>NIP: <?php echo $e($s['company_nip']); ?><br><?php endif; ?>
        <?php if (!empty($s['company_phone'])): ?>Tel.: <?php echo $e($s['company_phone']); ?><br><?php endif; ?>
        <?php if (!empty($s['company_email'])): ?>E-mail: <a href="mailto:<?php echo $e($s['company_email']); ?>"><?php echo $e($s['company_email']); ?></a><?php endif; ?>
    </div>
</main>
</body>
</html>
