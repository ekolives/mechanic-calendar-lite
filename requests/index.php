<?php
/**
 * Publiczny formularz zgłoszenia naprawy (dodatek, osobna subdomena). Bez logowania i bez sesji PHP.
 * GET  -> formularz, albo ekran potwierdzenia (?ok=1, gdy ciasteczko z podpisem jest ważne)
 * POST -> walidacja, zabezpieczenia, zapis do tabeli requests, przekierowanie na ekran potwierdzenia (POST -> redirect -> GET)
 */
define('REQ_FORM', 1);
require_once __DIR__ . '/lib.php';

req_send_headers();

if (!req_configured()) {
    req_render_unavailable();
    exit;
}

try {
    $db = req_db();
    $settings = req_settings($db);
} catch (Throwable $ex) {
    error_log('requests: ' . $ex->getMessage());
    req_render_unavailable();
    exit;
}

if (($settings['requests_enabled'] ?? '0') !== '1') {
    req_render_unavailable($settings);
    exit;
}

$cfg = req_config();
$company = trim((string)($settings['company_name'] ?? ''));
$phoneCompany = trim((string)($settings['company_phone'] ?? ''));

$values = ['name' => '', 'phone' => '', 'email' => '', 'vin' => '', 'plate' => '', 'odometer' => '', 'drivable' => '', 'preferred_time' => '', 'description' => ''];
$errors = [];

