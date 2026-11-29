<?php

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/password_reset_helper.php';

if (isLoggedIn()) {
    header('Location: index.php');
    exit;
}

$error = '';
$emailInput = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $emailInput = inputString($_POST, 'email');
    $lastRequest = (int)($_SESSION['reset_last_request'] ?? 0);

    if (!verifyCsrfToken()) {
        $error = 'Sesi formulir sudah kedaluwarsa. Silakan coba lagi.';
    } elseif ($emailInput === '' || !filter_var($emailInput, FILTER_VALIDATE_EMAIL)) {
        $error = 'Masukkan alamat email yang valid.';
    } elseif (time() - $lastRequest < RESET_REQUEST_COOLDOWN) {
        $error = 'Tunggu ' . (RESET_REQUEST_COOLDOWN - (time() - $lastRequest)) . ' detik sebelum meminta kode lagi.';
    } else {
        $_SESSION['reset_last_request'] = time();
        $result = requestPasswordReset($conn, $emailInput);

        $_SESSION['reset_email'] = $emailInput;
        if ($result['dev_code'] !== null) {
            $_SESSION['reset_dev_code'] = $result['dev_code'];
        } else {
            unset($_SESSION['reset_dev_code']);
        }

        // Pesan sama untuk email terdaftar maupun tidak, agar akun tidak bisa ditebak
        setFlash('success', 'Jika email terdaftar, kode 6 digit sudah dikirim. Cek kotak masuk (dan folder spam).');
        header('Location: reset_password.php');
        exit;
    }
}

$pageTitle = 'Lupa Sandi';
require_once __DIR__ . '/header.php';
?>

<link rel="stylesheet" href="forgot_password.css">

<div class="ah-fade-up forgot-container">
    <div class="forgot-card">
        <div class="forgot-heading">
            <div class="forgot-icon">
                <i class="fa-solid fa-key"></i>
            </div>
            <h1 class="forgot-title">Lupa Sandi?</h1>
            <p class="forgot-description">Masukkan email akunmu. Kami kirim kode acak 6 digit untuk mengubah sandi.</p>
        </div>

        <?php if ($error !== ''): ?>
            <div class="forgot-error">
                <i class="fa-solid fa-circle-exclamation forgot-error-icon"></i>
                <span><?= e($error) ?></span>
            </div>
        <?php endif; ?>

        <form method="POST" action="forgot_password.php" class="forgot-form">
            <?= csrfField() ?>
            <div>
                <label for="email" class="forgot-label">Email Terdaftar</label>
                <div class="forgot-input-wrap">
                    <span class="forgot-input-icon">
                        <i class="fa-solid fa-envelope"></i>
                    </span>
                    <input
                        type="email"
                        id="email"
                        name="email"
                        value="<?= e($emailInput) ?>"
                        maxlength="<?= FIELD_MAX['email'] ?>"
                        required
                        autofocus
                        placeholder="nama@gmail.com"
                        class="forgot-input"
                    >
                </div>
            </div>

            <button type="submit" class="forgot-submit">
                Kirim Kode ke Email
            </button>
        </form>

        <p class="forgot-back">
            Sudah ingat?
            <a href="login.php" class="forgot-back-link">Kembali ke Masuk</a>
        </p>
    </div>
</div>

<?php require_once __DIR__ . '/footer.php'; ?>