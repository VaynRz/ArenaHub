<?php

require_once __DIR__ . '/database.php';
requireLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

$currentUser = getCurrentUser($conn);
$uid = (int)$currentUser['id'];
$action = inputString($_POST, 'action');
$roomId = inputInt($_POST, 'room_id');
$slotId = inputInt($_POST, 'slot_id');

if ($roomId <= 0) {
    setFlash('error', 'Room tidak valid.');
    header('Location: index.php');
    exit;
}

$backUrl = 'room_detail.php?id=' . $roomId;
requireCsrf($backUrl);

$validActions = ['claim_slot', 'switch_slot', 'leave_slot', 'kick_slot', 'post_comment', 'delete_room'];
if (!in_array($action, $validActions, true)) {
    header('Location: ' . $backUrl);
    exit;
}

function doClaimSlot(mysqli $conn, int $roomId, int $slotId, int $uid, string $roomStatus): array {
    if ($roomStatus !== 'open') {
        return [false, 'Room ini sudah penuh atau telah selesai.'];
    }
    if ($slotId <= 0) {
        return [false, 'Slot role tidak valid.'];
    }

    $stmtCheckUser = mysqli_prepare($conn, "SELECT id FROM room_slots WHERE room_id = ? AND player_id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmtCheckUser, "ii", $roomId, $uid);
    mysqli_stmt_execute($stmtCheckUser);
    $resCheckUser = mysqli_stmt_get_result($stmtCheckUser);
    $alreadyJoined = mysqli_fetch_assoc($resCheckUser);
    mysqli_stmt_close($stmtCheckUser);

    if ($alreadyJoined) {
        return [false, 'Kamu sudah terdaftar di room ini. Gunakan tombol Pindah jika ingin berganti role.'];
    }

    $stmtClaim = mysqli_prepare(
        $conn,
        "UPDATE room_slots SET player_id = ?, joined_at = NOW() WHERE id = ? AND room_id = ? AND player_id IS NULL"
    );
    mysqli_stmt_bind_param($stmtClaim, "iii", $uid, $slotId, $roomId);
    mysqli_stmt_execute($stmtClaim);
    $affected = (int)mysqli_stmt_affected_rows($stmtClaim);
    mysqli_stmt_close($stmtClaim);

    if ($affected < 1) {
        return [false, 'Slot tersebut baru saja diambil oleh pemain lain.'];
    }

    syncRoomStatus($conn, $roomId);
    return [true, 'Slot role berhasil diambil.'];
}

function doSwitchSlot(mysqli $conn, int $roomId, int $slotId, int $uid, string $roomStatus): array {
    if (isRoomLocked($roomStatus)) {
        return [false, 'Pertandingan telah selesai atau room sudah ditutup.'];
    }
    if ($slotId <= 0) {
        return [false, 'Slot tujuan tidak valid.'];
    }

    $stmtMine = mysqli_prepare($conn, "SELECT id FROM room_slots WHERE room_id = ? AND player_id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmtMine, "ii", $roomId, $uid);
    mysqli_stmt_execute($stmtMine);
    $resMine = mysqli_stmt_get_result($stmtMine);
    $mySlot = mysqli_fetch_assoc($resMine);
    mysqli_stmt_close($stmtMine);

    if (!$mySlot) {
        return [false, 'Kamu belum terdaftar di room ini. Gunakan tombol Ambil Slot.'];
    }

    $stmtTarget = mysqli_prepare($conn, "SELECT id, role_needed, team_side FROM room_slots WHERE id = ? AND room_id = ? AND player_id IS NULL LIMIT 1 FOR UPDATE");
    mysqli_stmt_bind_param($stmtTarget, "ii", $slotId, $roomId);
    mysqli_stmt_execute($stmtTarget);
    $resTarget = mysqli_stmt_get_result($stmtTarget);
    $targetSlot = mysqli_fetch_assoc($resTarget);
    mysqli_stmt_close($stmtTarget);

    if (!$targetSlot) {
        return [false, 'Slot tujuan sudah tidak tersedia.'];
    }

    $stmtClearOld = mysqli_prepare($conn, "UPDATE room_slots SET player_id = NULL, joined_at = NULL WHERE room_id = ? AND player_id = ?");
    mysqli_stmt_bind_param($stmtClearOld, "ii", $roomId, $uid);
    mysqli_stmt_execute($stmtClearOld);
    mysqli_stmt_close($stmtClearOld);

    $stmtFillNew = mysqli_prepare($conn, "UPDATE room_slots SET player_id = ?, joined_at = NOW() WHERE id = ? AND room_id = ? AND player_id IS NULL");
    mysqli_stmt_bind_param($stmtFillNew, "iii", $uid, $slotId, $roomId);
    mysqli_stmt_execute($stmtFillNew);
    $affectedNew = (int)mysqli_stmt_affected_rows($stmtFillNew);
    mysqli_stmt_close($stmtFillNew);

    if ($affectedNew < 1) {
        return [false, 'Gagal memindahkan slot, silakan coba lagi.'];
    }

    syncRoomStatus($conn, $roomId);
    return [true, 'Berhasil pindah ke role ' . $targetSlot['role_needed'] . ' (' . $targetSlot['team_side'] . ').'];
}

function doLeaveSlot(mysqli $conn, int $roomId, int $slotId, int $uid, int $hostId, string $roomStatus): array {
    if ($uid === $hostId) {
        return [false, 'Host utama tidak dapat keluar dari room sendiri.'];
    }
    if (isRoomLocked($roomStatus)) {
        return [false, 'Pertandingan telah selesai atau room sudah ditutup, roster tidak dapat diubah lagi.'];
    }

    $stmtLeave = mysqli_prepare(
        $conn,
        "UPDATE room_slots SET player_id = NULL, joined_at = NULL WHERE id = ? AND room_id = ? AND player_id = ?"
    );
    mysqli_stmt_bind_param($stmtLeave, "iii", $slotId, $roomId, $uid);
    mysqli_stmt_execute($stmtLeave);
    $affected = (int)mysqli_stmt_affected_rows($stmtLeave);
    mysqli_stmt_close($stmtLeave);

    if ($affected < 1) {
        return [false, 'Slot tidak ditemukan atau bukan milikmu.'];
    }

    syncRoomStatus($conn, $roomId);
    return [true, 'Slot role berhasil dilepas.'];
}

function doKickSlot(mysqli $conn, int $roomId, int $slotId, int $hostId, bool $isHostOrAdmin, string $roomStatus): array {
    if (!$isHostOrAdmin) {
        return [false, 'Akses ditolak.'];
    }
    if (isRoomLocked($roomStatus)) {
        return [false, 'Pertandingan telah selesai atau room sudah ditutup, roster tidak dapat diubah lagi.'];
    }

    $stmtKick = mysqli_prepare(
        $conn,
        "UPDATE room_slots SET player_id = NULL, joined_at = NULL WHERE id = ? AND room_id = ? AND player_id IS NOT NULL AND player_id <> ?"
    );
    mysqli_stmt_bind_param($stmtKick, "iii", $slotId, $roomId, $hostId);
    mysqli_stmt_execute($stmtKick);
    $affected = (int)mysqli_stmt_affected_rows($stmtKick);
    mysqli_stmt_close($stmtKick);

    if ($affected < 1) {
        return [false, 'Slot sudah kosong atau ditempati Host sehingga tidak dapat dikosongkan.'];
    }

    syncRoomStatus($conn, $roomId);
    return [true, 'Slot berhasil dikosongkan.'];
}

function doPostComment(mysqli $conn, int $roomId, int $uid, string $message): array {
    if ($message === '') {
        return [false, ''];
    }
    if (textLength($message) > FIELD_MAX['comment']) {
        return [false, 'Pesan koordinasi maksimal ' . FIELD_MAX['comment'] . ' karakter.'];
    }

    $stmtCom = mysqli_prepare(
        $conn,
        "INSERT INTO room_comments (room_id, user_id, message) VALUES (?, ?, ?)"
    );
    mysqli_stmt_bind_param($stmtCom, "iis", $roomId, $uid, $message);
    mysqli_stmt_execute($stmtCom);
    mysqli_stmt_close($stmtCom);

    return [true, ''];
}

function doDeleteRoom(mysqli $conn, int $roomId, bool $isHostOrAdmin): array {
    if (!$isHostOrAdmin) {
        return [false, 'Akses ditolak.'];
    }

    $stmtDel = mysqli_prepare($conn, "DELETE FROM rooms WHERE id = ?");
    mysqli_stmt_bind_param($stmtDel, "i", $roomId);
    mysqli_stmt_execute($stmtDel);
    mysqli_stmt_close($stmtDel);

    return [true, 'Room berhasil dihapus.'];
}

$commit = false;
$flashType = 'error';
$flashMessage = 'Terjadi kesalahan saat memproses permintaan. Silakan coba lagi.';
$redirectUrl = $backUrl;

mysqli_begin_transaction($conn);
try {

    $stmtRoom = mysqli_prepare($conn, "SELECT id, host_id, status FROM rooms WHERE id = ? LIMIT 1 FOR UPDATE");
    mysqli_stmt_bind_param($stmtRoom, "i", $roomId);
    mysqli_stmt_execute($stmtRoom);
    $resRoom = mysqli_stmt_get_result($stmtRoom);
    $room = mysqli_fetch_assoc($resRoom);
    mysqli_stmt_close($stmtRoom);

    if (!$room) {
        $flashMessage = 'Room tidak ditemukan.';
        $redirectUrl = 'index.php';
    } else {
        $hostId = (int)$room['host_id'];
        $roomStatus = (string)$room['status'];
        $isHostOrAdmin = ($uid === $hostId) || isAdmin();

        switch ($action) {
            case 'claim_slot':
                [$ok, $message] = doClaimSlot($conn, $roomId, $slotId, $uid, $roomStatus);
                break;
            case 'switch_slot':
                [$ok, $message] = doSwitchSlot($conn, $roomId, $slotId, $uid, $roomStatus);
                break;
            case 'leave_slot':
                [$ok, $message] = doLeaveSlot($conn, $roomId, $slotId, $uid, $hostId, $roomStatus);
                break;
            case 'kick_slot':
                [$ok, $message] = doKickSlot($conn, $roomId, $slotId, $hostId, $isHostOrAdmin, $roomStatus);
                break;
            case 'post_comment':
                [$ok, $message] = doPostComment($conn, $roomId, $uid, inputString($_POST, 'message'));
                break;
            default:
                [$ok, $message] = doDeleteRoom($conn, $roomId, $isHostOrAdmin);
                if ($ok) {
                    $redirectUrl = 'index.php';
                }
                break;
        }

        $commit = $ok;
        $flashType = $ok ? 'success' : 'error';
        $flashMessage = $message;
    }

    if ($commit) {
        mysqli_commit($conn);
    } else {
        mysqli_rollback($conn);
    }
} catch (Throwable $e) {
    mysqli_rollback($conn);
    error_log('[ArenaHub] slot_action gagal (' . $action . '): ' . $e->getMessage());
    $flashType = 'error';
    $flashMessage = 'Terjadi kesalahan saat memproses permintaan. Silakan coba lagi.';
    $redirectUrl = $backUrl;
}

if ($flashMessage !== '') {
    setFlash($flashType, $flashMessage);
}
header('Location: ' . $redirectUrl);
exit;

?>