// ---------------------------------------------------------------- POST: przyjęcie zgłoszenia
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $in = static fn(string $k): string => trim((string)($_POST[$k] ?? ''));
    foreach (array_keys($values) as $k) {
        $values[$k] = $in($k);
    }
    $len = static fn(string $v): int => mb_strlen($v, 'UTF-8');

    $tokenState = req_check_form_token($in('t'), (int)($cfg['min_fill_seconds'] ?? 3));

    if ($in('website') !== '') {
        // Honeypot: człowiek zostawia pole puste. Bot dostaje "sukces" i nic nie zostaje zapisane.
        req_set_done_cookie(0);
        header('Location: index.php?ok=1', true, 303);
        exit;
    }
    if ($tokenState === 'bad') {
        $errors[] = 'Formularz wygasł. Sprawdź dane i wyślij ponownie.';
    } elseif ($tokenState === 'fast') {
        $errors[] = 'Wysłano zbyt szybko. Sprawdź dane i spróbuj jeszcze raz.';
    }

    if ($values['name'] === '' || $len($values['name']) > 100) {
        $errors[] = 'Podaj imię (do 100 znaków).';
    }
    $phoneNorm = req_normalize_phone($values['phone']);
    if ($values['phone'] === '' || $len($values['phone']) > 30 || strlen($phoneNorm) < 7 || strlen($phoneNorm) > 15) {
        $errors[] = 'Podaj numer telefonu, pod którym możemy się z Tobą skontaktować.';
    }
    if ($values['email'] !== '' && ($len($values['email']) > 150 || !filter_var($values['email'], FILTER_VALIDATE_EMAIL))) {
        $errors[] = 'Adres e-mail jest niepoprawny (możesz zostawić to pole puste).';
    }
    $vinNorm = req_normalize($values['vin']);
    if ($vinNorm === '' || $len($values['vin']) > 30 || !preg_match('/^[A-Z0-9]{5,30}$/', $vinNorm)) {
        $errors[] = 'Podaj numer VIN (litery i cyfry). Znajdziesz go w dowodzie rejestracyjnym, w polu E.';
    }
    if ($len($values['plate']) > 20) {
        $errors[] = 'Numer rejestracyjny jest za długi.';
    }
    $odometer = null;
    if ($values['odometer'] !== '') {
        $digits = preg_replace('/\D+/', '', $values['odometer']) ?? '';
        if ($digits === '' || strlen($digits) > 9) {
            $errors[] = 'Przebieg podaj jako liczbę (same cyfry).';
        } else {
            $odometer = (int)$digits;
        }
    }
    $drivable = null;
    if (!in_array($values['drivable'], ['', '1', '0'], true)) {
        $values['drivable'] = '';
    } elseif ($values['drivable'] !== '') {
        $drivable = (int)$values['drivable'];
    }
    if ($len($values['preferred_time']) > 100) {
        $errors[] = 'Preferowany termin jest za długi (do 100 znaków).';
    }
    if ($values['description'] === '' || $len($values['description']) > 2000) {
        $errors[] = 'Opisz usterkę (do 2000 znaków).';
    } elseif (preg_match('~https?://|www\.~i', $values['description'])) {
        $errors[] = 'W opisie nie podawaj odnośników do stron.';
    }

    $ipHash = req_ip_hash();

    if (!$errors) {
        try {
            $perHour = (int)($cfg['limit_per_hour'] ?? 3);
            $perDay = (int)($cfg['limit_per_day'] ?? 10);
            $global = (int)($cfg['limit_global_per_day'] ?? 100);

            $stmt = $db->prepare('SELECT SUM(created_at > (NOW() - INTERVAL 1 HOUR)) AS h, COUNT(*) AS d FROM `request_throttle` WHERE `ip_hash` = ? AND `created_at` > (NOW() - INTERVAL 1 DAY)');
            $stmt->bind_param('s', $ipHash);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            $glob = (int)$db->query('SELECT COUNT(*) FROM `request_throttle` WHERE `created_at` > (NOW() - INTERVAL 1 DAY)')->fetch_row()[0];

            if ((int)($row['h'] ?? 0) >= $perHour || (int)($row['d'] ?? 0) >= $perDay || $glob >= $global) {
                $errors[] = 'Przyjęliśmy już kilka zgłoszeń z tego urządzenia. Spróbuj później'
                    . ($phoneCompany !== '' ? ' albo zadzwoń: ' . $phoneCompany : '') . '.';
            }
        } catch (Throwable $ex) {
            error_log('requests throttle: ' . $ex->getMessage());
            $errors[] = 'Nie udało się przyjąć zgłoszenia. Spróbuj ponownie za chwilę.';
        }
    }

    if (!$errors) {
        try {
            $db->begin_transaction();
            // 12 kolumn = 12 znaków typów = 12 zmiennych = 12 znaków ?
            $stmt = $db->prepare('INSERT INTO `requests` (`name`, `phone`, `phone_norm`, `email`, `vin`, `vin_norm`, `plate`, `odometer`, `drivable`, `preferred_time`, `description`, `ip_hash`) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $stmt->bind_param(
                'sssssssiisss',
                $values['name'],
                $values['phone'],
                $phoneNorm,
                $values['email'],
                $values['vin'],
                $vinNorm,
                $values['plate'],
                $odometer,
                $drivable,
                $values['preferred_time'],
                $values['description'],
                $ipHash
            );
            $stmt->execute();
            $newId = (int)$db->insert_id;
            $stmt->close();

            $stmt = $db->prepare('INSERT INTO `request_throttle` (`ip_hash`) VALUES (?)');
            $stmt->bind_param('s', $ipHash);
            $stmt->execute();
            $stmt->close();
            $db->commit();

            req_set_done_cookie($newId);
            header('Location: index.php?ok=1', true, 303);
            exit;
        } catch (Throwable $ex) {
            try {
                $db->rollback();
            } catch (Throwable $ignored) {
            }
            error_log('requests insert: ' . $ex->getMessage());
            $errors[] = 'Nie udało się zapisać zgłoszenia. Spróbuj ponownie za chwilę'
                . ($phoneCompany !== '' ? ' albo zadzwoń: ' . $phoneCompany : '') . '.';
        }
    }
}

