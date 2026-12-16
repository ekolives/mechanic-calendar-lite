<?php
if (!isset($conn) || $user_system_permissions != 1) {
    http_response_code(403);
    exit;
}

require_once __DIR__ . '/../sys-backend/documents_lib.php';

$documentSettings = doc_settings($conn);
$privacyUrl = doc_privacy_url();
$h = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<div class="settings-page">
    <a href="index.php?tab=5" class="settings-back-link">
        <span class="settings-back-icon" aria-hidden="true">←</span>
        <span>Wszystkie ustawienia</span>
    </a>

    <section class="settings-card">
        <div class="settings-card-head">
            <h2>Dokumenty</h2>
            <p>Dane firmy, logo, polityka prywatności i domyślne ustawienia wydruków.</p>
        </div>
        <form method="post" action="../documents/backend/save_settings.php" enctype="multipart/form-data" class="settings-form">
            <?php echo csrf_field(); ?>
            <div class="settings-grid">
                <div class="settings-field settings-field-wide">
                    <label for="company_name">Nazwa firmy</label>
                    <input id="company_name" type="text" name="company_name" value="<?php echo $h($documentSettings['company_name'] ?? ''); ?>" maxlength="255">
                </div>
                <div class="settings-field settings-field-wide">
                    <label for="company_address">Adres</label>
                    <input id="company_address" type="text" name="company_address" value="<?php echo $h($documentSettings['company_address'] ?? ''); ?>" maxlength="255">
                </div>
                <div class="settings-field">
                    <label for="company_nip">NIP</label>
                    <input id="company_nip" type="text" name="company_nip" value="<?php echo $h($documentSettings['company_nip'] ?? ''); ?>" maxlength="13" inputmode="numeric" title="NIP: dokładnie 10 cyfr" autocomplete="off">
                </div>
                <div class="settings-field">
                    <label for="company_phone">Telefon</label>
                    <input id="company_phone" type="text" name="company_phone" value="<?php echo $h($documentSettings['company_phone'] ?? ''); ?>" maxlength="50">
                </div>
                <div class="settings-field">
                    <label for="company_email">E-mail</label>
                    <input id="company_email" type="email" name="company_email" value="<?php echo $h($documentSettings['company_email'] ?? ''); ?>" maxlength="255">
                </div>
                <div class="settings-field settings-field-wide">
                    <label for="company_footer">Stopka wydruku (dodatkowy tekst, np. konto, zastrzeżenia)</label>
                    <textarea id="company_footer" name="company_footer" rows="4" maxlength="2000"><?php echo $h($documentSettings['company_footer'] ?? ''); ?></textarea>
                </div>
                <div class="settings-field settings-field-wide">
                    <label for="privacy_text">Polityka prywatności (treść strony dla klienta; puste = tekst domyślny)</label>
                    <textarea id="privacy_text" name="privacy_text" rows="12" maxlength="20000" placeholder="<?php echo $h('Zostaw puste, aby użyć tekstu domyślnego'); ?>"><?php echo $h($documentSettings['privacy_text'] ?? ''); ?></textarea>
                    <p class="settings-hint">Strona publiczna, na którą wskazuje link na wydruku: <a href="<?php echo $h($privacyUrl); ?>" target="_blank" rel="noopener"><?php echo $h($privacyUrl); ?></a>. Tekst domyślny warto omówić z księgową.</p>
                </div>
                <div class="settings-field settings-field-wide">
                    <label class="settings-check"><input type="checkbox" name="print_rodo" value="1" <?php echo ($documentSettings['print_rodo'] ?? '1') === '1' ? 'checked' : ''; ?>> <span>Drukuj klauzulę RODO i link do polityki w stopce dokumentu</span></label>
                </div>
                <div class="settings-field">
                    <label for="validity_days">Domyślna ważność wyceny (dni)</label>
                    <input id="validity_days" type="number" name="validity_days" min="1" max="365" value="<?php echo (int)doc_validity_days($documentSettings); ?>">
                </div>
                <div class="settings-field settings-field-wide">
                    <label for="logo">Logo (PNG, JPG, GIF lub WebP, maks. 500 KB)</label>
                    <?php if (!empty($documentSettings['logo_data'])): ?>
                        <img class="docs-logo-preview" src="<?php echo $h($documentSettings['logo_data']); ?>" alt="Logo">
                        <label class="settings-check"><input type="checkbox" name="remove_logo" value="1"> <span>Usuń logo</span></label>
                    <?php endif; ?>
                    <input id="logo" type="file" name="logo" accept="image/png,image/jpeg,image/gif,image/webp">
                </div>
            </div>
            <div class="settings-form-actions">
                <button type="submit" class="settings-btn settings-btn-primary">Zapisz ustawienia dokumentów</button>
            </div>
        </form>
    </section>
</div>
