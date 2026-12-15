<?php

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/room_helper.php';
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

$validActions = ['claim_slot', 'switch_slot', 'leave_slot', 'kick_slot', 'post_comment', 'cancel_room', 'delete_room'];
if (!in_array($action, $validActions, true)) {
    header('Location: ' . $backUrl);
    exit;
}

function doClaimSlot(mysqli $conn, int $roomId, int $slotId, int $uid, string $roomStatus, bool $isExpired = false): array {
    if ($roomStatus !== 'open') {
        return [false, 'Room ini sudah penuh atau telah selesai.'];
    }
    if ($isExpired) {
        return [false, 'Jadwal room ini sudah lewat lebih dari 2 jam sehingga slot tidak dapat diambil lagi.'];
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

function doSwitchSlot(mysqli $conn, int $roomId, int $slotId, int $uid, string $roomStatus, string $roomType = ROOM_TYPE_TURNAMEN, bool $isExpired = false): array {
    if (isRoomLocked($roomStatus)) {
        return [false, 'Pertandingan telah selesai atau room sudah ditutup.'];
    }
    if ($isExpired) {
        return [false, 'Jadwal room ini sudah lewat lebih dari 2 jam sehingga slot tidak dapat dipindah lagi.'];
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
    $teamNote = $roomType === ROOM_TYPE_TURNAMEN ? ' (' . $targetSlot['team_side'] . ')' : '';
    return [true, 'Berhasil pindah ke role ' . $targetSlot['role_needed'] . $teamNote . '.'];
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

function doCancelRoom(mysqli $conn, int $roomId, bool $isHostOrAdmin, string $roomStatus): array {
    if (!$isHostOrAdmin) {
        return [false, 'Akses ditolak.'];
    }
    if (isRoomLocked($roomStatus)) {
        return [false, 'Room yang sudah selesai atau dibatalkan tidak dapat diubah lagi.'];
    }

    $stmtCan = mysqli_prepare($conn, "UPDATE rooms SET status = 'cancelled' WHERE id = ?");
    mysqli_stmt_bind_param($stmtCan, "i", $roomId);
    mysqli_stmt_execute($stmtCan);
    mysqli_stmt_close($stmtCan);

    return [true, 'Room berhasil dibatalkan.'];
}

function doDeleteRoom(mysqli $conn, int $roomId, bool $isHostOrAdmin, string $roomStatus, array &$filesToUnlink): array {
    if (!$isHostOrAdmin) {
        return [false, 'Akses ditolak.'];
    }
    if ($roomStatus === 'finished') {
        return [false, 'Room yang sudah selesai tidak dapat dihapus agar riwayat skor dan MMR tetap konsisten.'];
    }

    $stmtEv = mysqli_prepare($conn, "SELECT path FROM match_evidence WHERE room_id = ? AND kind = 'image' AND path <> ''");
    mysqli_stmt_bind_param($stmtEv, "i", $roomId);
    mysqli_stmt_execute($stmtEv);
    $resEv = mysqli_stmt_get_result($stmtEv);
    while ($evRow = mysqli_fetch_assoc($resEv)) {
        $relPath = ltrim((string)$evRow['path'], '/\\');
        if (str_starts_with($relPath, 'uploads/evidence/')) {
            $filesToUnlink[] = __DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relPath);
        }
    }
    mysqli_stmt_close($stmtEv);

    $stmtDel = mysqli_prepare($conn, "DELETE FROM rooms WHERE id = ?");
    mysqli_stmt_bind_param($stmtDel, "i", $roomId);
    mysqli_stmt_execute($stmtDel);
    mysqli_stmt_close($stmtDel);

    return [true, 'Room berhasil dihapus permanen.'];
}

$commit = false;
$filesToUnlink = [];
$flashType = 'error';
$flashMessage = 'Terjadi kesalahan saat memproses permintaan. Silakan coba lagi.';
$redirectUrl = $backUrl;

mysqli_begin_transaction($conn);
try {
    $stmtRoom = mysqli_prepare($conn, "SELECT id, host_id, status, room_type, title, match_datetime FROM rooms WHERE id = ? LIMIT 1 FOR UPDATE");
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
        $roomType = (string)$room['room_type'];
        $isHostOrAdmin = ($uid === $hostId) || isAdmin();

        $adminObserver = isAdmin() && $roomType === ROOM_TYPE_TURNAMEN;

        if ($adminObserver && in_array($action, ['claim_slot', 'switch_slot'], true)) {
            $ok = false;
            $message = 'Administrator adalah penyelenggara turnamen dan tidak dapat mengambil slot pemain.';
        } else {
            $matchTs = strtotime((string)$room['match_datetime']);
            $isExpired = ($matchTs !== false) && ($matchTs < (time() - 7200));
            switch ($action) {
                case 'claim_slot':
                    [$ok, $message] = doClaimSlot($conn, $roomId, $slotId, $uid, $roomStatus, $isExpired);
                    break;
                case 'switch_slot':
                    [$ok, $message] = doSwitchSlot($conn, $roomId, $slotId, $uid, $roomStatus, $roomType, $isExpired);
                    break;
                case 'leave_slot':
                    [$ok, $message] = doLeaveSlot($conn, $roomId, $slotId, $uid, $hostId, $roomStatus);
                    break;
                case 'kick_slot':
                    $kickedId = 0;
                    $stmtK = mysqli_prepare($conn, "SELECT player_id FROM room_slots WHERE id = ? AND room_id = ? LIMIT 1");
                    mysqli_stmt_bind_param($stmtK, 'ii', $slotId, $roomId);
                    mysqli_stmt_execute($stmtK);
                    $rowK = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtK));
                    mysqli_stmt_close($stmtK);
                    if ($rowK && $rowK['player_id'] !== null) { $kickedId = (int)$rowK['player_id']; }
                    [$ok, $message] = doKickSlot($conn, $roomId, $slotId, $hostId, $isHostOrAdmin, $roomStatus);
                    break;
                case 'post_comment':
                    if (!checkActionRateLimit($conn, 'post_comment', 15, 60)) {
                        [$ok, $message] = [false, 'Terlalu cepat mengirim pesan. Tunggu sebentar lalu coba lagi.'];
                    } else {
                        [$ok, $message] = doPostComment($conn, $roomId, $uid, inputString($_POST, 'message'));
                    }
                    break;
                case 'cancel_room':
                    $cancelRecipients = $isHostOrAdmin ? getRoomParticipantIds($conn, $roomId, true) : [];
                    [$ok, $message] = doCancelRoom($conn, $roomId, $isHostOrAdmin, $roomStatus);
                    if ($ok) {
                        notifyUsers($conn, $cancelRecipients, 'room_deleted', 'Room dibatalkan', '"' . truncateText((string)$room['title'], 60) . '" telah dibatalkan oleh ' . ($uid === $hostId ? 'host' : 'admin') . '.', $backUrl, false, $uid);
                    }
                    break;
                default:
                    $deleteRecipients = $isHostOrAdmin ? getRoomParticipantIds($conn, $roomId, true) : [];
                    [$ok, $message] = doDeleteRoom($conn, $roomId, $isHostOrAdmin, $roomStatus, $filesToUnlink);
                    if ($ok) {
                        $redirectUrl = 'index.php';
                        notifyUsers($conn, $deleteRecipients, 'room_deleted', 'Room dihapus', '"' . truncateText((string)$room['title'], 60) . '" telah dihapus oleh ' . ($uid === $hostId ? 'host' : 'admin') . '.', 'index.php', false, $uid);
                    }
                    break;
            }
        }

        if ($ok) {
            $actor = (string)($currentUser['name'] ?? 'Seseorang');
            $rTitle = truncateText((string)$room['title'], 60);
            $link = 'room_detail.php?id=' . $roomId;
            $newStatus = $roomStatus;
            if (in_array($action, ['claim_slot', 'switch_slot', 'leave_slot', 'kick_slot'], true)) {
                $stSt = mysqli_prepare($conn, "SELECT status FROM rooms WHERE id = ? LIMIT 1");
                mysqli_stmt_bind_param($stSt, 'i', $roomId);
                mysqli_stmt_execute($stSt);
                $rowSt = mysqli_fetch_assoc(mysqli_stmt_get_result($stSt));
                mysqli_stmt_close($stSt);
                $newStatus = (string)($rowSt['status'] ?? $roomStatus);
            }
            switch ($action) {
                case 'claim_slot':
                    if ($uid !== $hostId) {
                        notify($conn, $hostId, 'slot_join', $actor . ' bergabung', 'Mengambil slot di "' . $rTitle . '".', $link);
                    }
                    break;
                case 'leave_slot':
                    notify($conn, $hostId, 'slot_leave', $actor . ' keluar dari slot', 'Slot di "' . $rTitle . '" kembali kosong.', $link);
                    break;
                case 'kick_slot':
                    if ($kickedId > 0 && $kickedId !== $uid) {
                        notify($conn, $kickedId, 'slot_kick', 'Slotmu dikosongkan', 'Host mengosongkan slotmu di "' . $rTitle . '".', $link);
                    }
                    break;
                case 'post_comment':
                    $cText = truncateText(inputString($_POST, 'message'), 90);
                    notifyUsers($conn, getRoomParticipantIds($conn, $roomId, true), 'comment', 'Pesan baru di ' . $rTitle, $actor . ': ' . $cText, $link, true, $uid);
                    break;
            }
            if ($newStatus === 'full' && $roomStatus !== 'full') {
                notifyUsers($conn, getRoomParticipantIds($conn, $roomId, true), 'room_full', 'Roster penuh', '"' . $rTitle . '" sudah penuh. Siap bertanding!', $link, false, 0);
            }
        }

        $commit = $ok;
        $flashType = $ok ? 'success' : 'error';
        $flashMessage = $message;
    }

    if ($commit) {
        mysqli_commit($conn);
        $baseEvDir = realpath(evidenceBaseDir());
        if ($baseEvDir !== false) {
            foreach ($filesToUnlink as $filePath) {
                $realFile = realpath($filePath);
                if ($realFile !== false && str_starts_with($realFile, $baseEvDir) && is_file($realFile)) {
                    @unlink($realFile);
                }
            }
        }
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

if (wantsJson()) {
    jsonResponse([
        'ok' => $flashType === 'success',
        'message' => $flashMessage,
        'redirect' => $redirectUrl !== $backUrl ? $redirectUrl : null,
    ], $flashType === 'success' ? 200 : 422);
}

if ($flashMessage !== '') {
    setFlash($flashType, $flashMessage);
}
header('Location: ' . $redirectUrl);
exit;