// ---------------------------------------------------------------- GET ?ok=1: ekran potwierdzenia
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ok'])) {
    $doneId = req_read_done_cookie();
    if ($doneId !== null) {
        $row = null;
        if ($doneId > 0) {
            try {
                $stmt = $db->prepare('SELECT `request_id`, `created_at`, `name`, `phone`, `email`, `vin`, `plate`, `odometer`, `drivable`, `preferred_time`, `description` FROM `requests` WHERE `request_id` = ?');
                $stmt->bind_param('i', $doneId);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc() ?: null;
                $stmt->close();
            } catch (Throwable $ex) {
                error_log('requests confirm: ' . $ex->getMessage());
            }
        }
        req_head('Zgłoszenie przyjęte');
        echo '<div class="print-head">' . ($company !== '' ? '<div class="company">' . req_e($company) . '</div>' : '') . '<div>Potwierdzenie przyjęcia zgłoszenia</div></div>';
        echo '<h1 class="screen-only">Dziękujemy, zgłoszenie zostało przyjęte</h1>';
        if ($row) {
            echo '<div class="ticket"><div class="ticket-label">Numer Twojego zgłoszenia</div>'
                . '<div class="ticket-number">' . req_e(req_number((int)$row['request_id'])) . '</div></div>';
        }
        echo '<p class="lead">Zapisz ten numer lub wydrukuj potwierdzenie. Przy kontakcie z warsztatem powołaj się na numer zgłoszenia. '
            . 'Zgłoszenie zostanie przeanalizowane w możliwie najkrótszym czasie.</p>';
        echo '<p>Pracujemy od poniedziałku do piątku w godzinach 8:00–16:00'
            . ($phoneCompany !== '' ? ', tel. <b>' . req_e($phoneCompany) . '</b>' : '') . '.</p>';
        if ($row) {
            echo '<table class="summary">';
            $line = static function (string $label, string $val): void {
                if ($val !== '') {
                    echo '<tr><th>' . req_e($label) . '</th><td>' . nl2br(req_e($val)) . '</td></tr>';
                }
            };
            $line('Data przyjęcia', (string)$row['created_at']);
            $line('Imię', (string)$row['name']);
            $line('Telefon', (string)$row['phone']);
            $line('E-mail', (string)$row['email']);
            $line('VIN', (string)$row['vin']);
            $line('Numer rejestracyjny', (string)$row['plate']);
            $line('Przebieg', $row['odometer'] !== null ? (string)$row['odometer'] . ' km' : '');
            $line('Auto na chodzie', $row['drivable'] === null ? '' : ((int)$row['drivable'] === 1 ? 'tak' : 'nie'));
            $line('Preferowany termin', (string)$row['preferred_time']);
            $line('Opis usterki', (string)$row['description']);
            echo '</table>';
        }
        echo '<p class="actions screen-only"><button type="button" class="btn" data-print>Drukuj potwierdzenie</button> '
            . '<a class="btn btn-light" href="index.php">Nowe zgłoszenie</a></p>';
        req_foot();
        exit;
    }
    // brak ważnego ciasteczka (np. link otwarty gdzie indziej): zwykły formularz
}

// ---------------------------------------------------------------- formularz
$chips = ['Hałas / stuki', 'Kontrolka na desce', 'Nie odpala', 'Hamulce', 'Wyciek', 'Zawieszenie', 'Przegląd / serwis'];
$token = req_form_token();

req_head('Zgłoszenie naprawy' . ($company !== '' ? ' – ' . $company : ''));
echo '<h1>Zgłoszenie naprawy</h1>';
if ($company !== '') {
    echo '<p class="sub">' . req_e($company) . '</p>';
}
echo '<p class="lead">Opisz usterkę, a my skontaktujemy się z Tobą w sprawie terminu. Pola oznaczone gwiazdką są wymagane.</p>';

if ($errors) {
    echo '<div class="errors" role="alert"><ul>';
    foreach ($errors as $er) {
        echo '<li>' . req_e($er) . '</li>';
    }
    echo '</ul></div>';
}

