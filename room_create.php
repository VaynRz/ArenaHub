<?php

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/room_helper.php';
requireLogin();

$currentUser = getCurrentUser($conn);
$error = '';

$roomType = isAdmin() ? ROOM_TYPE_TURNAMEN : ROOM_TYPE_MABAR;
$isTournament = $roomType === ROOM_TYPE_TURNAMEN;

$categories = [];
$resCat = mysqli_query($conn, "SELECT id, name, category_type, default_roles FROM categories ORDER BY id ASC");
if ($resCat) {
    while ($row = mysqli_fetch_assoc($resCat)) {
        $categories[] = $row;
    }
}
$validCategoryIds = array_map(static fn(array $cat): int => (int)$cat['id'], $categories);

$title = '';
$categoryId = isset($categories[0]['id']) ? (int)$categories[0]['id'] : 0;
$matchDatetime = date('d/m/Y H:i', strtotime('+1 day 19:00'));
$locationServer = '';
$formSlots = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = inputString($_POST, 'title');
    $categoryId = inputInt($_POST, 'category_id');
    $matchDatetimeInput = inputString($_POST, 'match_datetime');
    $locationServer = inputString($_POST, 'location_server');
    $hostSlotKey = inputString($_POST, 'host_slot_index');

    $slotRoles = isset($_POST['slot_roles']) && is_array($_POST['slot_roles']) ? $_POST['slot_roles'] : [];
    $slotTeams = isset($_POST['slot_teams']) && is_array($_POST['slot_teams']) ? $_POST['slot_teams'] : [];

    $cleanSlots = [];
    $roleTooLong = false;
    foreach (array_keys($slotRoles) as $idx) {
        $rName = trim((string)preg_replace('/\s+/u', ' ', inputString($slotRoles, (string)$idx)));
        if ($rName === '') {
            continue;
        }
        if (textLength($rName) > FIELD_MAX['role']) {
            $roleTooLong = true;
        }
        $cleanSlots[] = [
            'role_needed' => $rName,
            'team_side'   => ($isTournament && inputString($slotTeams, (string)$idx) === 'Tim B') ? 'Tim B' : 'Tim A',
            'is_host'     => (!$isTournament && (string)$idx === $hostSlotKey)
        ];
    }

    $formSlots = array_map(static fn(array $slot): array => [
        'role' => $slot['role_needed'],
        'team' => $slot['team_side'],
        'host' => $slot['is_host']
    ], $cleanSlots);

    $formattedDatetime = parseMatchDatetime($matchDatetimeInput);
    if ($formattedDatetime !== null) {
        $matchDatetime = date('d/m/Y H:i', strtotime($formattedDatetime));
    } else {
        $matchDatetime = $matchDatetimeInput;
    }
    $hostSlotCount = count(array_filter($cleanSlots, static fn(array $slot): bool => $slot['is_host']));
    $teamACount = count(array_filter($cleanSlots, static fn(array $slot): bool => $slot['team_side'] === 'Tim A'));
    $teamBCount = count($cleanSlots) - $teamACount;

    if (!verifyCsrfToken()) {
        $error = 'Sesi formulir sudah kedaluwarsa. Silakan muat ulang halaman lalu publikasikan kembali.';
    } elseif (!checkActionRateLimit($conn, 'room_create', 6, 600)) {
        $error = 'Terlalu banyak room dibuat dalam waktu singkat. Tunggu beberapa menit lalu coba lagi.';
    } elseif ($title === '' || $matchDatetimeInput === '' || $locationServer === '') {
        $error = 'Judul room, jadwal tanding, dan server / lobby wajib diisi.';
    } elseif (textLength($title) > FIELD_MAX['room_title']) {
        $error = 'Judul room maksimal ' . FIELD_MAX['room_title'] . ' karakter.';
    } elseif (textLength($locationServer) > FIELD_MAX['room_location']) {
        $error = 'Server / lobby maksimal ' . FIELD_MAX['room_location'] . ' karakter.';
    } elseif (!in_array($categoryId, $validCategoryIds, true)) {
        $error = 'Game esports yang dipilih tidak valid.';
    } elseif ($formattedDatetime === null) {
        $error = 'Format waktu tanding tidak valid.';
    } elseif (count($cleanSlots) < MIN_ROOM_SLOTS) {
        $error = 'Minimal harus ada ' . MIN_ROOM_SLOTS . ' slot role di dalam room.';
    } elseif (count($cleanSlots) > MAX_ROOM_SLOTS) {
        $error = 'Maksimal ' . MAX_ROOM_SLOTS . ' slot role di dalam room.';
    } elseif ($roleTooLong) {
        $error = 'Nama role maksimal ' . FIELD_MAX['role'] . ' karakter.';
    } elseif (!$isTournament && $hostSlotCount !== 1) {
        $error = 'Tandai tepat 1 slot yang kamu tempati sebagai Host.';
    } elseif ($isTournament && ($teamACount < 1 || $teamBCount < 1)) {
        $error = 'Turnamen membutuhkan minimal 1 slot di Tim A dan 1 slot di Tim B.';
    } else {
        $maxSlots = count($cleanSlots);
        $hostId = (int)$currentUser['id'];
        $initialStatus = 'open';
        $defaultFee = '-';
        $newRoomId = 0;

        mysqli_begin_transaction($conn);
        try {
            $stmtRoom = mysqli_prepare(
                $conn,
                "INSERT INTO rooms (host_id, category_id, room_type, title, match_datetime, location_server, fee_notes, max_slots, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            mysqli_stmt_bind_param(
                $stmtRoom,
                "iisssssis",
                $hostId,
                $categoryId,
                $roomType,
                $title,
                $formattedDatetime,
                $locationServer,
                $defaultFee,
                $maxSlots,
                $initialStatus
            );
            mysqli_stmt_execute($stmtRoom);
            $newRoomId = (int)mysqli_insert_id($conn);
            mysqli_stmt_close($stmtRoom);

            $roleNeeded = '';
            $teamSide = '';
            $stmtHostSlot = mysqli_prepare(
                $conn,
                "INSERT INTO room_slots (room_id, player_id, role_needed, team_side, joined_at) VALUES (?, ?, ?, ?, NOW())"
            );
            mysqli_stmt_bind_param($stmtHostSlot, "iiss", $newRoomId, $hostId, $roleNeeded, $teamSide);
            $stmtOpenSlot = mysqli_prepare(
                $conn,
                "INSERT INTO room_slots (room_id, player_id, role_needed, team_side, joined_at) VALUES (?, NULL, ?, ?, NULL)"
            );
            mysqli_stmt_bind_param($stmtOpenSlot, "iss", $newRoomId, $roleNeeded, $teamSide);

            foreach ($cleanSlots as $slot) {
                $roleNeeded = $slot['role_needed'];
                $teamSide = $slot['team_side'];
                mysqli_stmt_execute($slot['is_host'] ? $stmtHostSlot : $stmtOpenSlot);
            }
            mysqli_stmt_close($stmtHostSlot);
            mysqli_stmt_close($stmtOpenSlot);

            syncRoomStatus($conn, $newRoomId);
            mysqli_commit($conn);
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            error_log('[ArenaHub] room_create gagal: ' . $e->getMessage());
            $newRoomId = 0;
            $error = 'Gagal membuat room. Silakan periksa kembali input kamu.';
        }

        if ($newRoomId > 0) {
            setFlash('success', $isTournament ? 'Turnamen berhasil dipublikasikan.' : 'Room mabar berhasil dipublikasikan.');
            header('Location: room_detail.php?id=' . $newRoomId);
            exit;
        }
    }
}

