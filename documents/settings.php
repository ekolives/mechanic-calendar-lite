<?php
require_once __DIR__ . '/_bootstrap.php';
require_admin(); // ustawienia dokumentów (dane firmy, polityka) tylko administrator

header('Location: ../settings/index.php?tab=5&section=documents');
exit;
