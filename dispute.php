<?php

declare(strict_types=1);

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/room_helper.php';
requireLogin();

$currentUser = getCurrentUser($conn);
$uid = (int)$currentUser['id'];
$roomId = isset($_GET['room_id']) ? inputInt($_GET, 'room_id') : inputInt($_POST, 'room_id');

$stmt = mysqli_prepare($conn, "SELECT r.*, c.name AS category_name FROM rooms r INNER JOIN categories c ON c.id = r.category_id WHERE r.id = ? LIMIT 1");
mysqli_stmt_bind_param($stmt, 'i', $roomId);
mysqli_stmt_execute($stmt);
$room = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$room) {
    setFlash('error', 'Room tidak ditemukan.');
    header('Location: history.php');
    exit;
}

$stmtMr = mysqli_prepare($conn, "SELECT * FROM match_results WHERE room_id = ? LIMIT 1");
mysqli_stmt_bind_param($stmtMr, 'i', $roomId);
mysqli_stmt_execute($stmtMr);
$matchResult = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtMr)) ?: null;
mysqli_stmt_close($stmtMr);

$back = 'room_detail.php?id=' . $roomId;
[$allowed, $reason] = canFileDispute($conn, $room, $uid, $matchResult);
if (!$allowed) {
    setFlash('error', $reason);
    header('Location: ' . $back);
    exit;
}

$error = '';
$formReason = '';
$formDesc = '';
$formLink = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formReason = inputString($_POST, 'reason');
    $formDesc = inputString($_POST, 'description');
    $formLink = inputString($_POST, 'evidence_link');

    if (!verifyCsrfToken()) {
        $error = 'Sesi formulir sudah kedaluwarsa. Muat ulang halaman lalu kirim kembali.';
    } elseif (!checkActionRateLimit($conn, 'dispute', 5, 600)) {
        $error = 'Terlalu banyak pengajuan sengketa dalam waktu singkat. Tunggu beberapa menit lalu coba lagi.';
    } elseif (!isset(DISPUTE_REASONS[$formReason])) {
        $error = 'Pilih alasan dispute yang valid.';
    } elseif (textLength($formDesc) < 20) {
        $error = 'Jelaskan kronologi minimal 20 karakter agar admin dapat menilai.';
    } elseif (textLength($formDesc) > 1000) {
        $error = 'Deskripsi maksimal 1000 karakter.';
    } else {
        $hasFiles = isset($_FILES['evidence_files']['name']) && is_array($_FILES['evidence_files']['name'])
            && count(array_filter($_FILES['evidence_files']['name'], static fn($n) => $n !== '')) > 0;
        if (!$hasFiles && $formLink === '') {
            $error = 'Lampirkan minimal satu bukti (gambar atau tautan).';
        }
    }

    if ($error === '') {
        $now = date('Y-m-d H:i:s');
        $disputeId = 0;
        mysqli_begin_transaction($conn);
        try {

            $stmtLock = mysqli_prepare($conn, "SELECT id FROM match_disputes WHERE room_id = ? AND reporter_id = ? AND status IN ('open','reviewing') FOR UPDATE");
            mysqli_stmt_bind_param($stmtLock, 'ii', $roomId, $uid);
            mysqli_stmt_execute($stmtLock);
            $dup = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtLock));
            mysqli_stmt_close($stmtLock);
            if ($dup) {
                throw new RuntimeException('dup');
            }
            $stmtIns = mysqli_prepare($conn, "INSERT INTO match_disputes (room_id, reporter_id, reason, description, status, created_at, updated_at) VALUES (?, ?, ?, ?, 'open', ?, ?)");
            mysqli_stmt_bind_param($stmtIns, 'iissss', $roomId, $uid, $formReason, $formDesc, $now, $now);
            mysqli_stmt_execute($stmtIns);
            $disputeId = (int)mysqli_insert_id($conn);
            mysqli_stmt_close($stmtIns);
            mysqli_commit($conn);
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            $error = $e->getMessage() === 'dup' ? 'Kamu sudah punya dispute yang sedang diproses untuk pertandingan ini.' : 'Gagal mengirim dispute. Silakan coba lagi.';
            if ($e->getMessage() !== 'dup') {
                error_log('[ArenaHub] dispute gagal: ' . $e->getMessage());
            }
        }

        if ($error === '' && $disputeId > 0) {
            $caption = 'Bukti dispute';
            $up = saveEvidenceUploads($conn, $roomId, $uid, $disputeId, 'evidence_files', $caption);
            $evErr = $up['errors'];
            if ($formLink !== '') {
                $le = saveEvidenceLink($conn, $roomId, $uid, $disputeId, $formLink, $caption);
                if ($le !== null) { $evErr[] = $le; }
            }
            $rTitle = truncateText((string)$room['title'], 60);
            notifyUsers($conn, getAdminIds($conn), 'dispute_new', 'Dispute baru', $currentUser['name'] . ' mengajukan dispute pada "' . $rTitle . '": ' . DISPUTE_REASONS[$formReason] . '.', 'admin_dashboard.php#disputes', false, $uid);
            if ((int)$room['host_id'] !== $uid) {
                notify($conn, (int)$room['host_id'], 'dispute_new', 'Dispute pada room kamu', $currentUser['name'] . ' mengajukan dispute pada "' . $rTitle . '".', $back);
            }
            setFlash('success', 'Dispute terkirim. Admin akan meninjau dan kamu akan diberi notifikasi.' . ($evErr ? ' Catatan bukti: ' . implode(' ', $evErr) : ''));
            header('Location: ' . $back);
            exit;
        }
    }
}