$pageTitle = $isTournament ? 'Buat Turnamen Baru' : 'Buat Room Mabar';
require_once __DIR__ . '/header.php';
?>

<link rel="stylesheet" href="room_create.css?v=<?= (int)@filemtime(__DIR__ . '/room_create.css') ?>">

<div class="room-create-page">
    <div class="room-create-header">
        <div>
            <h1 class="room-create-header__title"><?= $isTournament ? 'Buat Turnamen' : 'Buat Room Mabar' ?></h1>
        </div>
        <a href="index.php" class="room-create-header__back">
            <i class="fa-solid fa-arrow-left room-create-header__back-icon"></i>Kembali
        </a>
    </div>

    <?php if ($error !== ''): ?>
        <div class="room-create-error">
            <i class="fa-solid fa-circle-exclamation room-create-error__icon"></i>
            <span><?= e($error) ?></span>
        </div>
    <?php endif; ?>

    <?php if (count($categories) === 0): ?>
        <div class="room-create-empty">
            Belum ada game esports yang tersedia. Minta Administrator menambahkannya terlebih dahulu.
        </div>
    <?php else: ?>
    <form method="POST" action="room_create.php" class="room-create-form">
        <?= csrfField() ?>

        <div>
            <label for="title" class="room-create-form__label">Judul Room</label>
            <input
                type="text"
                id="title"
                name="title"
                value="<?= e($title) ?>"
                required
                maxlength="<?= (int)FIELD_MAX['room_title'] ?>"
                placeholder="Contoh: Scrim Valorant BO3 / Push Rank Mythic MLBB"
                class="room-create-form__control"
            >
        </div>

        <div class="room-create-form__row">
            <div>
                <label for="category_id" class="room-create-form__label">Game Esports</label>
                <select
                    id="category_id"
                    name="category_id"
                    onchange="applyCategoryPreset()"
                    class="room-create-form__control"
                >
                    <?php foreach ($categories as $cat): ?>
                        <option
                            value="<?= (int)$cat['id'] ?>"
                            data-roles="<?= e($cat['default_roles']) ?>"
                            <?= $categoryId === (int)$cat['id'] ? 'selected' : '' ?>
                        >
                            <?= e($cat['name']) ?> (<?= e($cat['category_type']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="room-create-form__field--datetime">
                <label for="match_datetime" class="room-create-form__label">Waktu Tanding</label>
                <input
                    type="text"
                    id="match_datetime"
                    name="match_datetime"
                    data-ah-datetime
                    value="<?= e($matchDatetime) ?>"
                    required
                    class="room-create-form__control"
                >
            </div>

            <div class="room-create-form__field--location">
                <label for="location_server" class="room-create-form__label">Server / Lobby Discord</label>
                <input
                    type="text"
                    id="location_server"
                    name="location_server"
                    value="<?= e($locationServer) ?>"
                    required
                    maxlength="<?= (int)FIELD_MAX['room_location'] ?>"
                    placeholder="Discord ArenaHub #1 / Server Singapore"
                    class="room-create-form__control"
                >
            </div>
        </div>

        <div class="room-create-slots">
            <div class="room-create-slots__header">
                <div>
                    <h2 class="room-create-slots__title">Susunan Slot Role</h2>
                    <p class="room-create-slots__hint"><?= $isTournament ? 'Susun slot Tim A dan Tim B. Administrator sebagai penyelenggara tidak mengisi slot' : 'Tandai 1 slot yang kamu tempati sebagai Host. Semua slot berada di satu tim' ?> (<?= (int)MIN_ROOM_SLOTS ?>-<?= (int)MAX_ROOM_SLOTS ?> slot)</p>
                </div>
                <div class="room-create-slots__tools">
                    <button
                        type="button"
                        onclick="applyFlexSlots()"
                        class="room-create-slots__preset-button room-create-slots__preset-button--flex"
                        title="Ubah semua slot menjadi bebas tanpa terikat role"
                    >
                        <i class="fa-solid fa-shuffle room-create-slots__add-icon"></i>Isi Bebas (Flex)
                    </button>
                    <button
                        type="button"
                        onclick="applyCategoryPreset()"
                        class="room-create-slots__preset-button"
                        title="Isi otomatis sesuai komposisi role game yang dipilih"
                    >
                        <i class="fa-solid fa-wand-magic-sparkles room-create-slots__add-icon"></i>Preset Game
                    </button>
                    <button
                        type="button"
                        onclick="addSlotRow('Flex', 'Tim A', false)"
                        class="room-create-slots__add-button"
                    >
                        <i class="fa-solid fa-plus room-create-slots__add-icon"></i>Tambah Slot
                    </button>
                </div>
            </div>

            <div id="slots-container" class="room-create-slots__list"></div>
        </div>

        <div class="room-create-actions">
            <a href="index.php" class="room-create-button room-create-button--secondary">
                Batal
            </a>
            <button
                type="submit"
                class="room-create-button room-create-button--primary"
            >
                <i class="fa-solid fa-check"></i>
                <span><?= $isTournament ? 'Publikasikan Turnamen' : 'Publikasikan Room' ?></span>
            </button>
        </div>
    </form>

    <script>
    const ROLE_MAX_LENGTH = <?= (int)FIELD_MAX['role'] ?>;
    const IS_TOURNAMENT = <?= $isTournament ? 'true' : 'false' ?>;
    const INITIAL_SLOTS = <?= json_encode($formSlots, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
    let slotCounter = 0;

    function addSlotRow(roleName, teamSide, isHostChecked) {
        const container = document.getElementById('slots-container');
        const idx = slotCounter++;

        const teamCell = IS_TOURNAMENT ? `
            <div class="room-create-slot__team-cell">
                <select
                    name="slot_teams[${idx}]"
                    class="room-create-slot__select"
                >
                    <option value="Tim A">Tim A</option>
                    <option value="Tim B">Tim B</option>
                </select>
            </div>` : `<input type="hidden" name="slot_teams[${idx}]" value="Tim A">`;

        const hostCell = IS_TOURNAMENT ? '' : `
            <div class="room-create-slot__host-cell">
                <input
                    type="radio"
                    name="host_slot_index"
                    value="${idx}"
                    id="host_slot_${idx}"
                    class="room-create-slot__radio"
                >
                <label for="host_slot_${idx}" class="room-create-slot__host-label">Host</label>
            </div>`;

        const row = document.createElement('div');
        row.className = 'room-create-slot ' + (IS_TOURNAMENT ? 'room-create-slot--turnamen' : 'room-create-slot--mabar');
        row.innerHTML = `
            <div class="room-create-slot__role-cell">
                <input
                    type="text"
                    name="slot_roles[${idx}]"
                    required
                    maxlength="${ROLE_MAX_LENGTH}"
                    placeholder="Nama Role (contoh: Jungler / Duelist / Roamer)"
                    class="room-create-slot__input"
                >
            </div>
            ${teamCell}
            ${hostCell}
            <div class="room-create-slot__delete-cell">
                <button
                    type="button"
                    onclick="removeSlotRow(this)"
                    class="room-create-slot__delete-button"
                    title="Hapus Slot"
                >
                    <i class="fa-solid fa-trash-can"></i>
                </button>
            </div>
        `;

        row.querySelector('input[type="text"]').value = roleName;
        if (IS_TOURNAMENT) {
            row.querySelector('select').value = teamSide === 'Tim B' ? 'Tim B' : 'Tim A';
        } else {
            row.querySelector('input[type="radio"]').checked = Boolean(isHostChecked);
        }
        container.appendChild(row);
    }

    function ensureHostSelected() {
        const radios = document.querySelectorAll('#slots-container input[type="radio"]');
        if (radios.length > 0 && !Array.from(radios).some(radio => radio.checked)) {
            radios[0].checked = true;
        }
    }

    function removeSlotRow(button) {
        const row = button.closest('.room-create-slot');
        if (row) {
            row.remove();
        }
        ensureHostSelected();
    }

    function applyFlexSlots() {
        const inputs = document.querySelectorAll('#slots-container input[type="text"]');
        if (inputs.length === 0) {
            applyCategoryPreset();
            document.querySelectorAll('#slots-container input[type="text"]').forEach(inp => { inp.value = 'Flex'; });
            return;
        }
        inputs.forEach(inp => { inp.value = 'Flex'; });
    }

    function applyCategoryPreset() {
        const select = document.getElementById('category_id');
        const selectedOption = select.options[select.selectedIndex];
        const rolesStr = selectedOption.getAttribute('data-roles') || 'Pemain 1, Pemain 2, Pemain 3, Pemain 4';
        const roles = rolesStr.split(',').map(s => s.trim()).filter(Boolean);

        const container = document.getElementById('slots-container');
        container.innerHTML = '';
        slotCounter = 0;

        if (IS_TOURNAMENT) {

            roles.forEach(role => addSlotRow(role, 'Tim A', false));
            roles.forEach(role => addSlotRow(role, 'Tim B', false));
        } else {

            roles.forEach((role, i) => addSlotRow(role, 'Tim A', i === 0));
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        if (Array.isArray(INITIAL_SLOTS) && INITIAL_SLOTS.length > 0) {
            INITIAL_SLOTS.forEach(slot => addSlotRow(slot.role, slot.team, slot.host));
            ensureHostSelected();
        } else {
            applyCategoryPreset();
        }
    });
    </script>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/footer.php'; ?>