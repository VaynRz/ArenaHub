<?php

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/room_helper.php';
require_once __DIR__ . '/avatar_helper.php';
requireLogin();

$currentUser = getCurrentUser($conn);
$uid = (int)$currentUser['id'];
$error = '';

$roleOptions = getRoleOptionsFromDb($conn);
$allowedRoles = flattenRoleOptions($roleOptions);

$formName = (string)$currentUser['name'];
$formFavRole = (string)$currentUser['fav_role'];
$formContact = (string)$currentUser['contact_info'];
$formBio = (string)($currentUser['bio'] ?? '');
$formNick = (string)($currentUser['game_nick'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    setFlash('error', 'Ukuran file melebihi batas yang diizinkan server. Foto profil maksimal 2 MB.');
    header('Location: profile.php');
    exit;
}

$profileAction = $_SERVER['REQUEST_METHOD'] === 'POST' ? inputString($_POST, 'profile_action') : '';
if (in_array($profileAction, ['avatar_upload', 'avatar_remove'], true)) {
    if (!verifyCsrfToken()) {
        setFlash('error', 'Sesi formulir sudah kedaluwarsa. Silakan muat ulang halaman lalu coba lagi.');
    } elseif ($profileAction === 'avatar_upload') {
        [$avatarOk, $avatarMessage] = saveUserAvatar($conn, $uid, $_FILES['avatar'] ?? []);
        setFlash($avatarOk ? 'success' : 'error', $avatarMessage);
    } else {
        [$avatarOk, $avatarMessage] = removeUserAvatar($conn, $uid);
        setFlash($avatarOk ? 'success' : 'error', $avatarMessage);
    }
    header('Location: profile.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formName = inputString($_POST, 'name');
    $formFavRole = inputString($_POST, 'fav_role', (string)$currentUser['fav_role']);
    $formContact = inputString($_POST, 'contact_info');
    $formBio = inputString($_POST, 'bio');
    $formNick = inputString($_POST, 'game_nick');
    $currentPassword = inputRaw($_POST, 'current_password');
    $newPassword = inputRaw($_POST, 'new_password');

    if (!verifyCsrfToken()) {
        $error = 'Sesi formulir sudah kedaluwarsa. Silakan muat ulang halaman lalu simpan kembali.';
    } elseif ($formName === '' || $formContact === '') {
        $error = 'Nama lengkap dan kontak wajib diisi.';
    } elseif (textLength($formName) > FIELD_MAX['name']) {
        $error = 'Nama lengkap maksimal ' . FIELD_MAX['name'] . ' karakter.';
    } elseif (!isAdmin() && isReservedDisplayName($formName)) {
        $error = 'Nama tidak boleh menggunakan kata yang menyerupai akun resmi atau administrator.';
    } elseif (textLength($formContact) > FIELD_MAX['contact']) {
        $error = 'Kontak Discord / WhatsApp maksimal ' . FIELD_MAX['contact'] . ' karakter.';
    } elseif (textLength($formBio) > FIELD_MAX['bio']) {
        $error = 'Bio maksimal ' . FIELD_MAX['bio'] . ' karakter.';
    } elseif (textLength($formNick) > FIELD_MAX['game_nick']) {
        $error = 'ID Game maksimal ' . FIELD_MAX['game_nick'] . ' karakter.';
    } elseif (!in_array($formFavRole, $allowedRoles, true) && $formFavRole !== (string)$currentUser['fav_role']) {
        $error = 'Role andalan yang dipilih tidak valid.';
    } elseif ($newPassword !== '' && $currentPassword === '') {
        $error = 'Masukkan password saat ini terlebih dahulu untuk mengganti password.';
    } elseif ($newPassword !== '' && strlen($newPassword) < 6) {
        $error = 'Password baru minimal 6 karakter.';
    } elseif (strlen($newPassword) > FIELD_MAX['password']) {
        $error = 'Password baru maksimal ' . FIELD_MAX['password'] . ' karakter.';
    } else {
        if ($newPassword !== '') {
            $stmtPw = mysqli_prepare($conn, "SELECT password FROM users WHERE id = ? LIMIT 1");
            mysqli_stmt_bind_param($stmtPw, "i", $uid);
            mysqli_stmt_execute($stmtPw);
            $pwRow = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtPw));
            mysqli_stmt_close($stmtPw);
            if (!$pwRow || !password_verify($currentPassword, (string)$pwRow['password'])) {
                $error = 'Password saat ini tidak sesuai.';
            }
        }
        if ($error === '') {
        try {
            if ($newPassword !== '') {
                $hashed = password_hash($newPassword, PASSWORD_DEFAULT);
                $stmtUpd = mysqli_prepare($conn, "UPDATE users SET name = ?, fav_role = ?, contact_info = ?, bio = ?, game_nick = ?, password = ? WHERE id = ?");
                mysqli_stmt_bind_param($stmtUpd, "ssssssi", $formName, $formFavRole, $formContact, $formBio, $formNick, $hashed, $uid);
                $successMessage = 'Profil dan password berhasil diperbarui.';
            } else {
                $stmtUpd = mysqli_prepare($conn, "UPDATE users SET name = ?, fav_role = ?, contact_info = ?, bio = ?, game_nick = ? WHERE id = ?");
                mysqli_stmt_bind_param($stmtUpd, "sssssi", $formName, $formFavRole, $formContact, $formBio, $formNick, $uid);
                $successMessage = 'Profil dan role matchmaking berhasil diperbarui.';
            }
            mysqli_stmt_execute($stmtUpd);
            mysqli_stmt_close($stmtUpd);
        } catch (mysqli_sql_exception $e) {
            $error = 'Gagal menyimpan perubahan. Silakan coba lagi.';
        }

        if ($error === '') {
            if ($newPassword !== '') {
                session_regenerate_id(true);
            }
            setFlash('success', $successMessage);
            header('Location: profile.php');
            exit;
        }
        }
    }
}

