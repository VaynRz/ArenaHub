<?php

require_once __DIR__ . '/database.php';
requireAdmin();

$platformOptions = [
    'Mobile'         => 'Mobile Esports',
    'PC'             => 'PC Esports',
    'Cross-Platform' => 'Cross-Platform',
];

$iconOptions = [
    'fa-solid fa-gamepad'     => 'MOBA / Gamepad (fa-gamepad)',
    'fa-solid fa-crosshairs'  => 'FPS / Tactical (fa-crosshairs)',
    'fa-solid fa-bullseye'    => 'Battle Royale (fa-bullseye)',
    'fa-solid fa-headset'     => 'PC Esports (fa-headset)',
    'fa-solid fa-desktop'     => 'Competitive PC (fa-desktop)',
    'fa-solid fa-trophy'      => 'Tournament (fa-trophy)',
];

$formName = '';
$formType = 'PC';
$formIcon = 'fa-solid fa-gamepad';
$formRoles = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $adminAction = inputString($_POST, 'admin_action');

    if (!verifyCsrfToken()) {
        setFlash('error', 'Sesi formulir sudah kedaluwarsa. Silakan muat ulang halaman lalu coba lagi.');
        $adminAction = '';
    }

    if ($adminAction === 'add_category') {
        $formName = inputString($_POST, 'name');
        $rawType = inputString($_POST, 'category_type', 'PC');
        $formType = isset($platformOptions[$rawType]) ? $rawType : 'PC';
        $formIcon = inputString($_POST, 'icon_class', 'fa-solid fa-trophy');
        $formRoles = inputString($_POST, 'default_roles');
        $roleList = normalizeRoleList($formRoles);
        $roleTooLong = false;
        foreach ($roleList as $roleItem) {
            if (textLength($roleItem) > FIELD_MAX['role']) {
                $roleTooLong = true;
            }
        }
        $rolesJoined = implode(', ', $roleList);

        $duplicate = false;
        if ($formName !== '') {
            $stmtDup = mysqli_prepare($conn, "SELECT id FROM categories WHERE LOWER(name) = LOWER(?) LIMIT 1");
            mysqli_stmt_bind_param($stmtDup, "s", $formName);
            mysqli_stmt_execute($stmtDup);
            $duplicate = (bool)mysqli_fetch_assoc(mysqli_stmt_get_result($stmtDup));
            mysqli_stmt_close($stmtDup);
        }

        if ($formName === '' || count($roleList) === 0) {
            setFlash('error', 'Nama game dan daftar preset role wajib diisi.');
        } elseif (textLength($formName) > FIELD_MAX['category_name']) {
            setFlash('error', 'Nama game maksimal ' . FIELD_MAX['category_name'] . ' karakter.');
        } elseif ($duplicate) {
            setFlash('error', 'Game esports dengan nama "' . $formName . '" sudah ada.');
        } elseif (!isset($iconOptions[$formIcon])) {
            setFlash('error', 'Ikon yang dipilih tidak valid.');
        } elseif ($roleTooLong) {
            setFlash('error', 'Nama setiap role maksimal ' . FIELD_MAX['role'] . ' karakter.');
        } elseif (count($roleList) > MAX_ROOM_SLOTS) {
            setFlash('error', 'Preset role maksimal ' . MAX_ROOM_SLOTS . ' role.');
        } elseif (textLength($rolesJoined) > FIELD_MAX['category_roles']) {
            setFlash('error', 'Daftar preset role terlalu panjang (maksimal ' . FIELD_MAX['category_roles'] . ' karakter).');
        } else {
            try {
                $stmt = mysqli_prepare($conn, "INSERT INTO categories (name, category_type, default_roles, icon_class) VALUES (?, ?, ?, ?)");
                mysqli_stmt_bind_param($stmt, "ssss", $formName, $formType, $rolesJoined, $formIcon);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
                setFlash('success', 'Game esports baru (' . $formName . ') berhasil ditambahkan.');
                header('Location: admin_dashboard.php');
                exit;
            } catch (mysqli_sql_exception $e) {
                error_log('[ArenaHub] add_category gagal: ' . $e->getMessage());
                setFlash('error', 'Gagal menyimpan kategori baru. Silakan coba lagi.');
            }
        }
    }

    if ($adminAction === 'delete_category') {
        $catId = inputInt($_POST, 'category_id');
        if ($catId > 0) {
            $deleted = 0;
            $deleteFailed = false;
            mysqli_begin_transaction($conn);
            try {
                $stmtLock = mysqli_prepare($conn, "SELECT id FROM categories WHERE id = ? LIMIT 1 FOR UPDATE");
                mysqli_stmt_bind_param($stmtLock, "i", $catId);
                mysqli_stmt_execute($stmtLock);
                mysqli_stmt_get_result($stmtLock);
                mysqli_stmt_close($stmtLock);

                $stmt = mysqli_prepare(
                    $conn,
                    "DELETE FROM categories WHERE id = ? AND NOT EXISTS (SELECT 1 FROM rooms WHERE rooms.category_id = ?)"
                );
                mysqli_stmt_bind_param($stmt, "ii", $catId, $catId);
                mysqli_stmt_execute($stmt);
                $deleted = (int)mysqli_stmt_affected_rows($stmt);
                mysqli_stmt_close($stmt);

                mysqli_commit($conn);
            } catch (Throwable $e) {
                mysqli_rollback($conn);
                error_log('[ArenaHub] hapus kategori gagal: ' . $e->getMessage());
                $deleteFailed = true;
            }

            if ($deleteFailed) {
                setFlash('error', 'Gagal menghapus kategori. Silakan coba lagi.');
            } elseif ($deleted > 0) {
                setFlash('success', 'Kategori berhasil dihapus.');
            } else {
                $stmtChk = mysqli_prepare($conn, "SELECT name FROM categories WHERE id = ? LIMIT 1");
                mysqli_stmt_bind_param($stmtChk, "i", $catId);
                mysqli_stmt_execute($stmtChk);
                $stillExists = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtChk));
                mysqli_stmt_close($stmtChk);

                if ($stillExists) {
                    setFlash('error', 'Kategori "' . $stillExists['name'] . '" tidak dapat dihapus karena masih dipakai oleh room.');
                } else {
                    setFlash('error', 'Kategori tidak ditemukan.');
                }
            }
        }
        header('Location: admin_dashboard.php');
        exit;
    }
}

