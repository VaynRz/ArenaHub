<?php
/**
 * Logika "Lupa Sandi": kode acak 6 digit dikirim ke email pengguna.
 * Kode disimpan sebagai hash, berlaku singkat, dan percobaannya dibatasi.
 */

require_once __DIR__ . '/mail_helper.php';

const RESET_CODE_TTL_MINUTES   = 10;
const RESET_MAX_REQUESTS_HOUR  = 3;
const RESET_MAX_WRONG_ATTEMPTS = 5;
const RESET_REQUEST_COOLDOWN   = 60;   // detik, per sesi browser

/**
 * Membuat dan mengirim kode. Hasil sengaja tidak membocorkan apakah email terdaftar.
 *
 * @return array{dev_code: ?string}
 */
function requestPasswordReset(mysqli $conn, string $email): array {
    $result = ['dev_code' => null];

    $stmt = mysqli_prepare($conn, "SELECT id, name, email FROM users WHERE email = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, "s", $email);
    mysqli_stmt_execute($stmt);
    $user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) ?: null;
    mysqli_stmt_close($stmt);
    if ($user === null) {
        return $result;
    }
    $userId = (int)$user['id'];

    // Batasi jumlah permintaan kode per jam
    $stmt = mysqli_prepare($conn, "SELECT COUNT(*) AS c FROM password_resets WHERE user_id = ? AND created_at > (NOW() - INTERVAL 1 HOUR)");
    mysqli_stmt_bind_param($stmt, "i", $userId);
    mysqli_stmt_execute($stmt);
    $recent = (int)(mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))['c'] ?? 0);
    mysqli_stmt_close($stmt);
    if ($recent >= RESET_MAX_REQUESTS_HOUR) {
        return $result;
    }

    // Kode lama yang belum dipakai dibatalkan
    $stmt = mysqli_prepare($conn, "UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL");
    mysqli_stmt_bind_param($stmt, "i", $userId);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    $code = (string)random_int(100000, 999999);
    $hash = password_hash($code, PASSWORD_DEFAULT);
    $ttl  = RESET_CODE_TTL_MINUTES;
    $stmt = mysqli_prepare($conn, "INSERT INTO password_resets (user_id, code_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL $ttl MINUTE))");
    mysqli_stmt_bind_param($stmt, "is", $userId, $hash);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    $name    = (string)$user['name'];
    $subject = 'Kode reset sandi ArenaHub';
    $text    = "Halo $name,\n\nKode untuk mengubah sandi ArenaHub kamu adalah:\n\n    $code\n\n"
             . "Kode berlaku $ttl menit dan hanya bisa dipakai sekali.\n"
             . "Jika kamu tidak merasa memintanya, abaikan email ini; sandimu tidak berubah.\n\nTim ArenaHub";
    $html    = '<div style="font-family:Arial,sans-serif;max-width:480px;margin:auto;padding:24px;background:#0f172a;color:#e2e8f0;border-radius:16px">'
             . '<h2 style="margin:0 0 12px;color:#fff">Reset sandi ArenaHub</h2>'
             . '<p>Halo ' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . ', gunakan kode berikut untuk mengubah sandimu:</p>'
             . '<p style="font-size:32px;letter-spacing:8px;font-weight:bold;text-align:center;background:#020617;border-radius:12px;padding:16px;color:#60a5fa">' . $code . '</p>'
             . '<p style="font-size:13px;color:#94a3b8">Berlaku ' . $ttl . ' menit dan hanya bisa dipakai sekali. Jika bukan kamu yang memintanya, abaikan email ini.</p></div>';

    if (isMailConfigured()) {
        [$sent, $err] = sendMail((string)$user['email'], $subject, $text, $html);
        if (!$sent) {
            error_log('[ArenaHub] Gagal mengirim email reset sandi: ' . $err);
        }
    } else {
        // Mode uji lokal: tulis ke log, tampilkan di layar hanya untuk localhost
        @file_put_contents(
            __DIR__ . '/mail_outbox.log',
            '[' . date('Y-m-d H:i:s') . '] Ke: ' . $user['email'] . ' | Kode reset: ' . $code . "\n",
            FILE_APPEND | LOCK_EX
        );
        if (isLocalRequest()) {
            $result['dev_code'] = $code;
        }
    }

    return $result;
}

/**
 * Memverifikasi kode lalu mengganti sandi.
 *
 * @return ?string pesan galat, atau null jika berhasil
 */
function resetPasswordWithCode(mysqli $conn, string $email, string $code, string $newPassword): ?string {
    $generic = 'Kode salah atau sudah kedaluwarsa. Periksa kembali atau minta kode baru.';

    $stmt = mysqli_prepare($conn, "SELECT id FROM users WHERE email = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, "s", $email);
    mysqli_stmt_execute($stmt);
    $user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) ?: null;
    mysqli_stmt_close($stmt);
    if ($user === null) {
        return $generic;
    }
    $userId = (int)$user['id'];

    $stmt = mysqli_prepare(
        $conn,
        "SELECT id, code_hash, attempts FROM password_resets
         WHERE user_id = ? AND used_at IS NULL AND expires_at > NOW()
         ORDER BY id DESC LIMIT 1"
    );
    mysqli_stmt_bind_param($stmt, "i", $userId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) ?: null;
    mysqli_stmt_close($stmt);
    if ($row === null) {
        return $generic;
    }

    $resetId = (int)$row['id'];
    if ((int)$row['attempts'] >= RESET_MAX_WRONG_ATTEMPTS) {
        return 'Terlalu banyak kode yang salah. Minta kode baru terlebih dahulu.';
    }

    if (!password_verify($code, (string)$row['code_hash'])) {
        $stmt = mysqli_prepare($conn, "UPDATE password_resets SET attempts = attempts + 1 WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "i", $resetId);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        return $generic;
    }

    $hashed = password_hash($newPassword, PASSWORD_DEFAULT);
    mysqli_begin_transaction($conn);
    try {
        $stmt = mysqli_prepare($conn, "UPDATE users SET password = ? WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "si", $hashed, $userId);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        $stmt = mysqli_prepare($conn, "UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL");
        mysqli_stmt_bind_param($stmt, "i", $userId);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        mysqli_commit($conn);
    } catch (Throwable $e) {
        mysqli_rollback($conn);
        error_log('[ArenaHub] Gagal reset sandi: ' . $e->getMessage());
        return 'Terjadi kesalahan saat menyimpan sandi baru. Silakan coba lagi.';
    }

    clearLoginFailures($conn, $email);
    return null;
}