$currentUser = getCurrentUser($conn);
$currentRoleKnown = in_array((string)$currentUser['fav_role'], $allowedRoles, true);
$avatarUrl = avatarUrl(getUserAvatar($conn, $uid));
$badge = getTierBadge((int)$currentUser['mmr_points']);
$stats = getTournamentStats($conn, $uid);

$myRooms = [];
$sqlMy = "
    SELECT
        r.id,
        r.title,
        r.match_datetime,
        r.location_server,
        r.status,
        r.room_type,
        rs.role_needed,
        rs.team_side,
        c.name AS category_name,
        c.icon_class
    FROM room_slots rs
    INNER JOIN rooms r ON r.id = rs.room_id
    INNER JOIN categories c ON c.id = r.category_id
    WHERE rs.player_id = ?
    ORDER BY r.match_datetime DESC
";
$stmtMy = mysqli_prepare($conn, $sqlMy);
mysqli_stmt_bind_param($stmtMy, "i", $uid);
mysqli_stmt_execute($stmtMy);
$resMy = mysqli_stmt_get_result($stmtMy);
while ($row = mysqli_fetch_assoc($resMy)) {
    $myRooms[] = $row;
}
mysqli_stmt_close($stmtMy);

$pageTitle = 'Profil Pemain';
require_once __DIR__ . '/header.php';
?>

<link rel="stylesheet" href="profile.css?v=<?= (int)@filemtime(__DIR__ . '/profile.css') ?>">

