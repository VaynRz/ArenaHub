<?php

require_once __DIR__ . '/database.php';
requireLogin();

$currentUser = getCurrentUser($conn);
$uid = (int)$currentUser['id'];
$roomId = isset($_GET['room_id']) ? inputInt($_GET, 'room_id') : inputInt($_POST, 'room_id');

if ($roomId <= 0) {
    setFlash('error', 'ID Room tidak valid.');
    header('Location: index.php');
    exit;
}

$sqlRoom = "
    SELECT r.*, c.name AS category_name, c.icon_class, u.name AS host_name
    FROM rooms r
    INNER JOIN categories c ON c.id = r.category_id
    INNER JOIN users u ON u.id = r.host_id
    WHERE r.id = ?
    LIMIT 1
";
$stmtRoom = mysqli_prepare($conn, $sqlRoom);
mysqli_stmt_bind_param($stmtRoom, "i", $roomId);
mysqli_stmt_execute($stmtRoom);
$resRoom = mysqli_stmt_get_result($stmtRoom);
$room = mysqli_fetch_assoc($resRoom);
mysqli_stmt_close($stmtRoom);

if (!$room) {
    setFlash('error', 'Room tidak ditemukan.');
    header('Location: index.php');
    exit;
}

if ($uid !== (int)$room['host_id'] && !isAdmin()) {
    setFlash('error', 'Hanya Host penyelenggara atau Admin yang dapat menginput skor akhir pertandingan.');
    header('Location: room_detail.php?id=' . $roomId);
    exit;
}

if ($room['status'] === 'finished') {
    setFlash('error', 'Skor pertandingan untuk room ini sudah pernah diinput sebelumnya.');
    header('Location: room_detail.php?id=' . $roomId);
    exit;
}

if (isRoomLocked((string)$room['status'])) {
    setFlash('error', 'Room ini sudah ditutup sehingga skor pertandingan tidak dapat diinput.');
    header('Location: room_detail.php?id=' . $roomId);
    exit;
}

$teamAPlayers = [];
$teamBPlayers = [];
$sqlSlots = "
    SELECT rs.team_side, rs.role_needed, rs.player_id, u.name AS player_name, u.mmr_points
    FROM room_slots rs
    LEFT JOIN users u ON u.id = rs.player_id
    WHERE rs.room_id = ?
    ORDER BY rs.id ASC
";
$stmtSlots = mysqli_prepare($conn, $sqlSlots);
mysqli_stmt_bind_param($stmtSlots, "i", $roomId);
mysqli_stmt_execute($stmtSlots);
$resSlots = mysqli_stmt_get_result($stmtSlots);
while ($s = mysqli_fetch_assoc($resSlots)) {
    if ($s['team_side'] === 'Tim B') {
        $teamBPlayers[] = $s;
    } else {
        $teamAPlayers[] = $s;
    }
}
mysqli_stmt_close($stmtSlots);

$willAwardMmr = matchAwardsMmr($teamAPlayers, $teamBPlayers);

