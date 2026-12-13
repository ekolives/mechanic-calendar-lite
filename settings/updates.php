<?php
require_once __DIR__ . '/../sys-backend/session_config.php';
require_once __DIR__ . '/../sys-backend/db_connect.php';
require_once __DIR__ . '/../sys-backend/migrator.php';
require_once __DIR__ . '/../sys-backend/licence.php';

if ($user_system_permissions != 1) {
    require_once __DIR__ . '/no_access.php';
    exit;
}

/** @var mysqli $conn */

$appVersion = trim((string)@file_get_contents(__DIR__ . '/../VERSION'));
$licenceOk = flash_pop('licence_ok');
$licenceErr = flash_pop('licence_error');
?>
<div class="settings-page">
<section class="settings-card">
    <div class="settings-card-head">
        <h2>Aktualizacje</h2>
    </div>

    <?php if (!migrator_is_current($conn)): ?>
        <div class="settings-alert settings-alert-error" role="alert">
            Wymagana aktualizacja bazy danych. <a href="migrate.php">Uruchom migracje</a>, aby korzystać z licencji.
        </div>
    <?php else:
        $installationId = licence_installation_id($conn);
        $status = licence_status($conn);
        $savedKey = (string)app_meta_get($conn, 'licence_key');
        ?>
        <?php if ($licenceOk): ?>
            <div class="settings-alert settings-alert-success" role="status"><?php echo esc($licenceOk); ?></div>
        <?php endif; ?>
        <?php if ($licenceErr): ?>
            <div class="settings-alert settings-alert-error" role="alert"><?php echo esc($licenceErr); ?></div>
        <?php endif; ?>

        <table class="settings-table">
            <tr>
                <th>Wersja aplikacji</th>
                <td><?php echo esc($appVersion !== '' ? $appVersion : '-'); ?></td>
            </tr>
            <tr>
                <th>ID instalacji</th>
                <td><code id="installation-id"><?php echo esc($installationId); ?></code>
                    <button type="button" class="settings-btn" onclick="navigator.clipboard.writeText(document.getElementById('installation-id').textContent)">Kopiuj</button>
                </td>
            </tr>
            <tr>
                <th>Licencja</th>
                <td>
                    <?php
                    switch ($status['state']) {
                        case 'valid':
                            echo '<b>Ważna do ' . esc($status['exp']) . '</b>';
                            if ($status['days_left'] <= LICENCE_WARN_DAYS) {
                                echo '<br>Licencja wygasa za ' . (int)$status['days_left'] . ' dni. Rozważ jej przedłużenie.';
                            }
                            break;
                        case 'expired':
                            echo '<b>Wygasła ' . esc($status['exp']) . '.</b> Aktualizacje z panelu i lite support są nieaktywne. '
                                . 'Aplikacja działa dalej bez zmian - zachęcamy do przedłużenia licencji.';
                            break;
                        case 'mismatch':
                            echo '<b>Ten klucz nie jest przypisany do tej instalacji.</b> Podaj ID instalacji przy zamawianiu klucza.';
                            break;
                        case 'invalid':
                            echo '<b>Zapisany klucz jest nieprawidłowy.</b>';
                            break;
                        case 'unavailable':
                            echo 'Sprawdzanie licencji jest niedostępne w tej instalacji (brak rozszerzenia sodium lub kluczy publicznych).';
                            break;
                        default:
                            echo 'Brak licencji. Aplikacja jest darmowa i można ją aktualizować ręcznie. '
                                . 'Licencja daje wygodne, bezpieczne aktualizacje z panelu oraz lite support. Zachęcamy do zakupu.';
                    }
                    ?>
                </td>
            </tr>
        </table>

        <form method="post" action="backend/save_licence.php" class="settings-form">
            <?php echo csrf_field(); ?>
            <div class="settings-grid">
                <div class="settings-field settings-field-wide">
                    <label for="licence_key">Klucz licencji</label>
                    <textarea id="licence_key" name="licence_key" rows="3" maxlength="2000" autocomplete="off" spellcheck="false"
                        placeholder="Wklej klucz otrzymany e-mailem"><?php echo esc($savedKey); ?></textarea>
                </div>
            </div>
            <div class="settings-form-actions">
                <button type="submit" class="settings-btn settings-btn-primary">Zapisz klucz</button>
            </div>
        </form>
    <?php endif; ?>
</section>

<?php
// kopie zapasowe działają także bez aktualnych migracji (zrzut bazy nie zależy od schematu)
require_once __DIR__ . '/../sys-backend/backup.php';
$backupOk = flash_pop('backup_ok');
$backupErr = flash_pop('backup_error');
$backups = [];
$backupDirError = null;
try {
    $backups = backup_list();
} catch (Throwable $e) {
    $backupDirError = $e->getMessage();
}
?>
<section class="settings-card">
    <div class="settings-card-head">
        <h2>Kopie zapasowe</h2>
        <p>Kopia zawiera bazę danych i pliki aplikacji (bez katalogu tools). Przechowywane jest ostatnie <?php echo (int)BACKUP_KEEP; ?>.
            Kopia leży na tym samym serwerze, więc pobierz ją na swój komputer - nie chroni przed awarią serwera.
            Zawiera dane dostępowe do bazy i skróty haseł, więc nie udostępniaj jej nikomu.</p>
    </div>
    <?php if ($backupOk): ?>
        <div class="settings-alert settings-alert-success" role="status"><?php echo esc($backupOk); ?></div>
    <?php endif; ?>
    <?php if ($backupErr): ?>
        <div class="settings-alert settings-alert-error" role="alert"><?php echo esc($backupErr); ?></div>
    <?php endif; ?>
    <?php if ($backupDirError): ?>
        <div class="settings-alert settings-alert-error" role="alert"><?php echo esc($backupDirError); ?></div>
    <?php else: ?>
        <?php if ($backups): ?>
            <div class="settings-table-wrap">
                <table class="settings-table">
                    <tr><th>Data</th><th>Wersja</th><th>Rozmiar</th><th>Utworzył</th><th></th></tr>
                    <?php foreach ($backups as $b): ?>
                        <tr>
                            <td><?php echo esc(date('Y-m-d H:i', strtotime((string)$b['created_at']))); ?></td>
                            <td><?php echo esc($b['app_version'] ?: '-'); ?></td>
                            <td><?php echo esc(round(($b['zip_bytes'] ?? 0) / 1048576, 1)); ?> MB</td>
                            <td><?php echo esc($b['created_by'] ?? ''); ?></td>
                            <td>
                                <form method="post" action="backend/backup_download.php" style="display:inline">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="id" value="<?php echo esc($b['id']); ?>">
                                    <button type="submit" class="settings-btn">Pobierz</button>
                                </form>
                                <form method="post" action="backend/backup_delete.php" style="display:inline"
                                    onsubmit="return confirm('Usunąć tę kopię zapasową?');">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="id" value="<?php echo esc($b['id']); ?>">
                                    <button type="submit" class="settings-btn">Usuń</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            </div>
        <?php else: ?>
            <p>Brak kopii zapasowych.</p>
        <?php endif; ?>
        <form method="post" action="backend/backup_create.php" class="settings-form"
            onsubmit="this.querySelector('button').disabled = true; this.querySelector('button').textContent = 'Trwa tworzenie kopii...';">
            <?php echo csrf_field(); ?>
            <div class="settings-form-actions">
                <button type="submit" class="settings-btn settings-btn-primary">Zrób kopię teraz</button>
            </div>
        </form>
    <?php endif; ?>
</section>
</div>
