<?php
require_once __DIR__ . '/../sys-backend/session_config.php';
require_once __DIR__ . '/../sys-backend/db_connect.php';

if ($user_system_permissions != 1) {
    require_once __DIR__ . '/no_access.php';
    exit;
}
/** @var string $lang_change */

$settingsSection = isset($_GET['section']) && is_string($_GET['section']) ? $_GET['section'] : '';
$settingsSections = [
    'general' => [
        'title' => 'Ustawienia ogólne',
        'description' => 'Podstawowe parametry aplikacji i widok kalendarza.',
        'icon' => '⚙',
    ],
    'smtp' => [
        'title' => 'Poczta wychodząca',
        'description' => 'Serwer SMTP, nadawca i test wysyłki wiadomości.',
        'icon' => '✉',
    ],
    'requests' => [
        'title' => 'Zgłoszenia od klientów',
        'description' => 'Dostępność i dane publicznego formularza zgłoszeń.',
        'icon' => '☏',
    ],
    'updates' => [
        'title' => 'Aktualizacje',
        'description' => 'Sprawdzenie wersji, wymagania i aktualizacja systemu.',
        'icon' => '↻',
    ],
    'licence' => [
        'title' => 'Licencja',
        'description' => 'Identyfikator instalacji, ważność i klucz licencji.',
        'icon' => '◆',
    ],
    'backups' => [
        'title' => 'Kopie zapasowe',
        'description' => 'Tworzenie, pobieranie i usuwanie kopii bazy oraz plików.',
        'icon' => '▣',
    ],
    'documents' => [
        'title' => 'Dokumenty',
        'description' => 'Dane firmy, logo, stopka, polityka prywatności i ważność wycen.',
        'icon' => '▤',
    ],
];

if (!isset($settingsSections[$settingsSection]) && !empty($settingsSection)) {
    $settingsSection = '';
}

if ($settingsSection === '') {
    ?>
    <div class="settings-page settings-directory-page">
        <section class="settings-card settings-directory">
            <div class="settings-card-head">
                <h2>Ustawienia systemu</h2>
                <p>Wybierz sekcję, którą chcesz skonfigurować.</p>
            </div>
            <div class="settings-directory-table-wrap">
                <table class="settings-directory-table">
                    <thead>
                        <tr>
                            <th>Sekcja</th>
                            <th>Opis</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($settingsSections as $key => $section): ?>
                            <tr>
                                <td>
                                    <a class="settings-directory-title" href="index.php?tab=5&amp;section=<?php echo rawurlencode($key); ?>">
                                        <span class="settings-directory-icon" aria-hidden="true"><?php echo htmlspecialchars($section['icon'], ENT_QUOTES, 'UTF-8'); ?></span>
                                        <span><?php echo htmlspecialchars($section['title'], ENT_QUOTES, 'UTF-8'); ?></span>
                                    </a>
                                </td>
                                <td class="settings-directory-description"><?php echo htmlspecialchars($section['description'], ENT_QUOTES, 'UTF-8'); ?></td>
                                <td class="settings-directory-action">
                                    <a class="settings-btn" href="index.php?tab=5&amp;section=<?php echo rawurlencode($key); ?>">Otwórz</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
    <?php
    return;
}

if (in_array($settingsSection, ['updates', 'licence', 'backups'], true)) {
    include __DIR__ . '/updates.php';
    return;
}

if ($settingsSection === 'documents') {
    require_once __DIR__ . '/../sys-backend/documents_lib.php';
    include __DIR__ . '/documents.php';
    return;
}

$smtpData = [
    'smtp_enabled'    => 1,
    'smtp_host'       => '',
    'smtp_port'       => 587,
    'smtp_encryption' => 'tls',
    'smtp_auth'       => 1,
    'smtp_username'   => '',
    'smtp_password'   => '',
    'from_email'      => '',
    'from_name'       => 'Kalendarz Mechanika',
    'reply_to_email'  => '',
];

$smtpResult = @$conn->query("SELECT * FROM smtp_settings ORDER BY id ASC LIMIT 1");
if ($smtpResult && $smtpResult->num_rows > 0) {
    $smtpData = array_merge($smtpData, $smtpResult->fetch_assoc());
    $smtpResult->free();
}

$hasEncryptedPassword = !empty($smtpData['smtp_password']);

$calendarView = $_GET['view'] ?? 'weekly';
if (!in_array($calendarView, ['daily', 'weekly'], true)) {
    $calendarView = 'weekly';
}