$v = static fn(string $k): string => req_e($values[$k]);
$sel = static fn(string $k, string $val): string => $values[$k] === $val ? ' checked' : '';
?>
<form method="post" action="index.php" autocomplete="on" novalidate>
    <input type="hidden" name="t" value="<?php echo req_e($token); ?>">
    <div class="hp" aria-hidden="true">
        <label>Nie wypełniaj tego pola <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
    </div>

    <label for="f-name">Imię *</label>
    <input type="text" id="f-name" name="name" maxlength="100" required autocomplete="given-name" value="<?php echo $v('name'); ?>">

    <label for="f-phone">Telefon *</label>
    <input type="tel" id="f-phone" name="phone" maxlength="30" required autocomplete="tel" inputmode="tel" value="<?php echo $v('phone'); ?>">

    <label for="f-email">E-mail <span class="opt">(opcjonalnie)</span></label>
    <input type="email" id="f-email" name="email" maxlength="150" autocomplete="email" value="<?php echo $v('email'); ?>">

    <label for="f-vin">VIN *</label>
    <input type="text" id="f-vin" name="vin" maxlength="30" required autocapitalize="characters" autocomplete="off" spellcheck="false" value="<?php echo $v('vin'); ?>">
    <div class="hint">VIN znajdziesz w dowodzie rejestracyjnym (pole E).</div>
    <div class="warn" data-vin-warn hidden>Typowy VIN ma 17 znaków (litery i cyfry, bez I, O, Q). Sprawdź, czy nie ma pomyłki. Możesz mimo to wysłać zgłoszenie.</div>

    <div class="row">
        <div>
            <label for="f-plate">Numer rejestracyjny <span class="opt">(opcjonalnie)</span></label>
            <input type="text" id="f-plate" name="plate" maxlength="20" autocapitalize="characters" autocomplete="off" value="<?php echo $v('plate'); ?>">
        </div>
        <div>
            <label for="f-odo">Przebieg, km <span class="opt">(opcjonalnie)</span></label>
            <input type="text" id="f-odo" name="odometer" maxlength="12" inputmode="numeric" autocomplete="off" value="<?php echo $v('odometer'); ?>">
        </div>
    </div>

    <fieldset>
        <legend>Czy auto jest na chodzie?</legend>
        <label class="radio"><input type="radio" name="drivable" value="1"<?php echo $sel('drivable', '1'); ?>> Tak</label>
        <label class="radio"><input type="radio" name="drivable" value="0"<?php echo $sel('drivable', '0'); ?>> Nie</label>
        <label class="radio"><input type="radio" name="drivable" value=""<?php echo $values['drivable'] === '' ? ' checked' : ''; ?>> Nie wiem</label>
    </fieldset>

    <label for="f-desc">Opis usterki *</label>
    <div class="chips" data-chips>
        <?php foreach ($chips as $c): ?>
            <button type="button" class="chip" data-chip="<?php echo req_e($c); ?>"><?php echo req_e($c); ?></button>
        <?php endforeach; ?>
    </div>
    <textarea id="f-desc" name="description" rows="6" maxlength="2000" required
        placeholder="Co się dzieje? Kiedy (zimny / ciepły silnik, jazda, postój)? Czy świeci się kontrolka?"><?php echo $v('description'); ?></textarea>

    <label for="f-time">Preferowany termin <span class="opt">(opcjonalnie)</span></label>
    <input type="text" id="f-time" name="preferred_time" maxlength="100" placeholder="np. najlepiej po 15:00" value="<?php echo $v('preferred_time'); ?>">

    <button type="submit" class="btn btn-main">Wyślij zgłoszenie</button>

    <p class="rodo">Podane dane wykorzystamy wyłącznie do kontaktu w sprawie zgłoszonej naprawy. Zgłoszenia, które nie zostaną zrealizowane, są po jakimś czasie usuwane.
        <?php $pu = trim((string)($cfg['privacy_url'] ?? '')); if ($pu !== '' && preg_match('~^https?://~i', $pu)): ?>
            <a href="<?php echo req_e($pu); ?>">Polityka prywatności</a>
        <?php endif; ?>
    </p>
</form>
<?php
req_foot();