$error = '';
$formScoreA = '0';
$formScoreB = '0';
$formMvp = '0';
$formNotes = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formScoreA = inputString($_POST, 'score_team_a');
    $formScoreB = inputString($_POST, 'score_team_b');
    $formMvp = inputString($_POST, 'mvp_player_id', '0');
    $formNotes = inputString($_POST, 'match_notes');

    if (!verifyCsrfToken()) {
        $error = 'Sesi formulir sudah kedaluwarsa. Silakan muat ulang halaman lalu simpan kembali.';
    } elseif (preg_match('/^[0-9]{1,3}$/', $formScoreA) !== 1 || preg_match('/^[0-9]{1,3}$/', $formScoreB) !== 1) {
        $error = 'Skor kedua tim wajib diisi dengan angka bulat antara 0 dan 999.';
    } elseif (preg_match('/^[0-9]{1,10}$/', $formMvp) !== 1) {
        $error = 'Pilihan MVP tidak valid.';
    } elseif (textLength($formNotes) > FIELD_MAX['match_notes']) {
        $error = 'Catatan pertandingan maksimal ' . FIELD_MAX['match_notes'] . ' karakter.';
    } else {
        $scoreA = (int)$formScoreA;
        $scoreB = (int)$formScoreB;
        $mvpPlayerId = (int)$formMvp > 0 ? (int)$formMvp : null;
        $matchNotes = $formNotes !== '' ? $formNotes : 'Pertandingan selesai dengan baik dan fair play.';

        if ($scoreA > $scoreB) {
            $winnerSide = 'Tim A';
        } elseif ($scoreB > $scoreA) {
            $winnerSide = 'Tim B';
        } else {
            $winnerSide = 'Draw';
        }

        $failMessage = '';
        $mmrAwarded = false;

        mysqli_begin_transaction($conn);
        try {
            $stmtLock = mysqli_prepare($conn, "SELECT id, status FROM rooms WHERE id = ? LIMIT 1 FOR UPDATE");
            mysqli_stmt_bind_param($stmtLock, "i", $roomId);
            mysqli_stmt_execute($stmtLock);
            $lockedRoom = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtLock));
            mysqli_stmt_close($stmtLock);

            if (!$lockedRoom) {
                $failMessage = 'Room tidak ditemukan.';
            } elseif ($lockedRoom['status'] === 'finished') {
                $failMessage = 'Skor pertandingan untuk room ini sudah pernah diinput sebelumnya.';
            } elseif (isRoomLocked((string)$lockedRoom['status'])) {
                $failMessage = 'Room ini sudah ditutup sehingga skor pertandingan tidak dapat diinput.';
            }

            if ($failMessage === '') {
                $stmtPart = mysqli_prepare($conn, "SELECT player_id, team_side FROM room_slots WHERE room_id = ? AND player_id IS NOT NULL ORDER BY player_id ASC");
                mysqli_stmt_bind_param($stmtPart, "i", $roomId);
                mysqli_stmt_execute($stmtPart);
                $resPart = mysqli_stmt_get_result($stmtPart);
                $participants = [];
                $sideA = [];
                $sideB = [];
                while ($p = mysqli_fetch_assoc($resPart)) {
                    $participants[] = $p;
                    if ($p['team_side'] === 'Tim B') {
                        $sideB[] = $p;
                    } else {
                        $sideA[] = $p;
                    }
                }
                mysqli_stmt_close($stmtPart);
                $mmrAwarded = matchAwardsMmr($sideA, $sideB);

                $participantIds = array_map(static fn(array $p): int => (int)$p['player_id'], $participants);
                if ($mvpPlayerId !== null && !in_array($mvpPlayerId, $participantIds, true)) {
                    $failMessage = 'Pemain MVP yang dipilih bukan peserta room ini.';
                }
            }

            if ($failMessage === '') {
                $stmtIns = mysqli_prepare(
                    $conn,
                    "INSERT INTO match_results (room_id, score_team_a, score_team_b, winner_side, mvp_player_id, match_notes) VALUES (?, ?, ?, ?, ?, ?)"
                );
                mysqli_stmt_bind_param($stmtIns, "iiisis", $roomId, $scoreA, $scoreB, $winnerSide, $mvpPlayerId, $matchNotes);
                mysqli_stmt_execute($stmtIns);
                mysqli_stmt_close($stmtIns);

                $stmtUpdRoom = mysqli_prepare($conn, "UPDATE rooms SET status = 'finished' WHERE id = ?");
                mysqli_stmt_bind_param($stmtUpdRoom, "i", $roomId);
                mysqli_stmt_execute($stmtUpdRoom);
                mysqli_stmt_close($stmtUpdRoom);

                if ($mmrAwarded) {
                    $mmrFloor = MMR_FLOOR;
                    $delta = 0;
                    $pid = 0;
                    $stmtMmr = mysqli_prepare($conn, "UPDATE users SET mmr_points = GREATEST(?, mmr_points + ?) WHERE id = ?");
                    mysqli_stmt_bind_param($stmtMmr, "iii", $mmrFloor, $delta, $pid);
                    foreach ($participants as $p) {
                        $pid = (int)$p['player_id'];
                        $delta = getMmrDelta($winnerSide, (string)$p['team_side']);
                        mysqli_stmt_execute($stmtMmr);
                    }
                    mysqli_stmt_close($stmtMmr);
                }

                mysqli_commit($conn);
            } else {
                mysqli_rollback($conn);
            }
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            if (isDuplicateKeyError($e)) {
                $failMessage = 'Skor pertandingan untuk room ini sudah pernah diinput sebelumnya.';
            } else {
                error_log('[ArenaHub] match_finish gagal: ' . $e->getMessage());
                $failMessage = 'Gagal menyimpan hasil pertandingan. Silakan coba lagi.';
            }
        }

        if ($failMessage === '') {
            if ($mmrAwarded) {
                setFlash('success', 'Skor akhir berhasil disimpan! Poin MMR seluruh peserta telah diperbarui secara otomatis.');
            } else {
                setFlash('success', 'Skor akhir berhasil disimpan. MMR tidak berubah karena salah satu tim tidak memiliki pemain terdaftar.');
            }
            header('Location: room_detail.php?id=' . $roomId);
            exit;
        }
        $error = $failMessage;
    }
}

