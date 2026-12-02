<?php

require_once __DIR__ . '/database.php';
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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formName = inputString($_POST, 'name');
    $formFavRole = inputString($_POST, 'fav_role', (string)$currentUser['fav_role']);
    $formContact = inputString($_POST, 'contact_info');
    $formBio = inputString($_POST, 'bio');
    $formNick = inputString($_POST, 'game_nick');
    $newPassword = inputRaw($_POST, 'new_password');

    if (!verifyCsrfToken()) {
        $error = 'Sesi formulir sudah kedaluwarsa. Silakan muat ulang halaman lalu simpan kembali.';
    } elseif ($formName === '' || $formContact === '') {
        $error = 'Nama lengkap dan kontak wajib diisi.';
    } elseif (textLength($formName) > FIELD_MAX['name']) {
        $error = 'Nama lengkap maksimal ' . FIELD_MAX['name'] . ' karakter.';
    } elseif (textLength($formContact) > FIELD_MAX['contact']) {
        $error = 'Kontak WhatsApp / Discord maksimal ' . FIELD_MAX['contact'] . ' karakter.';
    } elseif (textLength($formBio) > FIELD_MAX['bio']) {
        $error = 'Bio maksimal ' . FIELD_MAX['bio'] . ' karakter.';
    } elseif (textLength($formNick) > FIELD_MAX['game_nick']) {
        $error = 'Nickname in-game maksimal ' . FIELD_MAX['game_nick'] . ' karakter.';
    } elseif (!in_array($formFavRole, $allowedRoles, true) && $formFavRole !== (string)$currentUser['fav_role']) {
        $error = 'Role andalan yang dipilih tidak valid.';
    } elseif ($newPassword !== '' && strlen($newPassword) < 6) {
        $error = 'Password baru minimal 6 karakter.';
    } elseif (strlen($newPassword) > FIELD_MAX['password']) {
        $error = 'Password baru maksimal ' . FIELD_MAX['password'] . ' karakter.';
    } else {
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

$currentUser = getCurrentUser($conn);
$currentRoleKnown = in_array((string)$currentUser['fav_role'], $allowedRoles, true);
$badge = getTierBadge((int)$currentUser['mmr_points']);
$stats = getPlayerWinStats($conn, $uid);

$myRooms = [];
$sqlMy = "
    SELECT
        r.id,
        r.title,
        r.match_datetime,
        r.location_server,
        r.status,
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

<link rel="stylesheet" href="profile.css">

<div class="profile-layout">
    <div class="profile-layout__side">
        <div class="profile-card profile-card--summary">
            <div class="profile-summary__avatar">
                <?= e(initialOf($currentUser['name'])) ?>
            </div>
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
                    <label for="contact_info" class="profile-form__label">WhatsApp / Discord</label>
                    <input
                        type="text"
                        id="contact_info"
                        name="contact_info"
                        value="<?= e($formContact) ?>"
                        maxlength="<?= FIELD_MAX['contact'] ?>"
                        required
                        class="profile-form__control"
                    >
                </div>

                <div>
                    <label for="game_nick" class="profile-form__label">
                        Nickname In-Game <span class="profile-form__optional">(Opsional)</span>
                    </label>
                    <input
                        type="text"
                        id="game_nick"
                        name="game_nick"
                        value="<?= e($formNick) ?>"
                        maxlength="<?= FIELD_MAX['game_nick'] ?>"
                        placeholder="Contoh: Hunter#1234"
                        class="profile-form__control"
                    >
                </div>

                <div>
                    <label for="bio" class="profile-form__label">
                        Bio Singkat <span class="profile-form__optional">(Opsional)</span>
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
                                        <?= e($mr['role_needed']) ?> (<?= e($mr['team_side']) ?>)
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

<?php require_once __DIR__ . '/footer.php'; ?>
