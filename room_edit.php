<?php

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/room_helper.php';
requireLogin();

$currentUser = getCurrentUser($conn);
$uid = (int)$currentUser['id'];
$roomId = isset($_GET['id']) ? inputInt($_GET, 'id') : inputInt($_POST, 'room_id');

if ($roomId <= 0) {
    setFlash('error', 'ID Room tidak valid.');
    header('Location: index.php');
    exit;
}

$stmtRoom = mysqli_prepare($conn, "SELECT * FROM rooms WHERE id = ? LIMIT 1");
mysqli_stmt_bind_param($stmtRoom, "i", $roomId);
mysqli_stmt_execute($stmtRoom);
$resRoom = mysqli_stmt_get_result($stmtRoom);
$room = mysqli_fetch_assoc($resRoom);
mysqli_stmt_close($stmtRoom);

$roomType = (string)($room['room_type'] ?? ROOM_TYPE_MABAR);
$isTournament = $roomType === ROOM_TYPE_TURNAMEN;

if (!$room) {
    setFlash('error', 'Room tidak ditemukan.');
    header('Location: index.php');
    exit;
}

if ($uid !== (int)$room['host_id'] && !isAdmin()) {
    setFlash('error', 'Hanya Host atau Admin yang dapat mengedit room ini.');
    header('Location: room_detail.php?id=' . $roomId);
    exit;
}

if (isRoomLocked((string)$room['status'])) {
    setFlash('error', 'Room yang sudah selesai atau ditutup tidak dapat diedit.');
    header('Location: room_detail.php?id=' . $roomId);
    exit;
}

$categories = [];
$resCat = mysqli_query($conn, "SELECT id, name, category_type FROM categories ORDER BY id ASC");
if ($resCat) {
    while ($row = mysqli_fetch_assoc($resCat)) {
        $categories[] = $row;
    }
}
$validCategoryIds = array_map(static fn(array $cat): int => (int)$cat['id'], $categories);

$error = '';