$pageTitle = 'Ajukan Dispute';
require_once __DIR__ . '/header.php';
?>

<div class="ah-page-head">
    <div>
        <h1 class="ah-page-title"><i class="fa-solid fa-flag" aria-hidden="true"></i> Ajukan Dispute</h1>
        <p class="ah-page-sub"><?= e($room['title']) ?> &middot; <?= e($room['category_name']) ?></p>
    </div>
    <a href="<?= e($back) ?>" class="ah-btn ah-btn--ghost ah-btn--sm"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i>Kembali</a>
</div>

<?php if ($error !== ''): ?>
    <div class="ah-notice ah-notice--danger" role="alert" style="margin-bottom:1rem"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i><span><?= e($error) ?></span></div>
<?php endif; ?>

<div class="ah-panel" style="padding:1.5rem;max-width:44rem">
    <div class="ah-notice" style="margin-bottom:1.25rem"><i class="fa-solid fa-circle-info" aria-hidden="true"></i>
        <span>Dispute dapat diajukan peserta hingga <?= (int)DISPUTE_WINDOW_DAYS ?> hari setelah pertandingan selesai. Admin meninjau bukti lalu memberi keputusan. Koreksi skor/MMR dilakukan manual oleh admin bila disetujui.</span>
    </div>

    <form method="POST" action="dispute.php" enctype="multipart/form-data" class="ah-form" novalidate
          data-confirm="Dispute akan dikirim ke admin dan host room." data-confirm-title="Kirim dispute?" data-confirm-label="Ya, kirim">
        <?= csrfField() ?>
        <input type="hidden" name="room_id" value="<?= (int)$roomId ?>">

        <div class="ah-field">
            <label for="d-reason">Alasan</label>
            <select id="d-reason" name="reason" class="ah-select" required style="width:100%">
                <option value="">Pilih alasan...</option>
                <?php foreach (DISPUTE_REASONS as $k => $lab): ?>
                    <option value="<?= e($k) ?>" <?= $formReason === $k ? 'selected' : '' ?>><?= e($lab) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="ah-field">
            <label for="d-desc">Kronologi <span class="ah-counter" id="d-counter" aria-live="polite"></span></label>
            <textarea id="d-desc" name="description" class="ah-textarea" maxlength="1000" required data-counter="#d-counter" placeholder="Jelaskan apa yang terjadi, di ronde/menit berapa, dan hasil yang seharusnya."><?= e($formDesc) ?></textarea>
        </div>

        <div class="ah-field">
            <span class="ah-label" id="d-files-label">Bukti gambar <span style="color:var(--ah-text-faint)">(maks. <?= (int)EVIDENCE_MAX_FILES ?>, <?= (int)(EVIDENCE_MAX_BYTES / 1048576) ?> MB per file)</span></span>
            <label class="ah-dropzone" for="d-files">
                <i class="fa-solid fa-cloud-arrow-up" aria-hidden="true"></i>
                <span>Seret gambar ke sini atau klik untuk memilih</span>
                <span style="color:var(--ah-text-faint)">JPG, PNG, atau WebP</span>
                <input type="file" id="d-files" name="evidence_files[]" multiple accept="image/jpeg,image/png,image/webp" data-preview="#d-previews" data-max-files="<?= (int)EVIDENCE_MAX_FILES ?>" data-max-bytes="<?= (int)EVIDENCE_MAX_BYTES ?>" aria-labelledby="d-files-label">
            </label>
            <div class="ah-previews" id="d-previews" aria-live="polite"></div>
        </div>

        <div class="ah-field">
            <label for="d-link">Tautan bukti <span style="color:var(--ah-text-faint)">(opsional: YouTube, Drive, dll)</span></label>
            <input type="url" id="d-link" name="evidence_link" class="ah-input" inputmode="url" autocomplete="off" maxlength="255" placeholder="https://..." value="<?= e($formLink) ?>">
        </div>

        <div style="display:flex;gap:.5rem;justify-content:flex-end">
            <a href="<?= e($back) ?>" class="ah-btn ah-btn--ghost">Batal</a>
            <button type="submit" class="ah-btn ah-btn--primary"><i class="fa-solid fa-paper-plane" aria-hidden="true"></i>Kirim Dispute</button>
        </div>
    </form>
</div>

<?php require_once __DIR__ . '/footer.php'; ?>