$totalUsers = (int)(mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM users WHERE role = 'user'"))['c'] ?? 0);
$totalCategories = (int)(mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM categories"))['c'] ?? 0);
$totalRooms = (int)(mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM rooms"))['c'] ?? 0);
$totalMatches = (int)(mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM match_results"))['c'] ?? 0);

$categories = [];
$resCat = mysqli_query($conn, "
    SELECT c.*, (SELECT COUNT(*) FROM rooms r WHERE r.category_id = c.id) AS room_count
    FROM categories c
    ORDER BY c.id ASC
");
if ($resCat) {
    while ($row = mysqli_fetch_assoc($resCat)) {
        $categories[] = $row;
    }
}

$allRooms = [];
$resRooms = mysqli_query($conn, "
    SELECT r.id, r.title, r.match_datetime, r.status, c.name AS category_name, u.name AS host_name
    FROM rooms r
    INNER JOIN categories c ON c.id = r.category_id
    INNER JOIN users u ON u.id = r.host_id
    ORDER BY r.created_at DESC, r.id DESC
");
if ($resRooms) {
    while ($row = mysqli_fetch_assoc($resRooms)) {
        $allRooms[] = $row;
    }
}

$pageTitle = 'Panel Administrator';
require_once __DIR__ . '/header.php';
?>
<link rel="stylesheet" href="admin_dashboard.css">

<main class="admin-dashboard">
    <header class="dashboard-header">
        <div>
            <span class="eyebrow">
                <i class="fa-solid fa-screwdriver-wrench" aria-hidden="true"></i>
                Control Panel
            </span>
            <h1 class="page-title">Dashboard Administrator ArenaHub</h1>
            <p class="page-description">
                Kelola master data game esports, preset role matchmaking, dan moderasi seluruh room.
            </p>
        </div>
    </header>

    <section class="stats-grid" aria-label="Ringkasan dashboard">
        <article class="stat-card">
            <span class="stat-label">Total Akun Pemain</span>
            <p class="stat-value"><?= $totalUsers ?></p>
        </article>

        <article class="stat-card">
            <span class="stat-label">Game Esports</span>
            <p class="stat-value stat-blue"><?= $totalCategories ?></p>
        </article>

        <article class="stat-card">
            <span class="stat-label">Total Room Dibuat</span>
            <p class="stat-value stat-green"><?= $totalRooms ?></p>
        </article>

        <article class="stat-card">
            <span class="stat-label">Pertandingan Selesai</span>
            <p class="stat-value stat-amber"><?= $totalMatches ?></p>
        </article>
    </section>

    <div class="dashboard-content">
        <section class="panel" aria-labelledby="add-game-title">
            <h2 class="panel-title" id="add-game-title">Tambah Game Esports</h2>
            <p class="panel-description">
                Preset role otomatis muncul saat Host membuat room untuk game ini.
            </p>

            <form method="POST" action="admin_dashboard.php" class="category-form">
                <?= csrfField() ?>
                <input type="hidden" name="admin_action" value="add_category">

                <div class="form-group">
                    <label class="form-label" for="game-name">Nama Game</label>
                    <input
                        type="text"
                        id="game-name"
                        name="name"
                        value="<?= e($formName) ?>"
                        required
                        maxlength="<?= (int)FIELD_MAX['category_name'] ?>"
                        placeholder="Contoh: Counter-Strike 2 / Honor of Kings / Apex Legends"
                        class="form-control"
                    >
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="category-type">Platform Game</label>
                        <select name="category_type" id="category-type" class="form-control">
                            <?php foreach ($platformOptions as $platformValue => $platformLabel): ?>
                                <option value="<?= e($platformValue) ?>" <?= $formType === $platformValue ? 'selected' : '' ?>>
                                    <?= e($platformLabel) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="icon-class">Ikon FontAwesome</label>
                        <select name="icon_class" id="icon-class" class="form-control">
                            <?php foreach ($iconOptions as $iconValue => $iconLabel): ?>
                                <option value="<?= e($iconValue) ?>" <?= $formIcon === $iconValue ? 'selected' : '' ?>>
                                    <?= e($iconLabel) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label" for="default-roles">
                        Preset Role (Pisahkan dengan koma)
                    </label>
                    <input
                        type="text"
                        id="default-roles"
                        name="default_roles"
                        value="<?= e($formRoles) ?>"
                        required
                        maxlength="<?= (int)FIELD_MAX['category_roles'] ?>"
                        placeholder="Contoh: Entry Fragger, AWPer, IGL, Support"
                        class="form-control"
                    >
                </div>

                <button type="submit" class="btn btn-primary">
                    <i class="fa-solid fa-plus" aria-hidden="true"></i>
                    Simpan Game Baru
                </button>
            </form>
        </section>

        <div class="right-column">
            <section class="panel" aria-labelledby="game-list-title">
                <h2 class="panel-title" id="game-list-title">Daftar Master Game Esports</h2>

                <div class="item-list">
                    <?php foreach ($categories as $cat): ?>
                        <article class="list-item">
                            <div class="item-main">
                                <div class="category-heading">
                                    <i class="<?= e($cat['icon_class']) ?> category-icon" aria-hidden="true"></i>
                                    <span class="item-name"><?= e($cat['name']) ?></span>
                                    <span class="type-tag"><?= e($cat['category_type']) ?></span>
                                    <span class="room-count">(<?= (int)$cat['room_count'] ?> Room)</span>
                                </div>

                                <p class="item-description">
                                    Preset Role: <?= e($cat['default_roles']) ?>
                                </p>
                            </div>

                            <?php if ((int)$cat['room_count'] === 0): ?>
                                <form
                                    method="POST"
                                    action="admin_dashboard.php"
                                    onsubmit="return confirm('Hapus kategori ini?');"
                                >
                                    <?= csrfField() ?>
                                    <input type="hidden" name="admin_action" value="delete_category">
                                    <input type="hidden" name="category_id" value="<?= (int)$cat['id'] ?>">

                                    <button type="submit" class="btn btn-danger">Hapus</button>
                                </form>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>

            <section class="panel" aria-labelledby="room-list-title">
                <h2 class="panel-title" id="room-list-title">Moderasi Seluruh Room Arena</h2>

                <div class="item-list">
                    <?php foreach ($allRooms as $ar): ?>
                        <article class="list-item room-item">
                            <div class="item-main">
                                <span class="room-title"><?= e($ar['title']) ?></span>
                                <span class="room-details">
                                    Host: <?= e($ar['host_name']) ?> |
                                    <?= e($ar['category_name']) ?> |
                                    Status: <strong class="room-status"><?= e($ar['status']) ?></strong>
                                </span>
                            </div>

                            <a href="room_detail.php?id=<?= (int)$ar['id'] ?>" class="btn btn-secondary">
                                Kelola
                            </a>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/footer.php'; ?>