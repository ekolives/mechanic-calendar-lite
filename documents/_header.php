<?php
/**
 * Nagłówek stron modułu dokumentów. Oczekuje: $pageTitle (string).
 * Strona kończy się includem _footer.php.
 */
$h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$pageTitle = $pageTitle ?? 'Dokumenty';

ob_start();
include __DIR__ . '/../sys-backend/lang.php';
$languageControls = ob_get_clean();
?>
<!DOCTYPE html>
<html lang="pl">

<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <link rel="stylesheet" href="../newstyle.css?v=<?php echo filemtime(__DIR__ . '/../newstyle.css'); ?>" />
    <link rel="stylesheet" href="documents.css?v=<?php echo filemtime(__DIR__ . '/documents.css'); ?>" />
    <title><?php echo $h($pageTitle . ' - ' . ($lang_WebTitle ?? 'Kalendarz')); ?></title>
</head>

<body>
    <div id="header" class="calendar-header">
        <div class="calendar-toolbar">
            <div class="calendar-toolbar-row calendar-toolbar-primary">
                <h3 class="desktop-toolbar-title">
                    <span class="brand-name"><?php echo $h($lang_WebTitle ?? 'Kalendarz'); ?></span>
                    <span class="brand-user"><?php echo $h($userName); ?></span>
                </h3>

                <div class="desktop-toolbar-actions">
                    <a href="index.php" class="button desktop-toolbar-external-link">Lista Wycen</a>
                    <?php if (!empty($isAdmin)): ?><a href="../settings/index.php?tab=5&amp;section=documents" class="button desktop-toolbar-external-link">Ustawienia dokumentów</a><?php endif; ?>
                    <a href="../table/index.php" class="button desktop-toolbar-external-link">← <?php echo $h($lang_back ?? 'Kalendarz'); ?></a>
                </div>

                <div class="calendar-header-tools">
                    <?php echo $languageControls; ?>
                </div>
            </div>
        </div>
    </div>

    <div id="wrapper">
        <div id="content">
            <div class="settings-page docs-page">
                <?php if ($flashError = flash_pop('settings_error')): ?>
                    <div class="settings-alert settings-alert-error" role="alert"><?php echo $h($flashError); ?></div>
                <?php endif; ?>
                <?php if ($flashOk = flash_pop('settings_ok')): ?>
                    <div class="settings-alert settings-alert-success" role="status"><?php echo $h($flashOk); ?></div>
                <?php endif; ?>
