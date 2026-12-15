<?php

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/room_helper.php';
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

    if ($adminAction === 'run_reminders') {
        $made = generateDueReminders($conn, true);
        setFlash('success', 'Pemeriksaan pengingat selesai: ' . $made . ' notifikasi pengingat dibuat.');
        header('Location: admin_dashboard.php');
        exit;
    }

    if ($adminAction === 'dispute_update') {
        $dId = inputInt($_POST, 'dispute_id');
        $newStatus = inputString($_POST, 'status');
        $note = inputString($_POST, 'admin_note');
        $adminId = (int)$_SESSION['user_id'];
        if ($dId <= 0 || !isset(DISPUTE_STATUSES[$newStatus])) {
            setFlash('error', 'Data dispute tidak valid.');
        } elseif (textLength($note) > 500) {
            setFlash('error', 'Catatan admin maksimal 500 karakter.');
        } elseif (in_array($newStatus, ['resolved', 'rejected'], true) && $note === '') {
            setFlash('error', 'Catatan admin wajib diisi saat menyelesaikan atau menolak dispute.');
        } else {
            $stmtD = mysqli_prepare($conn, "SELECT d.room_id, d.reporter_id, r.host_id, r.title FROM match_disputes d INNER JOIN rooms r ON r.id = d.room_id WHERE d.id = ? LIMIT 1");
            mysqli_stmt_bind_param($stmtD, 'i', $dId);
            mysqli_stmt_execute($stmtD);
            $dRow = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtD));
            mysqli_stmt_close($stmtD);
            if (!$dRow) {
                setFlash('error', 'Dispute tidak ditemukan.');
            } else {
                $now = date('Y-m-d H:i:s');
                $closed = in_array($newStatus, ['resolved', 'rejected'], true);
                $resolvedAt = $closed ? $now : null;
                $stmtU = mysqli_prepare($conn, "UPDATE match_disputes SET status = ?, admin_note = ?, handled_by = ?, updated_at = ?, resolved_at = ? WHERE id = ?");
                mysqli_stmt_bind_param($stmtU, 'ssissi', $newStatus, $note, $adminId, $now, $resolvedAt, $dId);
                mysqli_stmt_execute($stmtU);
                mysqli_stmt_close($stmtU);
                $link = 'room_detail.php?id=' . (int)$dRow['room_id'];
                $msg = 'Dispute pada "' . truncateText((string)$dRow['title'], 50) . '" kini berstatus ' . DISPUTE_STATUSES[$newStatus] . ($note !== '' ? '. Catatan: ' . truncateText($note, 120) : '.');
                notify($conn, (int)$dRow['reporter_id'], 'dispute_update', 'Update dispute kamu', $msg, $link);
                if ((int)$dRow['host_id'] !== (int)$dRow['reporter_id']) {
                    notify($conn, (int)$dRow['host_id'], 'dispute_update', 'Update dispute di room kamu', $msg, $link);
                }
                setFlash('success', 'Dispute diperbarui menjadi "' . DISPUTE_STATUSES[$newStatus] . '" dan pelapor telah diberi notifikasi.');
            }
        }
        header('Location: admin_dashboard.php?dstatus=' . urlencode(inputString($_POST, 'return_filter')) . '#disputes');
        exit;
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

$totalOpenDisputes = countOpenDisputes($conn);
$disputeFilter = inputString($_GET, 'dstatus');
if (!isset(DISPUTE_STATUSES[$disputeFilter])) {
    $disputeFilter = '';
}
$disputeSql = "SELECT d.*, u.name AS reporter_name, h.name AS handler_name, r.title AS room_title
    FROM match_disputes d
    INNER JOIN users u ON u.id = d.reporter_id
    INNER JOIN rooms r ON r.id = d.room_id
    LEFT JOIN users h ON h.id = d.handled_by"
    . ($disputeFilter !== '' ? " WHERE d.status = ?" : " WHERE d.status IN ('open','reviewing')")
    . " ORDER BY d.id DESC LIMIT 50";
