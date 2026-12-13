<?php
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../sys-backend/documents_render.php';

$html = doc_render_html($conn, (int)($_GET['id'] ?? 0), false);
if ($html === null) {
    http_response_code(404);
    die('Nie znaleziono dokumentu');
}
echo $html;
