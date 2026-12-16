<?php
require_once __DIR__ . '/../sys-backend/session_config.php';
require_once __DIR__ . '/../sys-backend/db_connect.php';
require_once __DIR__ . '/../sys-backend/migrator.php';

if ($user_system_permissions != 1) {
    require_once __DIR__ . '/no_access.php';
    exit;
}

/** @var mysqli $conn */

$available = migrator_available();
$applied = migrator_applied($conn);
$pending = array_diff_key($available, array_flip($applied));
$migrateOk = flash_pop('migrate_ok');

$pageTitle = 'Aktualizacja bazy danych';
$backTab = '5&section=updates';
include __DIR__ . '/_header.php';
?>
<?php if ($migrateOk): ?>
    <div class="settings-alert settings-alert-success" role="status"><?php echo esc($migrateOk); ?></div>
<?php endif; ?>

<p>Wykonane migracje: <b><?php echo count($applied); ?></b>, oczekujące: <b><?php echo count($pending); ?></b>.</p>

<?php if ($pending): ?>
    <p>Do wykonania:</p>
    <ul>
        <?php foreach (array_keys($pending) as $id): ?>
            <li><code><?php echo esc($id); ?></code></li>
        <?php endforeach; ?>
    </ul>
    <p>Zalecane: przed uruchomieniem zrób kopię zapasową bazy danych.</p>
    <form method="post" action="backend/run_migrations.php" class="settings-form">
        <?php echo csrf_field(); ?>
        <div class="settings-form-actions settings-form-actions-split">
            <a href="index.php?tab=5&amp;section=updates" class="settings-btn">Powrót</a>
            <button type="submit" class="settings-btn settings-btn-primary">Uruchom migracje</button>
        </div>
    </form>
<?php else: ?>
    <p>Baza danych jest aktualna.</p>
    <div class="settings-form-actions">
        <a href="index.php?tab=5&amp;section=updates" class="settings-btn">Powrót</a>
    </div>
<?php endif; ?>
<?php include __DIR__ . '/_footer.php'; ?>
