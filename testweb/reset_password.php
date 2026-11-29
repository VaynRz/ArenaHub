<?php

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/password_reset_helper.php';

if (isLoggedIn()) {
    header('Location: index.php');
    exit;
}

$error = '';
$emailInput = inputString($_POST, 'email', (string)($_SESSION['reset_email'] ?? ''));
$devCode = isLocalRequest() ? (string)($_SESSION['reset_dev_code'] ?? '') : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $code = preg_replace('/\D/', '', inputRaw($_POST, 'code')) ?? '';
    $password = inputRaw($_POST, 'password');
    $confirmPassword = inputRaw($_POST, 'confirm_password');

    if (!verifyCsrfToken()) {
        $error = 'Sesi formulir sudah kedaluwarsa. Silakan coba lagi.';
    } elseif ($emailInput === '' || !filter_var($emailInput, FILTER_VALIDATE_EMAIL)) {
        $error = 'Masukkan alamat email yang valid.';
    } elseif (strlen($code) !== 6) {
        $error = 'Kode harus 6 digit angka.';
    } elseif (strlen($password) < 6) {
        $error = 'Password baru minimal 6 karakter.';
    } elseif (strlen($password) > FIELD_MAX['password']) {
        $error = 'Password maksimal ' . FIELD_MAX['password'] . ' karakter.';
    } elseif ($password !== $confirmPassword) {
        $error = 'Konfirmasi password tidak cocok.';
    } else {
        $failure = resetPasswordWithCode($conn, $emailInput, $code, $password);
        if ($failure === null) {
            unset($_SESSION['reset_email'], $_SESSION['reset_dev_code'], $_SESSION['reset_last_request']);
            setFlash('success', 'Password berhasil diubah. Silakan masuk dengan password baru.');
            header('Location: login.php');
            exit;
        }
        $error = $failure;
    }
}

$pageTitle = 'Atur Ulang Sandi';
require_once __DIR__ . '/header.php';

$inputClass = 'reset-password-form__input';
$labelClass = 'reset-password-form__label';
?>

<link rel="stylesheet" href="reset_password.css">

<div class="ah-fade-up reset-password-page">
    <div class="reset-password-card">
        <div class="reset-password-header">
            <div class="reset-password-header__icon">
                <i class="fa-solid fa-shield-halved"></i>
            </div>
            <h1 class="reset-password-header__title">Atur Ulang Sandi</h1>
            <p class="reset-password-header__text">Masukkan kode 6 digit dari email, lalu buat sandi baru. Kode berlaku <?= RESET_CODE_TTL_MINUTES ?> menit.</p>
        </div>

        <?php if ($devCode !== ''): ?>
            <div class="reset-password-dev">
                <p class="reset-password-dev__title"><i class="fa-solid fa-flask reset-password-dev__title-icon"></i> Mode uji lokal (email belum dikonfigurasi)</p>
                <p class="reset-password-dev__text">Kode reset kamu: <span class="reset-password-dev__code font-mono-num"><?= e($devCode) ?></span></p>
                <p class="reset-password-dev__hint">Isi <code>mail_config.php</code> agar kode dikirim ke Gmail. Kotak ini hanya tampil di localhost.</p>
            </div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <div class="reset-password-error">
                <i class="fa-solid fa-circle-exclamation reset-password-error__icon"></i>
                <span><?= e($error) ?></span>
            </div>
        <?php endif; ?>

        <form method="POST" action="reset_password.php" class="reset-password-form" autocomplete="off">
            <?= csrfField() ?>
            <div>
                <label for="email" class="<?= $labelClass ?>">Email</label>
                <div class="reset-password-form__field">
                    <span class="reset-password-form__field-icon"><i class="fa-solid fa-envelope"></i></span>
                    <input type="email" id="email" name="email" value="<?= e($emailInput) ?>" maxlength="<?= FIELD_MAX['email'] ?>" required class="<?= $inputClass ?>">
                </div>
            </div>

            <div>
                <label for="code" class="<?= $labelClass ?>">Kode dari Email</label>
                <div class="reset-password-form__field">
                    <span class="reset-password-form__field-icon"><i class="fa-solid fa-hashtag"></i></span>
                    <input type="text" id="code" name="code" inputmode="numeric" pattern="[0-9 ]{6,7}" maxlength="7" required placeholder="123456" class="<?= $inputClass ?> reset-password-form__input--code font-mono-num">
                </div>
            </div>

            <div>
                <label for="password" class="<?= $labelClass ?>">Password Baru</label>
                <div class="reset-password-form__field">
                    <span class="reset-password-form__field-icon"><i class="fa-solid fa-lock"></i></span>
                    <input type="password" id="password" name="password" required minlength="6" placeholder="Minimal 6 karakter" class="<?= $inputClass ?>">
                </div>
            </div>

            <div>
                <label for="confirm_password" class="<?= $labelClass ?>">Ulangi Password Baru</label>
                <div class="reset-password-form__field">
                    <span class="reset-password-form__field-icon"><i class="fa-solid fa-lock"></i></span>
                    <input type="password" id="confirm_password" name="confirm_password" required minlength="6" placeholder="Ketik ulang password" class="<?= $inputClass ?>">
                </div>
            </div>

            <button type="submit" class="reset-password-form__submit">
                Simpan Password Baru
            </button>
        </form>

        <p class="reset-password-footer">
            Belum menerima kode?
            <a href="forgot_password.php" class="reset-password-footer__link">Kirim ulang</a>
        </p>
    </div>
</div>

<?php require_once __DIR__ . '/footer.php'; ?>