<div class="profile-layout">
    <div class="profile-layout__side">
        <div class="profile-card profile-card--summary">
            <form method="POST" action="profile.php" enctype="multipart/form-data" class="profile-avatar">
                <?= csrfField() ?>
                <input type="hidden" name="profile_action" value="avatar_upload">

                <div class="profile-avatar__frame">
                    <div class="profile-avatar__picture">
                        <span class="profile-avatar__initial" id="avatar-initial" <?= $avatarUrl !== null ? 'hidden' : '' ?>><?= e(initialOf($currentUser['name'])) ?></span>
                        <img
                            src="<?= $avatarUrl !== null ? e($avatarUrl) : '' ?>"
                            alt="Foto profil <?= e($currentUser['name']) ?>"
                            class="profile-avatar__image"
                            id="avatar-preview"
                            <?= $avatarUrl !== null ? '' : 'hidden' ?>
                        >
                    </div>
                    <label for="avatar-file" class="profile-avatar__badge" title="Ganti foto profil">
                        <i class="fa-solid fa-camera" aria-hidden="true"></i>
                    </label>
                </div>

                <input type="file" name="avatar" id="avatar-file" accept="image/jpeg,image/png,image/webp" class="profile-avatar__input">

                <div class="profile-avatar__controls" id="avatar-controls">
                    <label for="avatar-file" class="profile-avatar__button" id="avatar-pick">
                        <i class="fa-solid fa-image" aria-hidden="true"></i>
                        <span>Ganti Foto</span>
                    </label>
                </div>

                <div class="profile-avatar__actions" id="avatar-actions" hidden>
                    <button type="submit" class="profile-avatar__save">
                        <i class="fa-solid fa-check" aria-hidden="true"></i>
                        <span>Simpan Foto</span>
                    </button>
                    <button type="button" class="profile-avatar__cancel" id="avatar-cancel">Batal</button>
                </div>

                <p class="profile-avatar__hint" id="avatar-hint">JPG, PNG, atau WebP maksimal 2 MB.</p>
            </form>

            <?php if ($avatarUrl !== null): ?>
                <form method="POST" action="profile.php" class="profile-avatar__remove-form" onsubmit="return confirm('Hapus foto profil?');">
                    <?= csrfField() ?>
                    <input type="hidden" name="profile_action" value="avatar_remove">
                    <button type="submit" class="profile-avatar__remove">Hapus foto</button>
                </form>
            <?php endif; ?>
            <h1 class="profile-summary__name"><?= e($currentUser['name']) ?></h1>
            <p class="profile-summary__email"><?= e($currentUser['email']) ?></p>

            <div class="profile-mmr">
                <span class="profile-mmr__value font-mono-num"><?= (int)$currentUser['mmr_points'] ?> MMR</span>
                <span class="profile-mmr__tier <?= e($badge['bg']) ?> <?= e($badge['text']) ?> <?= e($badge['border']) ?>">
                    <i class="<?= e($badge['icon']) ?>"></i>
                    <span>Tier <?= e($badge['tier']) ?></span>
                </span>
            </div>

            <div class="profile-stats">
                <div class="profile-stats__item">
                    <span class="profile-stats__value profile-stats__value--total font-mono-num"><?= $stats['total_joined'] ?></span>
                    <span class="profile-stats__label">Roster</span>
                </div>
                <div class="profile-stats__item">
                    <span class="profile-stats__value profile-stats__value--win font-mono-num"><?= $stats['total_wins'] ?></span>
                    <span class="profile-stats__label">Menang</span>
                </div>
                <div class="profile-stats__item">
                    <span class="profile-stats__value profile-stats__value--rate font-mono-num"><?= $stats['win_rate'] ?>%</span>
                    <span class="profile-stats__label">Win Rate</span>
                </div>
                <div class="profile-stats__item">
                    <span class="profile-stats__value profile-stats__value--mvp font-mono-num"><?= $stats['mvp_count'] ?></span>
                    <span class="profile-stats__label">MVP</span>
                </div>
            </div>

            <a href="player.php?id=<?= $uid ?>" class="profile-summary__public-link">
                <i class="fa-solid fa-id-card"></i>
                <span>Lihat tampilan profil publik</span>
            </a>
        </div>

        <div class="profile-card">
            <h2 class="profile-card__title">Edit Profil &amp; Role</h2>

            <?php if ($error !== ''): ?>
                <div class="profile-error">
                    <?= e($error) ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="profile.php" class="profile-form">
                <?= csrfField() ?>
                <div>
                    <label for="name" class="profile-form__label">Nama Lengkap</label>
                    <input
                        type="text"
                        id="name"
                        name="name"
                        value="<?= e($formName) ?>"
                        maxlength="<?= FIELD_MAX['name'] ?>"
                        required
                        class="profile-form__control"
                    >
                </div>

                <div>
                    <label for="fav_role" class="profile-form__label">Role Andalan (Smart Matchmaking)</label>
                    <select
                        id="fav_role"
                        name="fav_role"
                        class="profile-form__control"
                    >
                        <?php if (!$currentRoleKnown): ?>
                            <optgroup label="Role Saat Ini">
                                <option value="<?= e($currentUser['fav_role']) ?>" <?= $formFavRole === (string)$currentUser['fav_role'] ? 'selected' : '' ?>>
                                    <?= e($currentUser['fav_role']) ?>
                                </option>
                            </optgroup>
                        <?php endif; ?>
                        <?php foreach ($roleOptions as $groupLabel => $roles): ?>
                            <optgroup label="<?= e((string)$groupLabel) ?>">
                                <?php foreach ($roles as $roleItem): ?>
                                    <option value="<?= e($roleItem) ?>" <?= $formFavRole === $roleItem ? 'selected' : '' ?>>
                                        <?= e((string)$groupLabel) ?> - <?= e($roleItem) ?>
                                    </option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label for="contact_info" class="profile-form__label">Discord / WhatsApp</label>
                    <input
                        type="text"
                        id="contact_info"
                        name="contact_info"
                        value="<?= e($formContact) ?>"
                        placeholder="username_discord / 0812..."
                        maxlength="<?= FIELD_MAX['contact'] ?>"
                        required
                        class="profile-form__control"
                    >
                </div>

                <div>
                    <label for="game_nick" class="profile-form__label">
                        ID Game <span class="profile-form__optional"></span>
                    </label>
                    <input
                        type="text"
                        id="game_nick"
                        name="game_nick"
                        value="<?= e($formNick) ?>"
                        maxlength="<?= FIELD_MAX['game_nick'] ?>"
                        placeholder="Contoh: 12345678"
                        class="profile-form__control"
                    >
                </div>

                <div>
                    <label for="bio" class="profile-form__label">
                        Bio Singkat <span class="profile-form__optional"></span>
                    </label>
                    <textarea
                        id="bio"
                        name="bio"
                        rows="2"
                        maxlength="<?= FIELD_MAX['bio'] ?>"
                        placeholder="Contoh: Main malam, fokus rank, komunikatif."
                        class="profile-form__control profile-form__control--textarea"
                    ><?= e($formBio) ?></textarea>
                </div>

                <div>
                    <label for="current_password" class="profile-form__label">
                        Password Saat Ini <span class="profile-form__optional">(Wajib jika ganti password)</span>
                    </label>
                    <input
                        type="password"
                        id="current_password"
                        name="current_password"
                        maxlength="<?= FIELD_MAX['password'] ?>"
                        placeholder="Masukkan password saat ini"
                        autocomplete="current-password"
                        class="profile-form__control"
                    >
                </div>

                <div>
                    <label for="new_password" class="profile-form__label">
                        Password Baru <span class="profile-form__optional">(Opsional)</span>
                    </label>
                    <input
                        type="password"
                        id="new_password"
                        name="new_password"
                        maxlength="<?= FIELD_MAX['password'] ?>"
                        placeholder="Kosongkan jika tidak diganti"
                        class="profile-form__control"
                    >
                </div>

                <button type="submit" class="profile-form__submit">
                    Simpan Perubahan
                </button>
            </form>
        </div>

        <div class="profile-card profile-settings">
            <h2 class="profile-card__title">Pengaturan Akun &amp; Aplikasi</h2>

            <div class="profile-settings__list">
                <label class="profile-settings__row profile-settings__row--toggle" for="pref-snow">
                    <span class="profile-settings__icon"><i class="fa-regular fa-snowflake" aria-hidden="true"></i></span>
                    <span class="profile-settings__text">
                        <strong>Efek Natal</strong>
                        <small>Salju dan lampu hias di layar. Matikan agar lebih hemat baterai.</small>
                    </span>
                    <input type="checkbox" id="pref-snow" class="profile-settings__switch" data-pref-snow checked>
                </label>

                <a href="notifications.php" class="profile-settings__row">
                    <span class="profile-settings__icon"><i class="fa-solid fa-bell" aria-hidden="true"></i></span>
                    <span class="profile-settings__text">
                        <strong>Notifikasi</strong>
                        <small>Lihat semua pemberitahuan room dan pertandingan.</small>
                    </span>
                    <i class="fa-solid fa-chevron-right profile-settings__chev" aria-hidden="true"></i>
                </a>

                <button type="button" class="profile-settings__row" data-pwa-install hidden>
                    <span class="profile-settings__icon"><i class="fa-solid fa-mobile-screen-button" aria-hidden="true"></i></span>
                    <span class="profile-settings__text">
                        <strong>Pasang Aplikasi</strong>
                        <small>Tambahkan ArenaHub ke layar utama Android.</small>
                    </span>
                    <i class="fa-solid fa-chevron-right profile-settings__chev" aria-hidden="true"></i>
                </button>
            </div>

            <a href="logout.php" class="profile-settings__logout"
               data-confirm="Kamu akan keluar dari akun ArenaHub di perangkat ini."
               data-confirm-title="Keluar dari akun?"
               data-confirm-label="Ya, keluar"
               data-confirm-tone="danger">
                <i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i>
                <span>Keluar dari Akun</span>
            </a>
        </div>
    </div>

    <div class="profile-layout__main">
        <div class="profile-card">
            <div class="profile-schedule__header">
                <h2 class="profile-schedule__title">Jadwal &amp; Roster Kamu</h2>
                <span class="profile-schedule__count font-mono-num">
                    <?= count($myRooms) ?>
                </span>
            </div>

            <?php if (count($myRooms) === 0): ?>
                <div class="profile-empty">
                    <p class="profile-empty__text">Belum ada jadwal room yang diikuti.</p>
                    <a href="index.php" class="profile-empty__button">
                        <span>Explore Arena</span>
                    </a>
                </div>
            <?php else: ?>
                <div class="profile-room-list">
                    <?php foreach ($myRooms as $mr): ?>
                        <div class="profile-room">
                            <div>
                                <div class="profile-room__head">
                                    <span class="profile-room__category">
                                        <i class="<?= e($mr['icon_class']) ?> profile-room__category-icon"></i><?= e($mr['category_name']) ?>
                                    </span>
                                    <span class="profile-room__role">
                                        <?= e($mr['role_needed']) ?><?= $mr['room_type'] === ROOM_TYPE_TURNAMEN ? ' (' . e($mr['team_side']) . ')' : '' ?>
                                    </span>
                                    <span class="profile-room__status font-mono-num">
                                        <?= e($mr['status']) ?>
                                    </span>
                                </div>
                                <h3 class="profile-room__title"><?= e($mr['title']) ?></h3>
                                <p class="profile-room__meta">
                                    <?= date('d M Y, H:i', strtotime($mr['match_datetime'])) ?> WIB - <?= e($mr['location_server']) ?>
                                </p>
                            </div>
                            <a href="room_detail.php?id=<?= (int)$mr['id'] ?>" class="profile-room__detail">
                                Detail
                            </a>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
