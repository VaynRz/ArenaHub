<?php

require_once __DIR__ . '/database.php';

if (isLoggedIn()) {
    header('Location: index.php');
    exit;
}

$roleOptions = getRoleOptionsFromDb($conn);
$allowedRoles = flattenRoleOptions($roleOptions);

$error = '';
$name = '';
$email = '';
$favRole = $allowedRoles[0] ?? 'Jungler';
$contactInfo = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = inputString($_POST, 'name');
    $email = inputString($_POST, 'email');
    $favRole = inputString($_POST, 'fav_role', $favRole);
    $contactInfo = inputString($_POST, 'contact_info');
    $password = inputRaw($_POST, 'password');
    $confirmPassword = inputRaw($_POST, 'confirm_password');

    if (!verifyCsrfToken()) {
        $error = 'Sesi formulir sudah kedaluwarsa. Silakan kirim ulang formulir.';
    } elseif (!checkActionRateLimit($conn, 'register', 5, 600)) {
        $error = 'Terlalu banyak percobaan pendaftaran. Silakan tunggu beberapa menit lagi.';
    } elseif ($name === '' || $email === '' || $contactInfo === '' || $password === '') {
        $error = 'Semua kolom wajib diisi.';
    } elseif (textLength($name) > FIELD_MAX['name']) {
        $error = 'Nama lengkap maksimal ' . FIELD_MAX['name'] . ' karakter.';
    } elseif (isReservedDisplayName($name)) {
        $error = 'Nama tidak boleh menggunakan kata yang menyerupai akun resmi atau administrator.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Format alamat email tidak valid.';
    } elseif (textLength($email) > FIELD_MAX['email']) {
        $error = 'Email maksimal ' . FIELD_MAX['email'] . ' karakter.';
    } elseif (textLength($contactInfo) > FIELD_MAX['contact']) {
        $error = 'Kontak Discord / WhatsApp maksimal ' . FIELD_MAX['contact'] . ' karakter.';
    } elseif (!in_array($favRole, $allowedRoles, true)) {
        $error = 'Role andalan yang dipilih tidak valid.';
    } elseif (strlen($password) < 6) {
        $error = 'Password minimal 6 karakter.';
    } elseif (strlen($password) > FIELD_MAX['password']) {
        $error = 'Password maksimal ' . FIELD_MAX['password'] . ' karakter.';
    } elseif ($password !== $confirmPassword) {
        $error = 'Konfirmasi password tidak cocok.';
    } else {
        $stmtCheck = mysqli_prepare($conn, "SELECT id FROM users WHERE email = ? LIMIT 1");
        mysqli_stmt_bind_param($stmtCheck, "s", $email);
        mysqli_stmt_execute($stmtCheck);
        $resCheck = mysqli_stmt_get_result($stmtCheck);
        $existing = mysqli_fetch_assoc($resCheck);
        mysqli_stmt_close($stmtCheck);

        if ($existing) {
            $error = 'Email tersebut sudah terdaftar.';
        } else {
            $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
            $initialMmr = 1000;
            $defaultUserRole = 'user';
            $newUserId = 0;

            try {
                $stmtIns = mysqli_prepare(
                    $conn,
                    "INSERT INTO users (name, email, password, role, fav_role, contact_info, mmr_points) VALUES (?, ?, ?, ?, ?, ?, ?)"
                );
                mysqli_stmt_bind_param(
                    $stmtIns,
                    "ssssssi",
                    $name,
                    $email,
                    $hashedPassword,
                    $defaultUserRole,
                    $favRole,
                    $contactInfo,
                    $initialMmr
                );
                mysqli_stmt_execute($stmtIns);
                $newUserId = (int)mysqli_insert_id($conn);
                mysqli_stmt_close($stmtIns);
            } catch (mysqli_sql_exception $e) {
                $error = isDuplicateKeyError($e)
                    ? 'Email tersebut sudah terdaftar.'
                    : 'Gagal menyimpan akun. Silakan coba lagi.';
            }

            if ($newUserId > 0) {
                startUserSession([
                    'id'         => $newUserId,
                    'name'       => $name,
                    'role'       => $defaultUserRole,
                    'fav_role'   => $favRole,
                    'mmr_points' => $initialMmr,
                ]);

                setFlash('success', 'Akun berhasil dibuat dengan modal awal 1000 MMR.');
                header('Location: index.php');
                exit;
            }
        }
    }
}