$stmtDisp = mysqli_prepare($conn, $disputeSql);
if ($disputeFilter !== '') {
    mysqli_stmt_bind_param($stmtDisp, 's', $disputeFilter);
}
mysqli_stmt_execute($stmtDisp);
$disputes = [];
$resDisp = mysqli_stmt_get_result($stmtDisp);
while ($dr = mysqli_fetch_assoc($resDisp)) {
    $disputes[] = $dr;
}
mysqli_stmt_close($stmtDisp);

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
    SELECT r.id, r.title, r.match_datetime, r.status, r.room_type, c.name AS category_name, u.name AS host_name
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

$tournamentRooms = array_values(array_filter(
    $allRooms,
    static fn(array $room): bool => $room['room_type'] === ROOM_TYPE_TURNAMEN
));

$pageTitle = 'Panel Administrator';
require_once __DIR__ . '/header.php';
?>
<link rel="stylesheet" href="admin_dashboard.css?v=<?= (int)@filemtime(__DIR__ . '/admin_dashboard.css') ?>">

<div class="admin-dashboard">
    <header class="dashboard-header">
        <div>
            <span class="eyebrow">
                <i class="fa-solid fa-screwdriver-wrench" aria-hidden="true"></i>
                Control Panel
            </span>
            <h1 class="page-title">Dashboard Administrator</h1>
        </div>

        <a href="room_create.php" class="btn btn-accent">
            <i class="fa-solid fa-trophy" aria-hidden="true"></i>
            Buat Turnamen
        </a>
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

        <article class="stat-card">
            <span class="stat-label">Dispute Aktif</span>
            <p class="stat-value <?= $totalOpenDisputes > 0 ? 'stat-amber' : '' ?>"><?= $totalOpenDisputes ?></p>
        </article>
    </section>

    <section class="panel" id="disputes" aria-labelledby="dispute-title" style="margin-bottom:1.5rem">
        <div style="display:flex;flex-wrap:wrap;gap:.75rem;align-items:center;justify-content:space-between">
            <h2 class="panel-title" id="dispute-title" style="margin:0">Dispute &amp; Bukti Pertandingan</h2>
            <form method="POST" action="admin_dashboard.php" data-confirm="Sistem memeriksa jadwal 1 jam ke depan dan mengirim pengingat yang belum terkirim." data-confirm-title="Jalankan pengingat sekarang?" data-confirm-label="Jalankan">
                <?= csrfField() ?>
                <input type="hidden" name="admin_action" value="run_reminders">
                <button type="submit" class="btn"><i class="fa-regular fa-bell" aria-hidden="true"></i> Jalankan Pengingat</button>
            </form>
        </div>
        <nav class="ah-chips" aria-label="Filter status dispute" style="margin:1rem 0">
            <a class="ah-chip" href="admin_dashboard.php#disputes" <?= $disputeFilter === '' ? 'aria-current="true"' : '' ?>><span>Aktif</span></a>
            <?php foreach (DISPUTE_STATUSES as $k => $lab): ?>
                <a class="ah-chip" href="admin_dashboard.php?dstatus=<?= e($k) ?>#disputes" <?= $disputeFilter === $k ? 'aria-current="true"' : '' ?>><span><?= e($lab) ?></span></a>
            <?php endforeach; ?>
        </nav>

        <?php if (count($disputes) === 0): ?>
            <p class="ah-hint" style="color:var(--ah-text-muted)"><i class="fa-regular fa-circle-check" aria-hidden="true"></i> Tidak ada dispute pada filter ini.</p>
        <?php endif; ?>
        <?php foreach ($disputes as $d): $dEv = getRoomEvidence($conn, (int)$d['room_id'], (int)$d['id']); ?>
            <article class="ah-admin-dispute">
                <div class="ah-dispute__head">
                    <span class="ah-dispute__reason"><?= e(DISPUTE_REASONS[$d['reason']] ?? $d['reason']) ?></span>
                    <span class="ah-pill ah-pill--<?= e($d['status']) ?>"><?= e(DISPUTE_STATUSES[$d['status']]) ?></span>
                </div>
                <p class="ah-dispute__meta">
                    <a href="room_detail.php?id=<?= (int)$d['room_id'] ?>"><?= e($d['room_title']) ?></a>
                    &middot; oleh <?= e($d['reporter_name']) ?> &middot; <?= e(timeAgo((string)$d['created_at'])) ?>
                </p>
                <p class="ah-dispute__text"><?= e($d['description']) ?></p>
                <?php if (count($dEv) > 0): ?>
                    <div class="ah-evidence-grid">
                        <?php foreach ($dEv as $ev): ?>
                            <?php if ($ev['kind'] === 'image'): ?>
                                <div class="ah-evidence"><img class="ah-evidence__thumb" src="<?= e($ev['path']) ?>" alt="Bukti dispute" loading="lazy"><a class="ah-evidence__open" href="<?= e($ev['path']) ?>" data-lightbox="admin-d<?= (int)$d['id'] ?>" data-caption="Bukti dari <?= e($d['reporter_name']) ?>" aria-label="Perbesar bukti"></a></div>
                            <?php else: ?>
                                <a class="ah-evidence ah-evidence--link" href="<?= e($ev['path']) ?>" target="_blank" rel="noopener noreferrer nofollow"><i class="fa-solid fa-link" aria-hidden="true"></i><strong><?= e(evidenceHostLabel((string)$ev['path'])) ?></strong></a>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <form method="POST" action="admin_dashboard.php" class="ah-form" style="margin-top:.9rem">
                    <?= csrfField() ?>
                    <input type="hidden" name="admin_action" value="dispute_update">
                    <input type="hidden" name="dispute_id" value="<?= (int)$d['id'] ?>">
                    <input type="hidden" name="return_filter" value="<?= e($disputeFilter) ?>">
                    <label class="ah-sr-only" for="dn-<?= (int)$d['id'] ?>">Catatan admin</label>
                    <textarea id="dn-<?= (int)$d['id'] ?>" name="admin_note" class="ah-textarea" style="min-height:4rem" maxlength="500" placeholder="Catatan untuk pelapor dan host (wajib saat selesai/tolak)"><?= e((string)($d['admin_note'] ?? '')) ?></textarea>
                    <div class="ah-admin-dispute__actions">
                        <?php foreach (['reviewing' => 'Tandai Ditinjau', 'resolved' => 'Selesaikan', 'rejected' => 'Tolak'] as $st => $lab): ?>
                            <?php if ($d['status'] !== $st): ?>
                                <button type="submit" name="status" value="<?= e($st) ?>" class="btn <?= $st === 'rejected' ? 'btn-danger' : '' ?>"><?= e($lab) ?></button>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                </form>
                <p class="ah-hint" style="color:var(--ah-text-faint);font-size:.7rem;margin:.5rem 0 0">Koreksi skor/MMR belum otomatis; lakukan manual bila dispute disetujui.</p>
            </article>
        <?php endforeach; ?>
    </section>

    <div class="dashboard-content">
        <section class="panel" aria-labelledby="add-game-title">
            <h2 class="panel-title" id="add-game-title">Tambah Game Esports</h2>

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
            <section class="panel" aria-labelledby="tournament-list-title">
                <h2 class="panel-title" id="tournament-list-title">Kelola Turnamen</h2>

                <?php if (count($tournamentRooms) === 0): ?>
                    <p class="item-description">
                        Belum ada turnamen. Buat turnamen pertama lewat tombol Buat Turnamen.
                    </p>
                <?php else: ?>
                    <div class="item-list">
                        <?php foreach ($tournamentRooms as $tr): ?>
                            <article class="list-item room-item">
                                <div class="item-main">
                                    <span class="room-title"><?= e($tr['title']) ?></span>
                                    <span class="room-details">
                                        <?= e($tr['category_name']) ?> |
                                        <?= date('d M Y, H:i', strtotime((string)$tr['match_datetime'])) ?> WIB |
                                        Status: <strong class="room-status"><?= e($tr['status']) ?></strong>
                                    </span>
                                </div>

                                <div class="item-actions">
                                    <a href="room_detail.php?id=<?= (int)$tr['id'] ?>" class="btn btn-secondary">
                                        Detail
                                    </a>
                                    <?php if (!isRoomLocked((string)$tr['status'])): ?>
                                        <a href="match_finish.php?room_id=<?= (int)$tr['id'] ?>" class="btn btn-accent">
                                            Input Skor
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>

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
                                    data-confirm="Game ini akan dihapus dari master data." data-confirm-title="Hapus kategori?" data-confirm-label="Ya, hapus" data-confirm-tone="danger"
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
                                    <?= e(roomTypeLabel((string)$ar['room_type'])) ?> |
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
</div>

<?php require_once __DIR__ . '/footer.php'; ?>