$pageTitle = 'Input Skor Akhir & Update MMR';
require_once __DIR__ . '/header.php';
?>

<link rel="stylesheet" href="match_finish.css">

<div class="match-finish-page">
    <div class="match-finish-header">
        <div>
            <h1 class="match-finish-header__title">Selesaikan Pertandingan &amp; Input Skor</h1>
            <p class="match-finish-header__subtitle">Sistem akan otomatis menghitung kenaikan (<?= sprintf('%+d', MMR_WIN) ?> MMR) bagi tim pemenang dan (<?= sprintf('%+d', MMR_LOSS) ?> MMR) bagi tim kalah</p>
        </div>
        <a href="room_detail.php?id=<?= (int)$room['id'] ?>" class="match-finish-header__back">
            <i class="fa-solid fa-arrow-left match-finish-header__back-icon"></i>Kembali
        </a>
    </div>

    <?php if ($error !== ''): ?>
        <div class="match-finish-error">
            <?= e($error) ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="match_finish.php" class="match-finish-form">
        <?= csrfField() ?>
        <input type="hidden" name="room_id" value="<?= (int)$room['id'] ?>">

        <div class="match-finish-info">
            <span class="match-finish-info__category">
                <i class="<?= e($room['icon_class']) ?> match-finish-info__category-icon"></i><?= e($room['category_name']) ?>
            </span>
            <h2 class="match-finish-info__title"><?= e($room['title']) ?></h2>
            <p class="match-finish-info__meta"><?= e($room['location_server']) ?> - <?= date('d M Y, H:i', strtotime($room['match_datetime'])) ?> WIB</p>
        </div>
        
        <div class="match-finish-scores">
            <div class="match-finish-team match-finish-team--a">
                <label for="score_team_a" class="match-finish-team__label match-finish-team__label--a">
                    Skor Akhir Tim A
                </label>
                <input
                    type="number"
                    id="score_team_a"
                    name="score_team_a"
                    min="0"
                    max="999"
                    step="1"
                    inputmode="numeric"
                    value="<?= e($formScoreA) ?>"
                    required
                    class="match-finish-team__input match-finish-team__input--a font-mono-num"
                >
                <div class="match-finish-team__players">
                    <?php foreach ($teamAPlayers as $pa): ?>
                        <div class="match-finish-team__player">
                            <span class="match-finish-team__player-role"><?= e($pa['role_needed']) ?>:</span>
                            <span class="match-finish-team__player-name"><?= $pa['player_name'] ? e($pa['player_name']) : 'Kosong' ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="match-finish-scores__vs font-mono-num">
                VS
            </div>

            <div class="match-finish-team match-finish-team--b">
                <label for="score_team_b" class="match-finish-team__label match-finish-team__label--b">
                    Skor Akhir Tim B
                </label>
                <input
                    type="number"
                    id="score_team_b"
                    name="score_team_b"
                    min="0"
                    max="999"
                    step="1"
                    inputmode="numeric"
                    value="<?= e($formScoreB) ?>"
                    required
                    class="match-finish-team__input match-finish-team__input--b font-mono-num"
                >
                <div class="match-finish-team__players">
                    <?php if (count($teamBPlayers) === 0): ?>
                        <p class="match-finish-team__external">Lawan Eksternal / Publik</p>
                    <?php else: ?>
                        <?php foreach ($teamBPlayers as $pb): ?>
                            <div class="match-finish-team__player">
                                <span class="match-finish-team__player-role"><?= e($pb['role_needed']) ?>:</span>
                                <span class="match-finish-team__player-name"><?= $pb['player_name'] ? e($pb['player_name']) : 'Kosong' ?></span>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <?php if (countFilledSlots($teamAPlayers) + countFilledSlots($teamBPlayers) > 0): ?>
            <div>
                <label for="mvp_player_id" class="match-finish-field__label">
                    MVP Pertandingan <span class="match-finish-field__optional">(opsional)</span>
                </label>
                <select
                    id="mvp_player_id"
                    name="mvp_player_id"
                    class="match-finish-field__control"
                >
                    <option value="0">Tanpa MVP</option>
                    <?php foreach (['Tim A' => $teamAPlayers, 'Tim B' => $teamBPlayers] as $teamLabel => $teamPlayers): ?>
                        <?php if (countFilledSlots($teamPlayers) > 0): ?>
                            <optgroup label="<?= e($teamLabel) ?>">
                                <?php foreach ($teamPlayers as $tp): ?>
                                    <?php if ($tp['player_id'] !== null): ?>
                                        <option value="<?= (int)$tp['player_id'] ?>" <?= $formMvp === (string)(int)$tp['player_id'] ? 'selected' : '' ?>>
                                            <?= e($tp['player_name']) ?> - <?= e($tp['role_needed']) ?>
                                        </option>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </select>
                <p class="match-finish-field__hint">MVP hanya penghargaan yang tampil di profil dan riwayat, tidak mengubah MMR.</p>
            </div>
        <?php endif; ?>

        <div>
            <label for="match_notes" class="match-finish-field__label">
                Catatan / Highlight Pertandingan
            </label>
            <textarea
                id="match_notes"
                name="match_notes"
                rows="3"
                maxlength="<?= (int)FIELD_MAX['match_notes'] ?>"
                placeholder="Contoh: Scrim sengit di map Ascent, MVP diraih Duelist Tim A dengan clutch 1v3 di ronde akhir!"
                class="match-finish-field__control"
            ><?= e($formNotes) ?></textarea>
        </div>

        <div class="match-finish-notice match-finish-notice--info">
            <i class="fa-solid fa-bolt match-finish-notice__icon"></i>
            <div>
                <strong class="match-finish-notice__title">Aturan Kalkulasi Auto-MMR ArenaHub:</strong>
                <span>Pemenang otomatis mendapatkan <strong><?= sprintf('%+d', MMR_WIN) ?> MMR</strong>, tim kalah <strong><?= sprintf('%+d', MMR_LOSS) ?> MMR</strong>, dan jika hasil seri (Draw) kedua tim mendapatkan <strong><?= sprintf('%+d', MMR_DRAW) ?> MMR</strong>. MMR tidak akan turun di bawah <?= (int)MMR_FLOOR ?>.</span>
            </div>
        </div>

        <?php if (!$willAwardMmr): ?>
            <div class="match-finish-notice match-finish-notice--warning">
                <i class="fa-solid fa-triangle-exclamation match-finish-notice__icon"></i>
                <div>
                    <strong class="match-finish-notice__title">MMR tidak akan berubah</strong>
                    <span>Salah satu tim belum memiliki pemain terdaftar, sehingga hasil pertandingan ini hanya dicatat di riwayat skor tanpa mengubah MMR siapa pun.</span>
                </div>
            </div>
        <?php endif; ?>

        <div class="match-finish-actions">
            <a href="room_detail.php?id=<?= (int)$room['id'] ?>" class="match-finish-button match-finish-button--secondary">
                Batal
            </a>
            <button type="submit" class="match-finish-button match-finish-button--primary">
                <i class="fa-solid fa-check-double"></i>
                <span>Simpan Skor &amp; Bagikan MMR</span>
            </button>
        </div>
    </form>
</div>

<?php require_once __DIR__ . '/footer.php'; ?>