$calendarDate = date('Y-m-d');
if (isset($_GET['date']) && is_string($_GET['date'])) {
    $parsedCalendarDate = DateTime::createFromFormat('!Y-m-d', $_GET['date']);
    if ($parsedCalendarDate && $parsedCalendarDate->format('Y-m-d') === $_GET['date']) {
        $calendarDate = $_GET['date'];
    }
}
?>

<div class="settings-page">

<a href="index.php?tab=5" class="settings-back-link">
    <span class="settings-back-icon" aria-hidden="true">←</span>
    <span>Wszystkie ustawienia</span>
</a>

<?php if ($settingsSection === 'general'): ?>
<section class="calendar-settings-switch">
    <div>
        <h2>Widok kalendarza</h2>
        <p>Wybierz widok i wróć do kalendarza.</p>
    </div>
    <div class="calendar-settings-options">
        <a href="../table/index.php?view=daily&amp;date=<?php echo rawurlencode($calendarDate); ?>"
            class="calendar-settings-option<?php echo $calendarView === 'daily' ? ' is-active' : ''; ?>"
            <?php echo $calendarView === 'daily' ? 'aria-current="page"' : ''; ?>>
            📅 <?php echo htmlspecialchars($lang_daily_view, ENT_QUOTES, 'UTF-8'); ?>
        </a>
        <a href="../table/index.php?view=weekly&amp;date=<?php echo rawurlencode($calendarDate); ?>"
            class="calendar-settings-option<?php echo $calendarView === 'weekly' ? ' is-active' : ''; ?>"
            <?php echo $calendarView === 'weekly' ? 'aria-current="page"' : ''; ?>>
            <?php echo htmlspecialchars($lang_weekly_view, ENT_QUOTES, 'UTF-8'); ?> 📅
        </a>
    </div>
</section>
<?php endif; ?>

