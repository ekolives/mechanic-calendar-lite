<?php
require_once __DIR__ . '/_bootstrap.php';
require_admin(); // ustawienia dokumentów (dane firmy, polityka) tylko administrator

$s = doc_settings($conn);
$privacyUrl = doc_privacy_url();
$pageTitle = 'Ustawienia dokumentów';
include __DIR__ . '/_header.php';
?>
<section class="settings-card">
    <div class="settings-card-head">
        <h2>Dane firmy na wydruku</h2>
        <p>Dane z tego formularza trafiają do nagłówka i stopki wydruku (szablon: documents/templates/print.html).</p>
    </div>
    <form method="post" action="backend/save_settings.php" enctype="multipart/form-data" class="settings-form">
        <?php echo csrf_field(); ?>
        <div class="settings-grid">
            <div class="settings-field settings-field-wide">
                <label for="company_name">Nazwa firmy</label>
                <input id="company_name" type="text" name="company_name" value="<?php echo $h($s['company_name'] ?? ''); ?>" maxlength="255">
            </div>
            <div class="settings-field settings-field-wide">
                <label for="company_address">Adres</label>
                <input id="company_address" type="text" name="company_address" value="<?php echo $h($s['company_address'] ?? ''); ?>" maxlength="255">
            </div>
            <div class="settings-field">
                <label for="company_nip">NIP</label>
                <input id="company_nip" type="text" name="company_nip" value="<?php echo $h($s['company_nip'] ?? ''); ?>" maxlength="13" inputmode="numeric" title="NIP: dokładnie 10 cyfr" autocomplete="off">
            </div>
            <div class="settings-field">
                <label for="company_phone">Telefon</label>
                <input id="company_phone" type="text" name="company_phone" value="<?php echo $h($s['company_phone'] ?? ''); ?>" maxlength="50">
            </div>
            <div class="settings-field">
                <label for="company_email">E-mail</label>
                <input id="company_email" type="email" name="company_email" value="<?php echo $h($s['company_email'] ?? ''); ?>" maxlength="255">
            </div>
            <div class="settings-field settings-field-wide">
                <label for="company_footer">Stopka wydruku (dodatkowy tekst, np. konto, zastrzeżenia)</label>
                <textarea id="company_footer" name="company_footer" rows="4" maxlength="2000"><?php echo $h($s['company_footer'] ?? ''); ?></textarea>
            </div>
            <div class="settings-field settings-field-wide">
                <label for="privacy_text">Polityka prywatności (treść strony dla klienta; puste = tekst domyślny)</label>
                <textarea id="privacy_text" name="privacy_text" rows="12" maxlength="20000" placeholder="<?php echo $h('Zostaw puste, aby użyć tekstu domyślnego'); ?>"><?php echo $h($s['privacy_text'] ?? ''); ?></textarea>
                <p class="settings-hint">Strona publiczna (bez logowania), na którą wskazuje link na wydruku: <a href="<?php echo $h($privacyUrl); ?>" target="_blank" rel="noopener"><?php echo $h($privacyUrl); ?></a>. Tekst domyślny jest wzorem – warto go omówić z księgową.</p>
            </div>
            <div class="settings-field settings-field-wide">
                <label class="settings-check"><input type="checkbox" name="print_rodo" value="1" <?php echo ($s['print_rodo'] ?? '1') === '1' ? 'checked' : ''; ?>> <span>Drukuj klauzulę RODO i link do polityki w stopce dokumentu</span></label>
            </div>
            <div class="settings-field">
                <label for="validity_days">Domyślna ważność wyceny (dni)</label>
                <input id="validity_days" type="number" name="validity_days" min="1" max="365" value="<?php echo (int)doc_validity_days($s); ?>">
            </div>
            <div class="settings-field settings-field-wide">
                <label for="logo">Logo (PNG, JPG, GIF lub WebP, maks. 500 KB)</label>
                <?php if (!empty($s['logo_data'])): ?>
                    <img class="docs-logo-preview" src="<?php echo $h($s['logo_data']); ?>" alt="Logo">
                    <label class="settings-check"><input type="checkbox" name="remove_logo" value="1"> <span>Usuń logo</span></label>
                <?php endif; ?>
                <input id="logo" type="file" name="logo" accept="image/png,image/jpeg,image/gif,image/webp">
            </div>
        </div>
        <div class="settings-form-actions">
            <button type="submit" class="settings-btn settings-btn-primary">Zapisz</button>
        </div>
    </form>
</section>
<?php include __DIR__ . '/_footer.php'; ?>
