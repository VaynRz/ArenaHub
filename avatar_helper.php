<?php

require_once __DIR__ . '/database.php';

const AVATAR_DIR       = __DIR__ . '/uploads/avatars';
const AVATAR_URL_PATH  = 'uploads/avatars';
const AVATAR_MAX_BYTES = 2097152;
const AVATAR_SIZE      = 256;
const AVATAR_MAX_PIXELS = 25000000;

function isValidAvatarFilename(string $filename): bool {
    return preg_match('/^u[0-9]+_[a-f0-9]{16}\.jpg$/', $filename) === 1;
}

function getUserAvatar(mysqli $conn, int $userId): ?string {
    $stmt = mysqli_prepare($conn, "SELECT avatar FROM users WHERE id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, "i", $userId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    $file = (string)($row['avatar'] ?? '');
    return $file !== '' && isValidAvatarFilename($file) ? $file : null;
}

function avatarUrl(?string $filename): ?string {
    if ($filename === null || $filename === '' || !isValidAvatarFilename($filename)) {
        return null;
    }
    if (!is_file(AVATAR_DIR . '/' . $filename)) {
        return null;
    }
    return AVATAR_URL_PATH . '/' . $filename;
}

function getCachedAvatarUrl(mysqli $conn, int $userId): ?string {
    $cache = $_SESSION['avatar_cache'] ?? null;
    if (!is_array($cache) || (int)($cache['id'] ?? 0) !== $userId) {
        $file = getUserAvatar($conn, $userId);
        $_SESSION['avatar_cache'] = ['id' => $userId, 'file' => $file];
    } else {
        $file = is_string($cache['file'] ?? null) ? $cache['file'] : null;
    }
    return avatarUrl($file);
}

function setCachedAvatar(int $userId, ?string $filename): void {
    if ($userId === (int)($_SESSION['user_id'] ?? 0)) {
        $_SESSION['avatar_cache'] = ['id' => $userId, 'file' => $filename];
    }
}

function deleteAvatarFile(?string $filename): void {
    if ($filename !== null && isValidAvatarFilename($filename)) {
        $path = AVATAR_DIR . '/' . $filename;
        if (is_file($path)) {
            @unlink($path);
        }
    }
}

function prepareAvatarDirectory(): bool {
    if (!is_dir(AVATAR_DIR) && !@mkdir(AVATAR_DIR, 0755, true) && !is_dir(AVATAR_DIR)) {
        return false;
    }

    $htaccess = AVATAR_DIR . '/.htaccess';
    if (!is_file($htaccess)) {
        @file_put_contents(
            $htaccess,
            "Options -Indexes\n<IfModule mod_php.c>\n    php_flag engine off\n</IfModule>\n<IfModule mod_php7.c>\n    php_flag engine off\n</IfModule>\n<FilesMatch \"\\.(php|phtml|php[0-9]|phar)$\">\n    Require all denied\n</FilesMatch>\n"
        );
    }
    return is_writable(AVATAR_DIR);
}

function saveUserAvatar(mysqli $conn, int $userId, array $file): array {
    $error = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error === UPLOAD_ERR_NO_FILE) {
        return [false, 'Pilih foto terlebih dahulu.'];
    }
    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
        return [false, 'Ukuran foto maksimal 2 MB.'];
    }
    if ($error !== UPLOAD_ERR_OK) {
        return [false, 'Foto gagal diunggah. Silakan coba lagi.'];
    }

    $tmpPath = (string)($file['tmp_name'] ?? '');
    if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
        return [false, 'Foto tidak valid. Silakan pilih ulang.'];
    }
    if ((int)($file['size'] ?? 0) > AVATAR_MAX_BYTES) {
        return [false, 'Ukuran foto maksimal 2 MB.'];
    }

    if (!function_exists('imagecreatefromstring') || !function_exists('imagejpeg')) {
        return [false, 'Ekstensi GD pada PHP belum aktif, sehingga foto belum dapat diproses.'];
    }

    $data = @file_get_contents($tmpPath);
    if ($data === false || $data === '') {
        return [false, 'Foto tidak dapat dibaca. Silakan coba lagi.'];
    }

    $info = @getimagesizefromstring($data);
    $mime = '';
    if (class_exists('finfo')) {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = (string)$finfo->buffer($data);
    }
    if ($mime === '' && is_array($info) && isset($info['mime'])) {
        $mime = (string)$info['mime'];
    }
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
        return [false, 'Format foto harus JPG, PNG, atau WebP.'];
    }
    if ($info === false || (int)$info[0] < 32 || (int)$info[1] < 32) {
        return [false, 'Foto terlalu kecil atau tidak valid.'];
    }
    if ((int)$info[0] * (int)$info[1] > AVATAR_MAX_PIXELS) {
        return [false, 'Dimensi foto terlalu besar. Pilih foto yang lebih kecil.'];
    }

    $source = @imagecreatefromstring($data);
    if ($source === false) {
        return [false, 'Foto rusak atau formatnya tidak didukung.'];
    }

    if ($mime === 'image/jpeg' && function_exists('exif_read_data') && function_exists('imagerotate')) {
        $exif = @exif_read_data($tmpPath);
        $orientation = is_array($exif) ? (int)($exif['Orientation'] ?? 1) : 1;
        $angle = match ($orientation) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };
        if ($angle !== 0) {
            $rotated = @imagerotate($source, $angle, 0);
            if ($rotated !== false) {
                $source = $rotated;
            }
        }
    }

    $width  = imagesx($source);
    $height = imagesy($source);
    $side   = min($width, $height);
    $srcX   = intdiv($width - $side, 2);
    $srcY   = intdiv($height - $side, 2);

    $canvas = imagecreatetruecolor(AVATAR_SIZE, AVATAR_SIZE);
    imagefilledrectangle($canvas, 0, 0, AVATAR_SIZE, AVATAR_SIZE, imagecolorallocate($canvas, 15, 23, 42));
    imagecopyresampled($canvas, $source, 0, 0, $srcX, $srcY, AVATAR_SIZE, AVATAR_SIZE, $side, $side);

    if (!prepareAvatarDirectory()) {
        return [false, 'Folder penyimpanan foto tidak dapat dibuat atau tidak dapat ditulis. Periksa izin folder uploads.'];
    }

    $filename = 'u' . $userId . '_' . bin2hex(random_bytes(8)) . '.jpg';
    $path = AVATAR_DIR . '/' . $filename;
    if (!@imagejpeg($canvas, $path, 85)) {
        return [false, 'Foto gagal disimpan. Silakan coba lagi.'];
    }
    @chmod($path, 0644);

    $oldFile = getUserAvatar($conn, $userId);

    try {
        $stmt = mysqli_prepare($conn, "UPDATE users SET avatar = ? WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "si", $filename, $userId);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    } catch (mysqli_sql_exception $e) {
        error_log('[ArenaHub] simpan avatar gagal: ' . $e->getMessage());
        deleteAvatarFile($filename);
        return [false, 'Foto gagal disimpan ke akun. Silakan coba lagi.'];
    }

    deleteAvatarFile($oldFile);
    setCachedAvatar($userId, $filename);

    return [true, 'Foto profil berhasil diperbarui.'];
}