$formTitle = (string)$room['title'];
$formCategoryId = (int)$room['category_id'];
$formDatetime = date('Y-m-d\TH:i', strtotime((string)$room['match_datetime']));
$formLocation = (string)$room['location_server'];
$postedExisting = [];
$deleteSlotIds = [];
$formNewSlots = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formTitle = inputString($_POST, 'title');
    $formCategoryId = inputInt($_POST, 'category_id');
    $datetimeInput = inputString($_POST, 'match_datetime');
    $formLocation = inputString($_POST, 'location_server');

    $existingRoles = isset($_POST['existing_roles']) && is_array($_POST['existing_roles']) ? $_POST['existing_roles'] : [];
    $existingTeams = isset($_POST['existing_teams']) && is_array($_POST['existing_teams']) ? $_POST['existing_teams'] : [];
    $newRoles = isset($_POST['new_roles']) && is_array($_POST['new_roles']) ? $_POST['new_roles'] : [];
    $newTeams = isset($_POST['new_teams']) && is_array($_POST['new_teams']) ? $_POST['new_teams'] : [];

    if (isset($_POST['delete_slots']) && is_array($_POST['delete_slots'])) {
        foreach ($_POST['delete_slots'] as $deleteValue) {
            if (is_string($deleteValue) && preg_match('/^[0-9]{1,10}$/', $deleteValue) === 1 && (int)$deleteValue > 0) {
                $deleteSlotIds[(int)$deleteValue] = true;
            }
        }
    }

    foreach (array_keys($existingRoles) as $slotKey) {
        if (!is_int($slotKey) || $slotKey <= 0) {
            continue;
        }
        $postedExisting[$slotKey] = [
            'role' => trim((string)preg_replace('/\s+/u', ' ', inputString($existingRoles, (string)$slotKey))),
            'team' => ($isTournament && inputString($existingTeams, (string)$slotKey) === 'Tim B') ? 'Tim B' : 'Tim A'
        ];
    }

    foreach (array_keys($newRoles) as $slotKey) {
        $rName = trim((string)preg_replace('/\s+/u', ' ', inputString($newRoles, (string)$slotKey)));
        if ($rName === '') {
            continue;
        }
        $formNewSlots[] = [
            'role' => $rName,
            'team' => ($isTournament && inputString($newTeams, (string)$slotKey) === 'Tim B') ? 'Tim B' : 'Tim A'
        ];
    }

    $formattedDatetime = parseMatchDatetime($datetimeInput);
    if ($formattedDatetime !== null) {
        $formDatetime = date('Y-m-d\TH:i', strtotime($formattedDatetime));
    }

    $rolesToSave = [];
    $hasEmptyRole = false;
    foreach ($postedExisting as $slotId => $slotData) {
        if (isset($deleteSlotIds[$slotId])) {
            continue;
        }
        if ($slotData['role'] === '') {
            $hasEmptyRole = true;
        }
        $rolesToSave[] = $slotData['role'];
    }
    foreach ($formNewSlots as $slotData) {
        $rolesToSave[] = $slotData['role'];
    }
    $roleTooLong = false;
    foreach ($rolesToSave as $roleName) {
        if (textLength($roleName) > FIELD_MAX['role']) {
            $roleTooLong = true;
        }
    }

    if (!verifyCsrfToken()) {
        $error = 'Sesi formulir sudah kedaluwarsa. Silakan muat ulang halaman lalu simpan kembali.';
    } elseif ($formTitle === '' || $datetimeInput === '' || $formLocation === '') {
        $error = 'Judul room, waktu tanding, dan server / lobby wajib diisi.';
    } elseif (textLength($formTitle) > FIELD_MAX['room_title']) {
        $error = 'Judul room maksimal ' . FIELD_MAX['room_title'] . ' karakter.';
    } elseif (textLength($formLocation) > FIELD_MAX['room_location']) {
        $error = 'Server / lobby maksimal ' . FIELD_MAX['room_location'] . ' karakter.';
    } elseif (!in_array($formCategoryId, $validCategoryIds, true)) {
        $error = 'Game esports yang dipilih tidak valid.';
    } elseif ($formattedDatetime === null) {
        $error = 'Format waktu tanding tidak valid.';
    } elseif ($hasEmptyRole) {
        $error = 'Nama role pada setiap slot wajib diisi.';
    } elseif ($roleTooLong) {
        $error = 'Nama role maksimal ' . FIELD_MAX['role'] . ' karakter.';
    } else {
        $failMessage = '';

        mysqli_begin_transaction($conn);
        try {
            $stmtLock = mysqli_prepare($conn, "SELECT id, status FROM rooms WHERE id = ? LIMIT 1 FOR UPDATE");
            mysqli_stmt_bind_param($stmtLock, "i", $roomId);
            mysqli_stmt_execute($stmtLock);
            $lockedRoom = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtLock));
            mysqli_stmt_close($stmtLock);

            if (!$lockedRoom || isRoomLocked((string)$lockedRoom['status'])) {
                $failMessage = 'Room sudah selesai, ditutup, atau tidak ditemukan sehingga tidak dapat diedit.';
            }

            if ($failMessage === '') {
                $delId = 0;
                $stmtDelSlot = mysqli_prepare($conn, "DELETE FROM room_slots WHERE id = ? AND room_id = ? AND player_id IS NULL");
                mysqli_stmt_bind_param($stmtDelSlot, "ii", $delId, $roomId);
                $stmtFindSlot = mysqli_prepare($conn, "SELECT role_needed FROM room_slots WHERE id = ? AND room_id = ? LIMIT 1");
                mysqli_stmt_bind_param($stmtFindSlot, "ii", $delId, $roomId);

                foreach (array_keys($deleteSlotIds) as $delId) {
                    mysqli_stmt_execute($stmtDelSlot);
                    if ((int)mysqli_stmt_affected_rows($stmtDelSlot) < 1) {
                        mysqli_stmt_execute($stmtFindSlot);
                        $stillThere = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtFindSlot));
                        if ($stillThere) {
                            $failMessage = 'Slot "' . $stillThere['role_needed'] . '" baru saja diisi pemain sehingga tidak dapat dihapus. Muat ulang halaman lalu coba lagi.';
                            break;
                        }
                    }
                }
                mysqli_stmt_close($stmtDelSlot);
                mysqli_stmt_close($stmtFindSlot);
            }

            if ($failMessage === '') {
                $updRole = '';
                $updTeam = '';
                $updId = 0;
                $stmtUpdSlot = mysqli_prepare($conn, "UPDATE room_slots SET role_needed = ?, team_side = ? WHERE id = ? AND room_id = ?");
                mysqli_stmt_bind_param($stmtUpdSlot, "ssii", $updRole, $updTeam, $updId, $roomId);
                foreach ($postedExisting as $updId => $slotData) {
                    if (isset($deleteSlotIds[$updId])) {
                        continue;
                    }
                    $updRole = $slotData['role'];
                    $updTeam = $slotData['team'];
                    mysqli_stmt_execute($stmtUpdSlot);
                }
                mysqli_stmt_close($stmtUpdSlot);

                $insRole = '';
                $insTeam = '';
                $stmtInsSlot = mysqli_prepare($conn, "INSERT INTO room_slots (room_id, player_id, role_needed, team_side, joined_at) VALUES (?, NULL, ?, ?, NULL)");
                mysqli_stmt_bind_param($stmtInsSlot, "iss", $roomId, $insRole, $insTeam);
                foreach ($formNewSlots as $slotData) {
                    $insRole = $slotData['role'];
                    $insTeam = $slotData['team'];
                    mysqli_stmt_execute($stmtInsSlot);
                }
                mysqli_stmt_close($stmtInsSlot);

                $stmtTotal = mysqli_prepare($conn, "SELECT COUNT(*) AS c FROM room_slots WHERE room_id = ?");
                mysqli_stmt_bind_param($stmtTotal, "i", $roomId);
                mysqli_stmt_execute($stmtTotal);
                $maxSlots = (int)(mysqli_fetch_assoc(mysqli_stmt_get_result($stmtTotal))['c'] ?? 0);
                mysqli_stmt_close($stmtTotal);

                if ($maxSlots < MIN_ROOM_SLOTS) {
                    $failMessage = 'Minimal harus tersisa ' . MIN_ROOM_SLOTS . ' slot role di dalam room.';
                } elseif ($maxSlots > MAX_ROOM_SLOTS) {
                    $failMessage = 'Maksimal ' . MAX_ROOM_SLOTS . ' slot role di dalam room.';
                }

                if ($failMessage === '' && $isTournament) {
                    $stmtTeams = mysqli_prepare($conn, "SELECT COUNT(DISTINCT team_side) AS c FROM room_slots WHERE room_id = ?");
                    mysqli_stmt_bind_param($stmtTeams, "i", $roomId);
                    mysqli_stmt_execute($stmtTeams);
                    $teamKinds = (int)(mysqli_fetch_assoc(mysqli_stmt_get_result($stmtTeams))['c'] ?? 0);
                    mysqli_stmt_close($stmtTeams);
                    if ($teamKinds < 2) {
                        $failMessage = 'Turnamen membutuhkan minimal 1 slot di Tim A dan 1 slot di Tim B.';
                    }
                }
            }

            if ($failMessage === '') {
                $stmtUpdRoom = mysqli_prepare(
                    $conn,
                    "UPDATE rooms SET category_id = ?, title = ?, match_datetime = ?, location_server = ?, max_slots = ? WHERE id = ?"
                );
                mysqli_stmt_bind_param($stmtUpdRoom, "isssii", $formCategoryId, $formTitle, $formattedDatetime, $formLocation, $maxSlots, $roomId);
                mysqli_stmt_execute($stmtUpdRoom);
                mysqli_stmt_close($stmtUpdRoom);

                syncRoomStatus($conn, $roomId);
                mysqli_commit($conn);
            } else {
                mysqli_rollback($conn);
            }
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            error_log('[ArenaHub] room_edit gagal: ' . $e->getMessage());
            $failMessage = 'Gagal menyimpan perubahan room. Silakan periksa kembali input kamu.';
        }

        if ($failMessage === '') {
            $changes = [];
            if (strtotime((string)$room['match_datetime']) !== strtotime((string)$formattedDatetime)) {
                $changes[] = 'jadwal menjadi ' . date('d M Y, H:i', (int)strtotime((string)$formattedDatetime)) . ' WIB';
            }
            if ((string)$room['location_server'] !== (string)$formLocation) {
                $changes[] = 'server/lobby menjadi ' . $formLocation;
            }
            if ((string)$room['title'] !== (string)$formTitle) {
                $changes[] = 'judul diperbarui';
            }
            if ($changes) {
                notifyUsers($conn, getRoomParticipantIds($conn, $roomId, true), 'room_updated', 'Room diperbarui: ' . truncateText((string)$formTitle, 50), ucfirst(implode(', ', $changes)) . '.', 'room_detail.php?id=' . $roomId, true, $uid);
            }
            setFlash('success', 'Informasi room dan susunan slot berhasil diperbarui.');
            header('Location: room_detail.php?id=' . $roomId);
            exit;
        }
        $error = $failMessage;
    }
}

