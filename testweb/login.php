<?php

require_once __DIR__ . '/database.php';

if (isLoggedIn()) {
    header('Location: index.php');
    exit;
}

const DUMMY_PASSWORD_HASH = '$2y$10$92IXUNpkjO0rOQ5byMi.YerDsDxM/63jDEm6IpoBpV7.gTERiOW1e';

$error = '';
$emailInput = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $emailInput = inputString($_POST, 'email');
    $passwordInput = inputRaw($_POST, 'password');

    if (!verifyCsrfToken()) {
        $error = 'Sesi formulir sudah kedaluwarsa. Silakan coba masuk kembali.';
    } elseif ($emailInput === '' || $passwordInput === '') {
        $error = 'Email dan password wajib diisi.';
    } elseif (isLoginThrottled($conn, $emailInput)) {
        $error = 'Terlalu banyak percobaan masuk yang gagal. Silakan coba lagi dalam ' . intdiv(LOGIN_LOCK_SECONDS, 60) . ' menit.';
    } else {
        $stmt = mysqli_prepare($conn, "SELECT id, name, email, password, role, fav_role, mmr_points FROM users WHERE email = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, "s", $emailInput);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $user = mysqli_fetch_assoc($res) ?: null;
        mysqli_stmt_close($stmt);

        $isValidPassword = password_verify($passwordInput, $user['password'] ?? DUMMY_PASSWORD_HASH) && $user !== null;

        if ($isValidPassword) {
            clearLoginFailures($conn, $emailInput);
            startUserSession($user);

            setFlash('success', 'Selamat datang kembali, ' . $user['name'] . '.');
            header('Location: index.php');
            exit;
        } else {
            recordLoginFailure($conn, $emailInput);
            $error = 'Email atau password tidak sesuai.';
        }
    }
}

$pageTitle = 'Masuk Akun';
require_once __DIR__ . '/header.php';
?>
<link rel="stylesheet" href="login.css">

<div class="ah-fade-up login-page">
    <div class="login-card">
        <div class="login-heading">
            <div class="login-icon">
                <i class="fa-solid fa-bolt login-icon-symbol"></i>
            </div>
            <h1 class="login-title">Masuk ke ArenaHub</h1>
            <p class="login-subtitle">Gunakan akun terdaftar untuk mengelola roster dan MMR</p>
        </div>

        <?php if ($error !== ''): ?>
            <div class="login-error">
                <i class="fa-solid fa-circle-exclamation login-error-icon"></i>
                <span><?= e($error) ?></span>
            </div>
        <?php endif; ?>

        <form method="POST" action="login.php" class="login-form">
            <?= csrfField() ?>
            <div>
                <label for="email" class="login-label">Email</label>
                <div class="login-input-wrap">
                    <span class="login-input-icon">
                        <i class="fa-solid fa-envelope login-input-icon-symbol"></i>
                    </span>
                    <input
                        type="email"
                        id="email"
                        name="email"
                        value="<?= e($emailInput) ?>"
                        maxlength="<?= FIELD_MAX['email'] ?>"
                        required
                        placeholder="nama@unesa.ac.id"
                        class="login-control login-control-with-icon"
                    >
                </div>
            </div>

            <div>
                <div class="login-password-heading">
                    <label for="password" class="login-label">Password</label>
                    <a href="forgot_password.php" class="login-forgot-link">Lupa sandi?</a>
                </div>
                <div class="login-input-wrap">
                    <span class="login-input-icon">
                        <i class="fa-solid fa-lock login-input-icon-symbol"></i>
                    </span>
                    <input
                        type="password"
                        id="password"
                        name="password"
                        required
                        placeholder="Masukkan password"
                        class="login-control login-control-with-icon"
                    >
                </div>
            </div>

            <button type="submit" class="login-submit">
                Masuk
            </button>
        </form>

        <?php if (isLocalRequest()): ?>
        <div class="login-quick-fill">
            <span class="login-quick-fill-label">Quick Fill:</span>
            <div class="login-quick-fill-actions">
                <button
                    type="button"
                    onclick="document.getElementById('email').value='andrean@unesa.ac.id'; document.getElementById('password').value='password123';"
                    class="login-quick-button login-quick-player"
                >
                    Player
                </button>
                <button
                    type="button"
                    onclick="document.getElementById('email').value='admin@arenahub.id'; document.getElementById('password').value='password123';"
                    class="login-quick-button login-quick-admin"
                >
                    Admin
                </button>
            </div>
        </div>
        <?php endif; ?>

        <p class="login-footer">
            Belum punya akun?
            <a href="register.php" class="login-register-link">Daftar Akun</a>
        </p>
    </div>
</div>

<?php require_once __DIR__ . '/footer.php'; ?>