function removeUserAvatar(mysqli $conn, int $userId): array {
    $oldFile = getUserAvatar($conn, $userId);
    if ($oldFile === null) {
        return [false, 'Kamu belum memiliki foto profil.'];
    }

    try {
        $stmt = mysqli_prepare($conn, "UPDATE users SET avatar = NULL WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "i", $userId);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    } catch (mysqli_sql_exception $e) {
        error_log('[ArenaHub] hapus avatar gagal: ' . $e->getMessage());
        return [false, 'Foto profil gagal dihapus. Silakan coba lagi.'];
    }

    deleteAvatarFile($oldFile);
    setCachedAvatar($userId, null);

    return [true, 'Foto profil dihapus. Tampilan kembali memakai inisial namamu.'];
}

function getAvatarMap(mysqli $conn, array $userIds): array {
    $ids = array_values(array_unique(array_filter(array_map('intval', $userIds), static fn(int $id): bool => $id > 0)));
    if (count($ids) === 0) {
        return [];
    }

    $map = [];
    $res = mysqli_query($conn, "SELECT id, avatar FROM users WHERE avatar IS NOT NULL AND id IN (" . implode(',', $ids) . ")");
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            $file = (string)$row['avatar'];
            if (isValidAvatarFilename($file)) {
                $map[(int)$row['id']] = $file;
            }
        }
    }
    return $map;
}