<?php if ($settingsSection === 'general'): ?>
<section class="settings-card">
    <div class="settings-card-head">
        <h2>Ustawienia ogólne</h2>
    </div>
    <div class="settings-table-wrap">
        <table class="settings-table">
            <tr>
                <th>Sort</th>
                <th>Nazwa</th>
                <th>Wartość</th>
                <th></th>
            </tr>

            <?php
            $result = $conn->query("
            SELECT *
            FROM settings
            ORDER BY setting_sort ASC
            ");

            if ($result === false) {
                echo "<tr><td colspan='4'>Wystąpił błąd podczas pobierania danych.</td></tr>";
            } else {
                while ($row = $result->fetch_assoc()) {
                    echo "<tr>";
                    echo "<td>" . htmlspecialchars($row['setting_sort']) . "</td>";
                    echo "<td>" . htmlspecialchars($row['setting_name']) . "</td>";
                    echo "<td>" . htmlspecialchars($row['setting_values']) . "</td>";
                    echo "<td class=\"settings-actions\"><a href=\"edit_value.php?id=" . (int)$row['sys_id'] . "\" class=\"settings-btn\">" . htmlspecialchars($lang_change, ENT_QUOTES, 'UTF-8') . "</a></td>";
                    echo "</tr>";
                }
            }
            ?>
        </table>
    </div>
</section>
<?php endif; ?>

<?php if ($settingsSection === 'smtp'): ?>
<section class="settings-card">
    <div class="settings-card-head">
        <h2>Ustawienia poczty wychodzącej (SMTP)</h2>
        <p>Konfiguracja wysyłki powiadomień e-mail o nowych rezerwacjach.</p>
    </div>

    <?php if (!empty($_SESSION['smtp_message_success'])): ?>
        <div class="settings-alert settings-alert-success" role="status">
            <?php
            echo htmlspecialchars($_SESSION['smtp_message_success']);
            unset($_SESSION['smtp_message_success']);
            ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($_SESSION['smtp_message_error'])): ?>
        <div class="settings-alert settings-alert-error" role="alert">
            <?php
            echo htmlspecialchars($_SESSION['smtp_message_error']);
            unset($_SESSION['smtp_message_error']);
            ?>
        </div>
    <?php endif; ?>

    <form method="post" action="backend/update_smtp.php" class="settings-form">
        <?php echo csrf_field(); ?>

        <div class="settings-grid">
            <div class="settings-field">
                <label for="smtp_enabled">Wysyłka powiadomień e-mail</label>
                <select id="smtp_enabled" name="smtp_enabled">
                    <option value="1" <?php echo ((int)$smtpData['smtp_enabled'] === 1) ? 'selected' : ''; ?>>Włączona</option>
                    <option value="0" <?php echo ((int)$smtpData['smtp_enabled'] === 0) ? 'selected' : ''; ?>>Wyłączona</option>
                </select>
            </div>

            <div class="settings-field">
                <label for="smtp_host">Serwer SMTP (Host)</label>
                <input id="smtp_host" type="text" name="smtp_host" value="<?php echo htmlspecialchars($smtpData['smtp_host']); ?>" placeholder="np. smtp.gmail.com" required>
            </div>

            <div class="settings-field">
                <label for="smtp_port">Port SMTP</label>
                <input id="smtp_port" type="number" name="smtp_port" value="<?php echo (int)$smtpData['smtp_port']; ?>" placeholder="587" required>
            </div>

            <div class="settings-field">
                <label for="smtp_encryption">Szyfrowanie połączenia</label>
                <select id="smtp_encryption" name="smtp_encryption">
                    <option value="tls" <?php echo ($smtpData['smtp_encryption'] === 'tls') ? 'selected' : ''; ?>>TLS (STARTTLS - port 587)</option>
                    <option value="ssl" <?php echo ($smtpData['smtp_encryption'] === 'ssl') ? 'selected' : ''; ?>>SSL (SMTPS - port 465)</option>
                    <option value="" <?php echo ($smtpData['smtp_encryption'] === '') ? 'selected' : ''; ?>>Brak</option>
                </select>
            </div>

            <div class="settings-field">
                <label for="smtp_auth">Wymagaj autoryzacji SMTP</label>
                <select id="smtp_auth" name="smtp_auth">
                    <option value="1" <?php echo ((int)$smtpData['smtp_auth'] === 1) ? 'selected' : ''; ?>>Tak</option>
                    <option value="0" <?php echo ((int)$smtpData['smtp_auth'] === 0) ? 'selected' : ''; ?>>Nie</option>
                </select>
            </div>

            <div class="settings-field">
                <label for="smtp_username">Login SMTP (Użytkownik)</label>
                <input id="smtp_username" type="text" name="smtp_username" value="<?php echo htmlspecialchars($smtpData['smtp_username']); ?>" placeholder="np. powiadomienia@twojadomena.pl" autocomplete="off">
            </div>

            <div class="settings-field settings-field-wide">
                <label for="smtp_password">Hasło SMTP</label>
                <input id="smtp_password" type="password" name="smtp_password" value="" autocomplete="new-password" placeholder="<?php echo $hasEncryptedPassword ? 'Hasło jest zapisane (wpisz nowe, aby zmienić)' : 'Wprowadź hasło do skrzynki'; ?>">
                <?php if ($hasEncryptedPassword): ?>
                    <small class="settings-hint settings-hint-ok">✔ Zaszyfrowane hasło znajduje się w bazie. Pozostaw puste, jeśli nie chcesz go zmieniać.</small>
                <?php endif; ?>
            </div>

            <div class="settings-field">
                <label for="from_email">Adres e-mail nadawcy (Od)</label>
                <input id="from_email" type="email" name="from_email" value="<?php echo htmlspecialchars($smtpData['from_email']); ?>" placeholder="np. powiadomienia@twojadomena.pl" required>
            </div>

            <div class="settings-field">
                <label for="from_name">Nazwa nadawcy</label>
                <input id="from_name" type="text" name="from_name" value="<?php echo htmlspecialchars($smtpData['from_name']); ?>" placeholder="Kalendarz Mechanika">
            </div>

            <div class="settings-field settings-field-wide">
                <label for="reply_to_email">Adres Reply-To (opcjonalnie)</label>
                <input id="reply_to_email" type="email" name="reply_to_email" value="<?php echo htmlspecialchars((string)$smtpData['reply_to_email']); ?>" placeholder="np. biuro@twojadomena.pl">
            </div>
        </div>

        <div class="settings-test">
            <div class="settings-field">
                <label for="test_email">Adres do testu wysyłki (opcjonalnie)</label>
                <input id="test_email" type="email" name="test_email" value="" placeholder="Wpisz e-mail, aby przetestować wysyłkę">
            </div>
            <button type="submit" name="send_test" value="1" class="settings-btn">Zapisz i wyślij e-mail testowy</button>
        </div>

        <div class="settings-form-actions">
            <button type="submit" class="settings-btn settings-btn-primary">Zapisz ustawienia SMTP</button>
        </div>
    </form>
    <script>
    (function () {
        var enabled = document.getElementById('smtp_enabled');
        var fields = ['smtp_host', 'smtp_port', 'from_email'].map(function (id) {
            return document.getElementById(id);
        });
        function sync() {
            var on = enabled.value === '1';
            fields.forEach(function (f) { f.required = on; });
        }
        enabled.addEventListener('change', sync);
        sync();
    })();
    </script>