$currentSlots = [];
$stmtSlots = mysqli_prepare($conn, "
    SELECT rs.*, u.name AS player_name
    FROM room_slots rs
    LEFT JOIN users u ON u.id = rs.player_id
    WHERE rs.room_id = ?
    ORDER BY rs.id ASC
");
mysqli_stmt_bind_param($stmtSlots, "i", $roomId);
mysqli_stmt_execute($stmtSlots);
$resSlots = mysqli_stmt_get_result($stmtSlots);
while ($s = mysqli_fetch_assoc($resSlots)) {
    $sid = (int)$s['id'];
    if ($error !== '' && isset($postedExisting[$sid])) {
        $s['role_needed'] = $postedExisting[$sid]['role'];
        $s['team_side'] = $postedExisting[$sid]['team'];
    }
    $s['mark_delete'] = $error !== '' && isset($deleteSlotIds[$sid]);
    $currentSlots[] = $s;
}
mysqli_stmt_close($stmtSlots);

$pageTitle = 'Edit Room Arena';
require_once __DIR__ . '/header.php';
?>

<link rel="stylesheet" href="room_edit.css?v=<?= (int)@filemtime(__DIR__ . '/room_edit.css') ?>">

<div class="room-edit-page">
    <div class="room-edit-header">
        <div>
            <h1 class="room-edit-header__title">Edit Room Arena</h1>
            <p class="room-edit-header__subtitle">Perbarui jadwal, server/lobby, atau sesuaikan kuota slot role</p>
        </div>
        <a href="room_detail.php?id=<?= (int)$room['id'] ?>" class="room-edit-header__back">
            <i class="fa-solid fa-arrow-left room-edit-header__back-icon"></i>Kembali
        </a>
    </div>

    <?php if ($error !== ''): ?>
        <div class="room-edit-error">
            <?= e($error) ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="room_edit.php" class="room-edit-form">
        <?= csrfField() ?>
        <input type="hidden" name="room_id" value="<?= (int)$room['id'] ?>">

        <div>
            <label for="title" class="room-edit-form__label">Judul Room</label>
            <input
                type="text"
                id="title"
                name="title"
                value="<?= e($formTitle) ?>"
                required
                maxlength="<?= (int)FIELD_MAX['room_title'] ?>"
                class="room-edit-form__control"
            >
        </div>

        <div class="room-edit-form__row">
            <div>
                <label for="category_id" class="room-edit-form__label">Game Esports</label>
                <select
                    id="category_id"
                    name="category_id"
                    class="room-edit-form__control"
                >
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= (int)$cat['id'] ?>" <?= $formCategoryId === (int)$cat['id'] ? 'selected' : '' ?>>
                            <?= e($cat['name']) ?> (<?= e($cat['category_type']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label for="match_datetime" class="room-edit-form__label">Waktu Tanding</label>
                <input
                    type="datetime-local"
                    id="match_datetime"
                    name="match_datetime"
                    value="<?= e($formDatetime) ?>"
                    required
                    class="room-edit-form__control"
                >
            </div>

            <div>
                <label for="location_server" class="room-edit-form__label">Server / Lobby Discord</label>
                <input
                    type="text"
                    id="location_server"
                    name="location_server"
                    value="<?= e($formLocation) ?>"
                    required
                    maxlength="<?= (int)FIELD_MAX['room_location'] ?>"
                    class="room-edit-form__control"
                >
            </div>
        </div>

        <div class="room-edit-slots">
            <div class="room-edit-slots__header">
                <div>
                    <h2 class="room-edit-slots__title">Susunan Slot Role</h2>
                    <p class="room-edit-slots__hint">Slot kosong dapat dihapus dengan mencentang opsi Hapus (<?= (int)MIN_ROOM_SLOTS ?>-<?= (int)MAX_ROOM_SLOTS ?> slot)</p>
                </div>
                <div class="room-edit-slots__tools">
                    <button
                        type="button"
                        onclick="applyFlexSlots()"
                        class="room-edit-slots__preset-button room-edit-slots__preset-button--flex"
                        title="Ubah semua slot menjadi bebas tanpa terikat role"
                    >
                        <i class="fa-solid fa-shuffle room-edit-slots__add-icon"></i>Isi Bebas (Flex)
                    </button>
                    <button
                        type="button"
                        onclick="addNewSlot('Flex', 'Tim A')"
                        class="room-edit-slots__add-button"
                    >
                        <i class="fa-solid fa-plus room-edit-slots__add-icon"></i>Tambah Slot Baru
                    </button>
                </div>
            </div>

            <div class="room-edit-slots__list" id="edit-slots-container">
                <?php foreach ($currentSlots as $slot): ?>
                    <div class="room-edit-slot <?= $isTournament ? '' : 'room-edit-slot--single' ?>">
                        <div class="room-edit-slot__role-cell">
                            <input
                                type="text"
                                name="existing_roles[<?= (int)$slot['id'] ?>]"
                                value="<?= e($slot['role_needed']) ?>"
                                required
                                maxlength="<?= (int)FIELD_MAX['role'] ?>"
                                class="room-edit-slot__input"
                            >
                        </div>
                        <?php if ($isTournament): ?>
                            <div class="room-edit-slot__team-cell">
                                <select
                                    name="existing_teams[<?= (int)$slot['id'] ?>]"
                                    class="room-edit-slot__select"
                                >
                                    <option value="Tim A" <?= $slot['team_side'] === 'Tim A' ? 'selected' : '' ?>>Tim A</option>
                                    <option value="Tim B" <?= $slot['team_side'] === 'Tim B' ? 'selected' : '' ?>>Tim B</option>
                                </select>
                            </div>
                        <?php else: ?>
                            <input type="hidden" name="existing_teams[<?= (int)$slot['id'] ?>]" value="Tim A">
                        <?php endif; ?>
                        <div class="room-edit-slot__action-cell">
                            <?php if ($slot['player_name']): ?>
                                <span class="room-edit-slot__player"><i class="fa-solid fa-user-check room-edit-slot__player-icon"></i><?= e($slot['player_name']) ?></span>
                            <?php else: ?>
                                <label class="room-edit-slot__delete">
                                    <input type="checkbox" name="delete_slots[]" value="<?= (int)$slot['id'] ?>" <?= $slot['mark_delete'] ? 'checked' : '' ?> class="room-edit-slot__checkbox">
                                    <span>Hapus Slot</span>
                                </label>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="room-edit-actions">
            <a href="room_detail.php?id=<?= (int)$room['id'] ?>" class="room-edit-button room-edit-button--secondary">
                Batal
            </a>
            <button
                type="submit"
                class="room-edit-button room-edit-button--primary"
            >
                <i class="fa-solid fa-floppy-disk"></i>
                <span>Simpan Perubahan</span>
            </button>
        </div>
    </form>
</div>

<script>
const ROLE_MAX_LENGTH = <?= (int)FIELD_MAX['role'] ?>;
const IS_TOURNAMENT = <?= $isTournament ? 'true' : 'false' ?>;
const INITIAL_NEW_SLOTS = <?= json_encode($formNewSlots, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;

function addNewSlot(roleName, teamSide) {
    const container = document.getElementById('edit-slots-container');

    const teamCell = IS_TOURNAMENT ? `
        <div class="room-edit-slot__team-cell">
            <select
                name="new_teams[]"
                class="room-edit-slot__select"
            >
                <option value="Tim A">Tim A</option>
                <option value="Tim B">Tim B</option>
            </select>
        </div>` : `<input type="hidden" name="new_teams[]" value="Tim A">`;

    const row = document.createElement('div');
    row.className = 'room-edit-slot room-edit-slot--new' + (IS_TOURNAMENT ? '' : ' room-edit-slot--single');
    row.innerHTML = `
        <div class="room-edit-slot__role-cell">
            <input
                type="text"
                name="new_roles[]"
                required
                maxlength="${ROLE_MAX_LENGTH}"
                placeholder="Role Baru (contoh: Duelist / Roamer)"
                class="room-edit-slot__input"
            >
        </div>
        ${teamCell}
        <div class="room-edit-slot__action-cell room-edit-slot__action-cell--new">
            <button type="button" onclick="this.closest('.room-edit-slot').remove()" class="room-edit-slot__cancel-button">
                <i class="fa-solid fa-xmark room-edit-slot__cancel-icon"></i>Batal
            </button>
        </div>
    `;

    row.querySelector('input[type="text"]').value = roleName;
    if (IS_TOURNAMENT) {
        row.querySelector('select').value = teamSide === 'Tim B' ? 'Tim B' : 'Tim A';
    }
    container.appendChild(row);
}

function applyFlexSlots() {
    const inputs = document.querySelectorAll('#edit-slots-container input[type="text"]');
    inputs.forEach(inp => { inp.value = 'Flex'; });
}

document.addEventListener('DOMContentLoaded', () => {
    if (Array.isArray(INITIAL_NEW_SLOTS)) {
        INITIAL_NEW_SLOTS.forEach(slot => addNewSlot(slot.role, slot.team));
    }
});
</script>

<?php require_once __DIR__ . '/footer.php'; ?>