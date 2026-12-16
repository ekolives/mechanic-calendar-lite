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
$settingsSection = isset($settingsSection) && in_array($settingsSection, ['updates', 'licence', 'backups'], true)
    ? $settingsSection
    : 'updates';
?>
<div class="settings-page">
<a href="index.php?tab=5" class="settings-back-link">
    <span class="settings-back-icon" aria-hidden="true">←</span>
    <span>Wszystkie ustawienia</span>
</a>

<?php if ($settingsSection === 'licence'): ?>
<section class="settings-card">
    <div class="settings-card-head">
        <h2>Licencja</h2>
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
                            echo '<b>Nie można sprawdzić licencji.</b> ' . esc(licence_unavailable_message($status['reason'] ?? null));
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
<?php endif; ?>

<?php
require_once __DIR__ . '/../sys-backend/updater.php';
$updOk = flash_pop('update_ok');
$updErr = flash_pop('update_error');
$migrationsOk = migrator_is_current($conn);
$check = null;
$upd = update_status();
if ($migrationsOk) {
    $check = json_decode((string)app_meta_get($conn, 'update_check'), true);
    $check = is_array($check) && ($check['installed'] ?? null) === update_installed_version() ? $check : null;
}
$licenceValid = $migrationsOk && licence_allows_updates($conn);
$reqOk = $check && $check['requirements'] && $check['requirements']['blocking'] === 0;
$canUpdate = $migrationsOk && $licenceValid && $check && $check['newer'] && $reqOk && $upd['status'] !== 'running' && $upd['status'] !== 'failed_rollback';
?>
<?php if ($settingsSection === 'updates'): ?>
<section class="settings-card">
    <div class="settings-card-head">
        <h2>Aktualizacje</h2>
    </div>
    <?php if ($updOk): ?><div class="settings-alert settings-alert-success" role="status"><?php echo esc($updOk); ?></div><?php endif; ?>
    <?php if ($updErr): ?><div class="settings-alert settings-alert-error" role="alert"><?php echo esc($updErr); ?></div><?php endif; ?>

    <?php if ($upd['status'] === 'running'): ?>
        <div class="settings-alert settings-alert-error" role="alert" id="upd-interrupted">
            Aktualizacja <?php echo esc($upd['from']); ?> &rarr; <?php echo esc($upd['to']); ?> jest w toku lub została przerwana
            (krok: <?php echo esc($upd['step_label']); ?>). Możesz ją wznowić albo wycofać.
        </div>
    <?php elseif (in_array($upd['status'], ['rolled_back', 'failed'], true)): ?>
        <div class="settings-alert settings-alert-error" role="alert">Ostatnia aktualizacja do <?php echo esc($upd['to']); ?> nie powiodła się
            i aplikacja została przywrócona. Powód: <?php echo esc($upd['error']); ?></div>
    <?php elseif ($upd['status'] === 'failed_rollback'): ?>
        <div class="settings-alert settings-alert-error" role="alert"><b>Aktualizacja się nie udała, a automatyczne wycofanie też.</b>
            <?php echo esc($upd['error']); ?> Aplikacja pozostaje w trybie serwisowym (dostępna tylko dla administratora).</div>
    <?php endif; ?>

    <?php if (!$migrationsOk): ?>
        <p>Najpierw uruchom migracje bazy danych.</p>
    <?php else: ?>
        <?php if ($check): ?>
            <p>Sprawdzono: <?php echo esc(date('Y-m-d H:i', (int)$check['fetched_at'])); ?>.
                <?php if ($check['newer']): ?>
                    Dostępna wersja: <b><?php echo esc($check['release']['version']); ?></b>
                    <?php if ($check['release']['published_at']): ?>(<?php echo esc(substr($check['release']['published_at'], 0, 10)); ?>)<?php endif; ?>.
                <?php else: ?>
                    Masz aktualną wersję <b><?php echo esc($check['installed']); ?></b>.
                <?php endif; ?>
            </p>
            <?php if ($check['newer'] && $check['release']['body'] !== ''): ?>
                <h3>Nowości</h3>
                <pre style="white-space:pre-wrap"><?php echo esc($check['release']['body']); ?></pre>
            <?php endif; ?>
            <?php if ($check['newer'] && $check['manifest_error']): ?>
                <div class="settings-alert settings-alert-error" role="alert"><?php echo esc($check['manifest_error']); ?></div>
            <?php endif; ?>
            <?php if ($check['newer'] && $check['requirements']): ?>
                <h3>Wymagania środowiska</h3>
                <table class="settings-table">
                    <tr><th>Wymaganie</th><th>Potrzebne</th><th>Jest</th><th></th></tr>
                    <?php foreach ($check['requirements']['items'] as $it): ?>
                        <tr>
                            <td><?php echo esc($it['label']); ?><?php if (!empty($it['hint']) && $it['status'] !== 'ok'): ?><br><small><?php echo esc($it['hint']); ?></small><?php endif; ?></td>
                            <td><?php echo esc($it['required']); ?></td>
                            <td><?php echo esc($it['actual']); ?></td>
                            <td><?php echo $it['status'] === 'ok' ? 'OK' : ($it['status'] === 'warn' ? 'Ostrzeżenie' : '<b>Brak</b>'); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </table>
                <?php if (!$reqOk): ?>
                    <p><b>Środowisko nie spełnia wymagań, więc aktualizacja z panelu jest zablokowana.</b> Możesz zaktualizować aplikację ręcznie (FTP).</p>
                <?php elseif ($check['requirements']['warnings'] > 0): ?>
                    <p>Są ostrzeżenia - aktualizacja jest możliwa, ale z większym ryzykiem przerwania.</p>
                <?php endif; ?>
            <?php endif; ?>
        <?php else: ?>
            <p>Kliknij „Sprawdź”, aby zobaczyć, czy jest nowa wersja. Sprawdzanie jest ręczne i nie wysyła żadnych danych o tej instalacji.</p>
        <?php endif; ?>

        <?php if ($check && $check['newer'] && !$licenceValid): ?>
            <p>Aktualizacje z panelu wymagają ważnej licencji (patrz wyżej). Aplikacja jest darmowa i można ją zaktualizować ręcznie.</p>
        <?php endif; ?>

        <div class="settings-form-actions">
            <form method="post" action="backend/update_check.php" style="display:inline">
                <?php echo csrf_field(); ?>
                <button type="submit" class="settings-btn" <?php echo $upd['status'] === 'running' ? 'disabled' : ''; ?>>Sprawdź</button>
            </form>
            <?php if ($upd['status'] === 'running'): ?>
                <button type="button" class="settings-btn settings-btn-primary" id="upd-resume">Wznów aktualizację</button>
                <button type="button" class="settings-btn" id="upd-rollback">Wycofaj</button>
            <?php elseif ($upd['status'] === 'failed_rollback'): ?>
                <button type="button" class="settings-btn" id="upd-rollback">Ponów wycofanie</button>
            <?php elseif ($check && $check['newer']): ?>
                <button type="button" class="settings-btn settings-btn-primary" id="upd-start" <?php echo $canUpdate ? '' : 'disabled'; ?>
                    title="<?php echo $canUpdate ? '' : 'Wymagana ważna licencja i spełnione wymagania'; ?>">Uaktualnij do <?php echo esc($check['release']['version']); ?></button>
            <?php endif; ?>
        </div>
        <div id="upd-progress" style="display:none">
            <p><b id="upd-title">Aktualizacja w toku. Nie odświeżaj ani nie zamykaj tej strony.</b></p>
            <progress id="upd-bar" value="0" max="1" style="width:100%"></progress>
            <ol id="upd-log"></ol>
            <p id="upd-result"></p>
        </div>
        <script>
        (function () {
            var csrf = <?php echo json_encode(csrf_token()); ?>;
            var url = 'backend/update_run.php';
            function post(action) {
                return fetch(url, {
                    method: 'POST', credentials: 'same-origin',
                    headers: {'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-Token': csrf},
                    body: 'action=' + encodeURIComponent(action)
                }).then(function (r) { return r.json().catch(function () { return {ok: false, error: 'Nieprawidłowa odpowiedź serwera (HTTP ' + r.status + ').'}; }); });
            }
            var box = document.getElementById('upd-progress'), bar = document.getElementById('upd-bar'),
                log = document.getElementById('upd-log'), res = document.getElementById('upd-result');
            function li(text) { var e = document.createElement('li'); e.textContent = text; log.appendChild(e); }
            function lockUi() {
                box.style.display = 'block';
                ['upd-start', 'upd-resume', 'upd-rollback'].forEach(function (id) { var b = document.getElementById(id); if (b) b.disabled = true; });
                window.onbeforeunload = function () { return 'Aktualizacja jest w toku.'; };
            }
            function finish(msg, ok) {
                window.onbeforeunload = null;
                res.textContent = msg;
                var b = document.createElement('button'); b.type = 'button'; b.className = 'settings-btn settings-btn-primary';
                b.textContent = 'Odśwież stronę'; b.onclick = function () { location.reload(); };
                res.appendChild(document.createElement('br')); res.appendChild(b);
            }
            function runSteps() {
                post('step').then(function (r) {
                    if (r.ok) {
                        li(r.label + ': ' + r.message);
                        bar.max = r.steps_total; bar.value = r.step_index;
                        if (r.done) { finish('Aktualizacja zakończona pomyślnie.', true); } else { runSteps(); }
                    } else {
                        li('BŁĄD: ' + (r.error || 'nieznany'));
                        finish(r.rolled_back ? 'Aktualizacja się nie powiodła. Aplikacja została przywrócona do poprzedniego stanu.'
                            : 'Aktualizacja się nie powiodła. ' + (r.error || ''), false);
                    }
                }).catch(function () {
                    li('Utracono połączenie z serwerem.');
                    finish('Połączenie przerwane. Odśwież stronę - aktualizację można wznowić lub wycofać.', false);
                });
            }
            var start = document.getElementById('upd-start'), resume = document.getElementById('upd-resume'), rb = document.getElementById('upd-rollback');
            if (start) start.onclick = function () {
                if (!confirm('Rozpocząć aktualizację? Zostanie wykonana kopia zapasowa, a aplikacja na czas aktualizacji przejdzie w tryb serwisowy.')) return;
                lockUi();
                post('start').then(function (r) {
                    if (!r.ok) {
                        li('BŁĄD: ' + (r.error || 'nieznany'));
                        if (r.requirements) r.requirements.items.forEach(function (i) { if (i.status === 'fail') li(i.label + ': potrzebne ' + i.required + ', jest ' + i.actual); });
                        finish('Nie można rozpocząć aktualizacji.', false); return;
                    }
                    runSteps();
                });
            };
            if (resume) resume.onclick = function () { lockUi(); runSteps(); };
            if (rb) rb.onclick = function () {
                if (!confirm('Wycofać aktualizację i przywrócić stan sprzed niej? Zmiany wprowadzone w bazie po jej rozpoczęciu zostaną cofnięte.')) return;
                lockUi();
                post('rollback').then(function (r) {
                    li(r.ok ? (r.message || 'Wycofano.') : 'BŁĄD: ' + (r.error || 'nieznany'));
                    finish(r.ok ? 'Wycofano aktualizację.' : 'Nie udało się wycofać. ' + (r.error || ''), !!r.ok);
                });
            };
        })();
        </script>
    <?php endif; ?>
</section>
<?php endif; ?>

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
<?php if ($settingsSection === 'backups'): ?>
<section class="settings-card">
    <div class="settings-card-head">
        <h2>Kopie zapasowe</h2>
        <p>Kopia zawiera bazę danych i pliki aplikacji. Przechowywane są ostatnie <?php echo (int)BACKUP_KEEP; ?> sztuki.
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
<?php endif; ?>
</div>