$pageTitle = 'Daftar Akun';
require_once __DIR__ . '/header.php';
?>
<link rel="stylesheet" href="register.css?v=<?= (int)@filemtime(__DIR__ . '/register.css') ?>">

<div class="register-page">
    <div class="register-card">
        <div class="register-heading">
            <div class="register-icon">
                <i class="fa-solid fa-user-plus register-icon-symbol"></i>
            </div>
            <h1 class="register-title">Daftar Akun Pemain</h1>
            <p class="register-subtitle">Pilih role utama untuk mengaktifkan Smart Role Matchmaking</p>
        </div>

        <?php if ($error !== ''): ?>
            <div class="register-error">
                <i class="fa-solid fa-circle-exclamation register-error-icon"></i>
                <span><?= e($error) ?></span>
            </div>
        <?php endif; ?>

        <form method="POST" action="register.php" class="register-form">
            <?= csrfField() ?>
            <div>
                <label for="name" class="register-label">Nama Lengkap</label>
                <input
                    type="text"
                    id="name"
                    name="name"
                    value="<?= e($name) ?>"
                    maxlength="<?= FIELD_MAX['name'] ?>"
                    required
                    placeholder="Nama pemain"
                    class="register-control"
                >
            </div>

            <div class="register-grid">
                <div>
                    <label for="email" class="register-label">Email</label>
                    <input
                        type="email"
                        id="email"
                        name="email"
                        value="<?= e($email) ?>"
                        maxlength="<?= FIELD_MAX['email'] ?>"
                        required
                        placeholder="nama@unesa.ac.id"
                        class="register-control"
                    >
                </div>

                <div>
                    <label for="contact_info" class="register-label">Discord / WhatsApp</label>
                    <input
                        type="text"
                        id="contact_info"
                        name="contact_info"
                        value="<?= e($contactInfo) ?>"
                        maxlength="<?= FIELD_MAX['contact'] ?>"
                        required
                        placeholder="username_discord / 0812..."
                        class="register-control"
                    >
                </div>
            </div>

            <div>
                <label for="fav_role" class="register-label">
                    Role Andalan
                </label>
                <select
                    id="fav_role"
                    name="fav_role"
                    class="register-control"
                >
                    <?php foreach ($roleOptions as $groupLabel => $roles): ?>
                        <optgroup label="<?= e((string)$groupLabel) ?>">
                            <?php foreach ($roles as $roleItem): ?>
                                <option value="<?= e($roleItem) ?>" <?= $favRole === $roleItem ? 'selected' : '' ?>>
                                    <?= e((string)$groupLabel) ?> - <?= e($roleItem) ?>
                                </option>
                            <?php endforeach; ?>
                        </optgroup>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="register-grid">
                <div>
                    <label for="password" class="register-label">Password</label>
                    <input
                        type="password"
                        id="password"
                        name="password"
                        maxlength="<?= FIELD_MAX['password'] ?>"
                        required
                        placeholder="Min. 6 karakter"
                        class="register-control"
                    >
                </div>

                <div>
                    <label for="confirm_password" class="register-label">Konfirmasi Password</label>
                    <input
                        type="password"
                        id="confirm_password"
                        name="confirm_password"
                        maxlength="<?= FIELD_MAX['password'] ?>"
                        required
                        placeholder="Ulangi password"
                        class="register-control"
                    >
                </div>
            </div>

            <button
                type="submit"
                class="register-submit"
            >
                Buat Akun Pemain
            </button>
        </form>

        <p class="register-footer">
            Sudah punya akun?
            <a href="login.php" class="register-link">Masuk</a>
        </p>
    </div>
</div>

<?php require_once __DIR__ . '/footer.php'; ?>