(function () {
    var input = document.getElementById('avatar-file');
    if (!input) { return; }

    var image = document.getElementById('avatar-preview');
    var initial = document.getElementById('avatar-initial');
    var actions = document.getElementById('avatar-actions');
    var pick = document.getElementById('avatar-pick');
    var cancel = document.getElementById('avatar-cancel');
    var hint = document.getElementById('avatar-hint');

    var MAX_BYTES = 2 * 1024 * 1024;
    var ALLOWED = ['image/jpeg', 'image/png', 'image/webp'];
    var DEFAULT_HINT = hint.textContent;
    var originalSrc = image.getAttribute('src') || '';
    var objectUrl = null;

    function showHint(text, isError) {
        hint.textContent = text;
        hint.classList.toggle('profile-avatar__hint--error', Boolean(isError));
    }

    function restore() {
        if (objectUrl) { URL.revokeObjectURL(objectUrl); objectUrl = null; }
        input.value = '';
        if (originalSrc !== '') {
            image.src = originalSrc;
            image.hidden = false;
            initial.hidden = true;
        } else {
            image.removeAttribute('src');
            image.hidden = true;
            initial.hidden = false;
        }
        actions.hidden = true;
        pick.hidden = false;
        showHint(DEFAULT_HINT, false);
    }

    input.addEventListener('change', function () {
        var file = input.files && input.files[0];
        if (!file) { restore(); return; }

        if (ALLOWED.indexOf(file.type) === -1) {
            restore();
            showHint('Format harus JPG, PNG, atau WebP.', true);
            return;
        }
        if (file.size > MAX_BYTES) {
            restore();
            showHint('Ukuran foto maksimal 2 MB.', true);
            return;
        }

        if (objectUrl) { URL.revokeObjectURL(objectUrl); }
        objectUrl = URL.createObjectURL(file);
        image.src = objectUrl;
        image.hidden = false;
        initial.hidden = true;
        actions.hidden = false;
        pick.hidden = true;
        showHint('Pratinjau foto. Klik Simpan Foto untuk menyimpan.', false);
    });

    cancel.addEventListener('click', restore);
})();
</script>

<?php require_once __DIR__ . '/footer.php'; ?>