</section>
<?php endif; ?>

<?php if ($settingsSection === 'requests'): ?>
<?php
// ---------- Zgłoszenia od klientów (dodatek requests/ na osobnej subdomenie) ----------
require_once __DIR__ . '/../sys-backend/requests_lib.php';
$rqTablesOk = mig_table_exists($conn, 'request_settings');
$rqEnabled = $rqTablesOk && rq_setting($conn, 'requests_enabled', '0') === '1';
$rqPhone = $rqTablesOk ? rq_setting($conn, 'company_phone', '') : '';
$rqName = $rqTablesOk ? rq_setting($conn, 'company_name', '') : '';
$rqDays = $rqTablesOk ? (int)rq_setting($conn, 'retention_days', '90') : 90;
?>
<section class="settings-card">
    <div class="settings-card-head">
        <h2>Zgłoszenia od klientów</h2>
        <p>Dodatek: publiczny formularz zgłoszenia naprawy na osobnej subdomenie. Zgłoszenia pojawiają się w kalendarzu (ikona w pasku narzędzi), skąd można je obsłużyć i zamienić w rezerwację. Dodatek instaluje się osobno, pobrany z katalogu <code>requests/</code> w repozytorium GitHub; opis instalacji jest w pliku <code>requests/README.md</code>.</p>
    </div>

    <?php if (!$rqTablesOk): ?>
        <div class="settings-alert settings-alert-error" role="alert">Brak tabel modułu zgłoszeń. Otwórz sekcję <a href="index.php?tab=5&amp;section=updates">Aktualizacje</a>.</div>
    <?php else: ?>
        <form method="post" action="backend/update_requests.php" class="settings-form">
            <?php echo csrf_field(); ?>
            <div class="settings-grid">
                <div class="settings-field">
                    <label for="requests_enabled">Moduł zgłoszeń</label>
                    <select id="requests_enabled" name="requests_enabled">
                        <option value="0" <?php echo !$rqEnabled ? 'selected' : ''; ?>>Wyłączony</option>
                        <option value="1" <?php echo $rqEnabled ? 'selected' : ''; ?>>Włączony</option>
                    </select>
                    <p class="settings-hint">Wyłączony: brak ikony w kalendarzu, a formularz publiczny pokazuje „chwilowo niedostępny” i nie przyjmuje zgłoszeń.</p>
                </div>
                <div class="settings-field">
                    <label for="company_phone">Telefon firmy (na ekranie potwierdzenia)</label>
                    <input id="company_phone" type="text" name="company_phone" maxlength="40" value="<?php echo htmlspecialchars($rqPhone, ENT_QUOTES, 'UTF-8'); ?>" placeholder="np. 600 100 200">
                </div>
                <div class="settings-field">
                    <label for="company_name">Nazwa firmy (na ekranie potwierdzenia, opcjonalnie)</label>
                    <input id="company_name" type="text" name="company_name" maxlength="100" value="<?php echo htmlspecialchars($rqName, ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <div class="settings-field">
                    <label for="retention_days">Odrzucone zgłoszenia usuwaj po (dni, 0 = nie usuwaj)</label>
                    <input id="retention_days" type="number" name="retention_days" min="0" max="3650" value="<?php echo (int)$rqDays; ?>">
                </div>
            </div>
            <div class="settings-actions">
                <button type="submit" class="settings-btn settings-btn-primary">Zapisz</button>
                <?php if ($rqEnabled): ?><a href="../table/request_list.php" class="settings-btn">Lista zgłoszeń</a><?php endif; ?>
            </div>
            <p class="settings-hint">Dostęp do zgłoszeń dla pracowników nadajesz w profilu użytkownika (zakładka Użytkownicy). Administrator ma dostęp zawsze.</p>
        </form>
    <?php endif; ?>
</section>
<?php endif; ?>

</div>
