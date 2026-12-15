<?php

declare(strict_types=1);

const REMINDER_THROTTLE_SECONDS = 60;
const DISPUTE_WINDOW_DAYS       = 3;
const EVIDENCE_MAX_BYTES        = 3145728;
const EVIDENCE_MAX_FILES        = 3;
const EVIDENCE_MAX_PER_ROOM     = 12;
const NOTIF_PAGE_SIZE           = 20;

const DISPUTE_REASONS = [
    'wrong_score' => 'Skor tidak sesuai',
    'cheating'    => 'Dugaan kecurangan',
    'no_show'     => 'Pemain tidak hadir',
    'unfair_mvp'  => 'Pemilihan MVP tidak adil',
    'other'       => 'Alasan lainnya',
];

const DISPUTE_STATUSES = [
    'open'      => 'Menunggu',
    'reviewing' => 'Ditinjau',
    'resolved'  => 'Diselesaikan',
    'rejected'  => 'Ditolak',
];

const TIER_STEPS = [
    ['name' => 'Bronze',       'min' => 0],
    ['name' => 'Silver',       'min' => 1000],
    ['name' => 'Gold',         'min' => 1200],
    ['name' => 'Mythic / Pro', 'min' => 1500],
];

function ensureFeatureSchema(mysqli $conn, array $existing): void {
    $engine = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

    $ddl = [
        'notifications' => "CREATE TABLE IF NOT EXISTS notifications (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            type VARCHAR(30) NOT NULL DEFAULT 'system',
            title VARCHAR(150) NOT NULL,
            body VARCHAR(255) NOT NULL DEFAULT '',
            link VARCHAR(255) NOT NULL DEFAULT '',
            dedupe_key VARCHAR(120) NULL DEFAULT NULL,
            is_read TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            UNIQUE KEY uq_notifications_dedupe (dedupe_key),
            INDEX idx_notifications_user (user_id, is_read, id),
            CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) $engine",

        'app_meta' => "CREATE TABLE IF NOT EXISTS app_meta (
            k VARCHAR(60) NOT NULL PRIMARY KEY,
            v VARCHAR(255) NOT NULL DEFAULT ''
        ) $engine",

        'match_disputes' => "CREATE TABLE IF NOT EXISTS match_disputes (
            id INT AUTO_INCREMENT PRIMARY KEY,
            room_id INT NOT NULL,
            reporter_id INT NOT NULL,
            reason VARCHAR(30) NOT NULL,
            description TEXT NOT NULL,
            status ENUM('open', 'reviewing', 'resolved', 'rejected') NOT NULL DEFAULT 'open',
            admin_note TEXT NULL,
            handled_by INT NULL DEFAULT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            resolved_at DATETIME NULL DEFAULT NULL,
            INDEX idx_disputes_status (status, created_at),
            INDEX idx_disputes_room (room_id, reporter_id),
            CONSTRAINT fk_disputes_room FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE CASCADE,
            CONSTRAINT fk_disputes_reporter FOREIGN KEY (reporter_id) REFERENCES users(id) ON DELETE CASCADE,
            CONSTRAINT fk_disputes_handler FOREIGN KEY (handled_by) REFERENCES users(id) ON DELETE SET NULL
        ) $engine",

        'match_evidence' => "CREATE TABLE IF NOT EXISTS match_evidence (
            id INT AUTO_INCREMENT PRIMARY KEY,
            room_id INT NOT NULL,
            user_id INT NULL DEFAULT NULL,
            dispute_id INT NULL DEFAULT NULL,
            kind ENUM('image', 'link') NOT NULL DEFAULT 'image',
            path VARCHAR(255) NOT NULL,
            caption VARCHAR(160) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL,
            INDEX idx_evidence_room (room_id, id),
            INDEX idx_evidence_dispute (dispute_id),
            CONSTRAINT fk_evidence_room FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE CASCADE,
            CONSTRAINT fk_evidence_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
            CONSTRAINT fk_evidence_dispute FOREIGN KEY (dispute_id) REFERENCES match_disputes(id) ON DELETE CASCADE
        ) $engine",
    ];

    foreach ($ddl as $table => $sql) {
        if (!in_array($table, $existing, true)) {
            mysqli_query($conn, $sql);
        }
    }
}

try {
    $featureTables = getExistingTables($conn);
    if (in_array('users', $featureTables, true) && in_array('rooms', $featureTables, true)) {
        ensureFeatureSchema($conn, $featureTables);
    }
} catch (mysqli_sql_exception $e) {
    http_response_code(500);
    error_log('[ArenaHub] Upgrade DB (fitur lanjutan) gagal: ' . $e->getMessage());
    die('Pembaruan struktur database (fitur lanjutan) gagal' . (APP_ENV === 'production' ? '' : ': ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8')) . '. Silakan muat ulang halaman setelah masalahnya diperbaiki.');
}

function truncateText(string $value, int $max): string {
    if (function_exists('mb_substr')) {
        return mb_strlen($value, 'UTF-8') > $max ? mb_substr($value, 0, $max - 1, 'UTF-8') . '…' : $value;
    }
    return strlen($value) > $max ? substr($value, 0, $max - 1) . '…' : $value;
}

function timeAgo(string $datetime): string {
    $ts = strtotime($datetime);
    if ($ts === false) {
        return '';
    }
    $diff = time() - $ts;
    if ($diff < 45) {
        return 'baru saja';
    }
    if ($diff < 3600) {
        return intdiv($diff, 60) . ' menit lalu';
    }
    if ($diff < 86400) {
        return intdiv($diff, 3600) . ' jam lalu';
    }
    if ($diff < 172800) {
        return 'kemarin';
    }
    if ($diff < 86400 * 14) {
        return intdiv($diff, 86400) . ' hari lalu';
    }
    return date('d M Y', $ts);
}

function siteBaseUrl(): string {
    $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
    if (preg_match('/^[A-Za-z0-9.\-]+(:[0-9]{1,5})?$/', $host) !== 1) {
        $host = 'localhost';
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $dir = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? ''))), '/');
    return ($https ? 'https' : 'http') . '://' . $host . $dir;
}

function absoluteUrl(string $path): string {
    return siteBaseUrl() . '/' . ltrim($path, '/');
}

function wantsJson(): bool {
    return (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch')
        || str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');
}

function jsonResponse(array $payload, int $status = 200): never {
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
    }
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function notificationMeta(string $type): array {
    return match ($type) {
        'slot_join'      => ['icon' => 'fa-solid fa-user-plus',          'tone' => 'info'],
        'slot_leave'     => ['icon' => 'fa-solid fa-user-minus',         'tone' => 'warn'],
        'slot_kick'      => ['icon' => 'fa-solid fa-user-xmark',         'tone' => 'danger'],
        'room_full'      => ['icon' => 'fa-solid fa-users',              'tone' => 'success'],
        'comment'        => ['icon' => 'fa-solid fa-comments',           'tone' => 'info'],
        'reminder'       => ['icon' => 'fa-solid fa-bell',               'tone' => 'warn'],
        'match_win'      => ['icon' => 'fa-solid fa-trophy',             'tone' => 'success'],
        'match_loss'     => ['icon' => 'fa-solid fa-flag-checkered',     'tone' => 'danger'],
        'match_draw'     => ['icon' => 'fa-solid fa-handshake',          'tone' => 'info'],
        'match_done'     => ['icon' => 'fa-solid fa-circle-check',       'tone' => 'success'],
        'room_deleted'   => ['icon' => 'fa-solid fa-trash-can',          'tone' => 'danger'],
        'room_updated'   => ['icon' => 'fa-solid fa-pen-to-square',      'tone' => 'info'],
        'dispute_new'    => ['icon' => 'fa-solid fa-flag',               'tone' => 'danger'],
        'dispute_update' => ['icon' => 'fa-solid fa-scale-balanced',     'tone' => 'info'],
        default          => ['icon' => 'fa-solid fa-circle-info',        'tone' => 'info'],
    };
}

function notify(mysqli $conn, int $userId, string $type, string $title, string $body = '', string $link = '', ?string $dedupeKey = null, bool $collapse = false): bool {
    if ($userId <= 0) {
        return false;
    }
    $title = truncateText(trim($title), 150);
    $body  = truncateText(trim($body), 255);
    $link  = truncateText(trim($link), 255);
    $now   = date('Y-m-d H:i:s');

    try {
        if ($collapse) {
            $stmtFind = mysqli_prepare($conn, "SELECT id FROM notifications WHERE user_id = ? AND type = ? AND link = ? AND is_read = 0 ORDER BY id DESC LIMIT 1");
            mysqli_stmt_bind_param($stmtFind, 'iss', $userId, $type, $link);
            mysqli_stmt_execute($stmtFind);
            $found = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtFind));
            mysqli_stmt_close($stmtFind);
            if ($found) {
                $foundId = (int)$found['id'];
                $stmtUpd = mysqli_prepare($conn, "UPDATE notifications SET title = ?, body = ?, created_at = ? WHERE id = ?");
                mysqli_stmt_bind_param($stmtUpd, 'sssi', $title, $body, $now, $foundId);
                mysqli_stmt_execute($stmtUpd);
                mysqli_stmt_close($stmtUpd);
                return true;
            }
        }

        $stmt = mysqli_prepare($conn, "INSERT IGNORE INTO notifications (user_id, type, title, body, link, dedupe_key, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)");
        mysqli_stmt_bind_param($stmt, 'issssss', $userId, $type, $title, $body, $link, $dedupeKey, $now);
        mysqli_stmt_execute($stmt);
        $inserted = mysqli_stmt_affected_rows($stmt) > 0;
        mysqli_stmt_close($stmt);
        if ($inserted) {
        }
        return $inserted;
    } catch (Throwable $e) {
        error_log('[ArenaHub] notify gagal: ' . $e->getMessage());
        return false;
    }
}

function notifyUsers(mysqli $conn, array $userIds, string $type, string $title, string $body = '', string $link = '', bool $collapse = false, int $exceptUserId = 0): void {
    $seen = [];
    foreach ($userIds as $id) {
        $id = (int)$id;
        if ($id <= 0 || $id === $exceptUserId || isset($seen[$id])) {
            continue;
        }
        $seen[$id] = true;
        notify($conn, $id, $type, $title, $body, $link, null, $collapse);
    }
}

function getRoomParticipantIds(mysqli $conn, int $roomId, bool $includeHost = true): array {
    $ids = [];
    $stmt = mysqli_prepare($conn, "SELECT player_id FROM room_slots WHERE room_id = ? AND player_id IS NOT NULL");
    mysqli_stmt_bind_param($stmt, 'i', $roomId);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($res)) {
        $ids[(int)$row['player_id']] = true;
    }
    mysqli_stmt_close($stmt);

    if ($includeHost) {
        $stmtHost = mysqli_prepare($conn, "SELECT host_id FROM rooms WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($stmtHost, 'i', $roomId);
        mysqli_stmt_execute($stmtHost);
        $host = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtHost));
        mysqli_stmt_close($stmtHost);
        if ($host) {
            $ids[(int)$host['host_id']] = true;
        }
    }
    return array_map('intval', array_keys($ids));
}

function getAdminIds(mysqli $conn): array {
    $ids = [];
    $res = mysqli_query($conn, "SELECT id FROM users WHERE role = 'admin'");
    while ($res && ($row = mysqli_fetch_assoc($res))) {
        $ids[] = (int)$row['id'];
    }
    return $ids;
}

function getUnreadNotificationCount(mysqli $conn, int $userId): int {
    $stmt = mysqli_prepare($conn, "SELECT COUNT(*) AS c FROM notifications WHERE user_id = ? AND is_read = 0");
    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    return (int)($row['c'] ?? 0);
}

function formatNotificationRow(array $row): array {
    $meta = notificationMeta((string)$row['type']);
    return [
        'id'      => (int)$row['id'],
        'type'    => (string)$row['type'],
        'title'   => (string)$row['title'],
        'body'    => (string)$row['body'],
        'link'    => (string)$row['link'],
        'read'    => (int)$row['is_read'] === 1,
        'ago'     => timeAgo((string)$row['created_at']),
        'created' => (string)$row['created_at'],
        'icon'    => $meta['icon'],
        'tone'    => $meta['tone'],
    ];
}

function getNotifications(mysqli $conn, int $userId, int $limit = 15, int $offset = 0, bool $onlyUnread = false, int $afterId = 0): array {
    $limit = max(1, min(100, $limit));
    $offset = max(0, $offset);
    $where = 'user_id = ?';
    $types = 'i';
    $params = [$userId];
    if ($onlyUnread) {
        $where .= ' AND is_read = 0';
    }
    if ($afterId > 0) {
        $where .= ' AND id > ?';
        $types .= 'i';
        $params[] = $afterId;
    }
    $sql = "SELECT id, type, title, body, link, is_read, created_at FROM notifications WHERE $where ORDER BY id DESC LIMIT $limit OFFSET $offset";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, $types, ...$params);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $items = [];
    while ($row = mysqli_fetch_assoc($res)) {
        $items[] = formatNotificationRow($row);
    }
    mysqli_stmt_close($stmt);
    return $items;
}

function countNotifications(mysqli $conn, int $userId, bool $onlyUnread = false): int {
    $sql = "SELECT COUNT(*) AS c FROM notifications WHERE user_id = ?" . ($onlyUnread ? ' AND is_read = 0' : '');
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    return (int)($row['c'] ?? 0);
}

function markNotificationRead(mysqli $conn, int $userId, int $id): void {
    $stmt = mysqli_prepare($conn, "UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?");
    mysqli_stmt_bind_param($stmt, 'ii', $id, $userId);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
}

function markAllNotificationsRead(mysqli $conn, int $userId): void {
    $stmt = mysqli_prepare($conn, "UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0");
    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
}

function getMeta(mysqli $conn, string $key): string {
    $stmt = mysqli_prepare($conn, "SELECT v FROM app_meta WHERE k = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, 's', $key);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    return (string)($row['v'] ?? '');
}

function setMeta(mysqli $conn, string $key, string $value): void {
    $stmt = mysqli_prepare($conn, "INSERT INTO app_meta (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)");
    mysqli_stmt_bind_param($stmt, 'ss', $key, $value);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
}

function generateDueReminders(mysqli $conn, bool $force = false): int {
    $lockRow = mysqli_fetch_row(mysqli_query($conn, "SELECT GET_LOCK('arenahub_reminders', 0)"));
    if ((int)($lockRow[0] ?? 0) !== 1) {
        return 0;
    }

    $created = 0;
    try {
        $last = (int)getMeta($conn, 'reminders_last_run');
        if (!$force && (time() - $last) < REMINDER_THROTTLE_SECONDS) {
            return 0;
        }
        setMeta($conn, 'reminders_last_run', (string)time());

        $res = mysqli_query($conn, "
            SELECT r.id, r.title, r.match_datetime, r.host_id, r.status, r.max_slots,
                   (SELECT COUNT(*) FROM room_slots s WHERE s.room_id = r.id AND s.player_id IS NOT NULL) AS filled,
                   (SELECT COUNT(*) FROM room_slots s WHERE s.room_id = r.id) AS total
            FROM rooms r
            WHERE r.status IN ('open', 'full')
              AND r.match_datetime > NOW()
              AND r.match_datetime <= DATE_ADD(NOW(), INTERVAL 24 HOUR)
        ");

        $tiers = [600 => 'm10', 3600 => 'h1', 86400 => 'h24'];
        while ($res && ($room = mysqli_fetch_assoc($res))) {
            $startTs = strtotime((string)$room['match_datetime']);
            if ($startTs === false) {
                continue;
            }
            $diff = $startTs - time();
            if ($diff <= 0) {
                continue;
            }

            $tierKey = null;
            foreach ($tiers as $limit => $key) {
                if ($diff <= $limit) {
                    $tierKey = $key;
                    break;
                }
            }
            if ($tierKey === null) {
                continue;
            }

            $roomId = (int)$room['id'];
            $label = match ($tierKey) {
                'm10'   => 'Segera mulai!',
                'h1'    => 'Mulai kurang dari 1 jam lagi',
                default => 'Mulai besok / dalam 24 jam',
            };
            $filled = (int)$room['filled'];
            $total = max(1, (int)$room['total']);
            $body = date('d M, H:i', $startTs) . ' WIB. ' . timeUntilLabel((string)$room['match_datetime']) . '. Roster ' . $filled . '/' . $total . '.';
            $hostId = (int)$room['host_id'];

            foreach (getRoomParticipantIds($conn, $roomId, true) as $uid) {
                $key = 'rem:' . $roomId . ':' . $uid . ':' . $tierKey . ':' . $startTs;
                $title = ($uid === $hostId ? 'Room kamu: ' : '') . $label . ' - ' . $room['title'];
                if (notify($conn, $uid, 'reminder', $title, $body, 'room_detail.php?id=' . $roomId, $key)) {
                    $created++;
                }
            }
        }
    } catch (Throwable $e) {
        error_log('[ArenaHub] pengingat gagal: ' . $e->getMessage());
    } finally {
        mysqli_query($conn, "SELECT RELEASE_LOCK('arenahub_reminders')");
    }
    return $created;
}

function getTierProgress(int $mmr): array {
    $steps = TIER_STEPS;
    $idx = 0;
    foreach ($steps as $i => $step) {
        if ($mmr >= $step['min']) {
            $idx = $i;
        }
    }
    $current = $steps[$idx];
    $next = $steps[$idx + 1] ?? null;

    if ($next === null) {
        return [
            'current'   => $current['name'],
            'next'      => null,
            'floor'     => $current['min'],
            'ceil'      => null,
            'percent'   => 100,
            'remaining' => 0,
        ];
    }

    $span = max(1, $next['min'] - $current['min']);
    return [
        'current'   => $current['name'],
        'next'      => $next['name'],
        'floor'     => $current['min'],
        'ceil'      => $next['min'],
        'percent'   => max(0, min(100, (int)round((($mmr - $current['min']) / $span) * 100))),
        'remaining' => max(0, $next['min'] - $mmr),
    ];
}

function getTournamentResultsForPlayers(mysqli $conn, ?array $playerIds = null): array {
    $sql = "
        SELECT rs.player_id, rs.team_side, mr.winner_side, mr.room_id, mr.completed_at
        FROM room_slots rs
        INNER JOIN rooms r ON r.id = rs.room_id AND r.room_type = 'turnamen'
        INNER JOIN match_results mr ON mr.room_id = rs.room_id
        WHERE rs.player_id IS NOT NULL
    ";
    $types = '';
    $params = [];
    if ($playerIds !== null) {
        $playerIds = array_values(array_unique(array_map('intval', $playerIds)));
        if (count($playerIds) === 0) {
            return [];
        }
        $sql .= ' AND rs.player_id IN (' . implode(',', array_fill(0, count($playerIds), '?')) . ')';
        $types = str_repeat('i', count($playerIds));
        $params = $playerIds;
    }
    $sql .= ' ORDER BY mr.completed_at ASC, mr.id ASC';

    $stmt = mysqli_prepare($conn, $sql);
    if ($types !== '') {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);

    $out = [];
    while ($row = mysqli_fetch_assoc($res)) {
        if ($row['winner_side'] === 'Draw') {
            $r = 'D';
        } elseif ($row['winner_side'] === $row['team_side']) {
            $r = 'W';
        } else {
            $r = 'L';
        }
        $out[(int)$row['player_id']][] = ['r' => $r, 'room_id' => (int)$row['room_id'], 'at' => (string)$row['completed_at']];
    }
    mysqli_stmt_close($stmt);
    return $out;
}

function summarizeStreak(array $results): array {
    $currentType = '';
    $currentCount = 0;
    $bestWin = 0;
    $run = 0;
    foreach ($results as $item) {
        if ($item['r'] === 'W') {
            $run++;
            $bestWin = max($bestWin, $run);
        } else {
            $run = 0;
        }
    }
    for ($i = count($results) - 1; $i >= 0; $i--) {
        $r = $results[$i]['r'];
        if ($currentType === '') {
            $currentType = $r;
            $currentCount = 1;
        } elseif ($r === $currentType) {
            $currentCount++;
        } else {
            break;
        }
    }
    $last = array_slice($results, -5);
    return [
        'current_type'  => $currentType,
        'current_count' => $currentCount,
        'best_win'      => $bestWin,
        'last5'         => array_map(static fn(array $x): string => $x['r'], $last),
        'total'         => count($results),
    ];
}

function getRankedPlayers(mysqli $conn): array {
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    $sql = "
        SELECT
            u.id, u.name, u.fav_role, u.game_nick, u.mmr_points,
            SUM(CASE WHEN mr.id IS NOT NULL AND rr.room_type = 'turnamen' THEN 1 ELSE 0 END) AS finished_matches,
            SUM(CASE WHEN mr.id IS NOT NULL AND rr.room_type = 'turnamen' AND mr.winner_side = rs.team_side THEN 1 ELSE 0 END) AS total_wins,
            (SELECT COUNT(*) FROM match_results mx INNER JOIN rooms rx ON rx.id = mx.room_id WHERE mx.mvp_player_id = u.id AND rx.room_type = 'turnamen') AS mvp_count
        FROM users u
        LEFT JOIN room_slots rs ON rs.player_id = u.id
        LEFT JOIN rooms rr ON rr.id = rs.room_id
        LEFT JOIN match_results mr ON mr.room_id = rs.room_id
        WHERE u.role = 'user'
        GROUP BY u.id, u.name, u.fav_role, u.game_nick, u.mmr_points
        ORDER BY u.mmr_points DESC, total_wins DESC, finished_matches DESC, u.id ASC
        LIMIT 5000
    ";
    $res = mysqli_query($conn, $sql);
    $players = [];
    $rank = 0;
    while ($res && ($row = mysqli_fetch_assoc($res))) {
        $rank++;
        $fin = (int)$row['finished_matches'];
        $wins = (int)$row['total_wins'];
        $row['rank'] = $rank;
        $row['win_rate'] = $fin > 0 ? (int)round(($wins / $fin) * 100) : 0;
        $players[] = $row;
    }

    $allResults = getTournamentResultsForPlayers($conn, null);
    foreach ($players as $i => $p) {
        $players[$i]['streak'] = summarizeStreak($allResults[(int)$p['id']] ?? []);
    }

    $cache = $players;
    return $cache;
}

function findRankedPlayer(mysqli $conn, int $playerId): ?array {
    foreach (getRankedPlayers($conn) as $p) {
        if ((int)$p['id'] === $playerId) {
            return $p;
        }
    }
    return null;
}

function getHostedRoomCount(mysqli $conn, int $userId): int {
    $stmt = mysqli_prepare($conn, "SELECT COUNT(*) AS c FROM rooms WHERE host_id = ?");
    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    return (int)($row['c'] ?? 0);
}

function getCategoryBreakdown(mysqli $conn, int $userId): array {
    $stmt = mysqli_prepare($conn, "
        SELECT c.name, c.icon_class,
               COUNT(*) AS matches,
               SUM(CASE WHEN mr.winner_side = rs.team_side THEN 1 ELSE 0 END) AS wins
        FROM room_slots rs
        INNER JOIN rooms r ON r.id = rs.room_id AND r.room_type = 'turnamen'
        INNER JOIN match_results mr ON mr.room_id = r.id
        INNER JOIN categories c ON c.id = r.category_id
        WHERE rs.player_id = ?
        GROUP BY c.id, c.name, c.icon_class
        ORDER BY matches DESC, c.name ASC
    ");
    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $rows = [];
    while ($row = mysqli_fetch_assoc($res)) {
        $m = (int)$row['matches'];
        $w = (int)$row['wins'];
        $rows[] = [
            'name'    => (string)$row['name'],
            'icon'    => (string)$row['icon_class'],
            'matches' => $m,
            'wins'    => $w,
            'rate'    => $m > 0 ? (int)round(($w / $m) * 100) : 0,
        ];
    }
    mysqli_stmt_close($stmt);
    return $rows;
}

function getPlayerBadges(int $mmr, array $stats, array $streak, int $hostedRooms): array {
    $matches = (int)$stats['finished_matches'];
    $wins = (int)$stats['total_wins'];
    $mvp = (int)$stats['mvp_count'];
    $rate = (int)$stats['win_rate'];
    $best = (int)$streak['best_win'];

    $def = static function (string $id, string $name, string $icon, string $tone, string $desc, int $value, int $goal): array {
        return [
            'id'       => $id,
            'name'     => $name,
            'icon'     => $icon,
            'tone'     => $tone,
            'desc'     => $desc,
            'earned'   => $value >= $goal,
            'progress' => min($value, $goal) . '/' . $goal,
            'pct'      => (int)min(100, round(($value / max(1, $goal)) * 100)),
        ];
    };

    $badges = [
        $def('debut',     'Debut Arena',     'fa-solid fa-flag-checkered', 'blue',   'Selesaikan 1 turnamen resmi.', $matches, 1),
        $def('veteran',   'Veteran',         'fa-solid fa-shield-halved',  'slate',  'Selesaikan 10 turnamen resmi.', $matches, 10),
        $def('winner',    'Penakluk',        'fa-solid fa-trophy',         'amber',  'Menangkan 5 turnamen resmi.', $wins, 5),
        $def('hot',       'Hot Streak',      'fa-solid fa-fire',           'orange', 'Menang 3 turnamen berturut-turut.', $best, 3),
        $def('unstop',    'Unstoppable',     'fa-solid fa-fire-flame-curved', 'rose', 'Menang 5 turnamen berturut-turut.', $best, 5),
        $def('mvp1',      'MVP Pertama',     'fa-solid fa-star',           'amber',  'Raih gelar MVP satu kali.', $mvp, 1),
        $def('mvp5',      'MVP Collector',   'fa-solid fa-medal',          'purple', 'Raih gelar MVP lima kali.', $mvp, 5),
        $def('elite',     'Win Rate Elit',   'fa-solid fa-bullseye',       'green',  'Win rate 60% atau lebih (min. 5 match).', $matches >= 5 ? $rate : 0, 60),
        $def('captain',   'Kapten Room',     'fa-solid fa-crown',          'blue',   'Host 3 room atau lebih.', $hostedRooms, 3),
        $def('gold',      'Tier Gold',       'fa-solid fa-medal',          'amber',  'Capai 1200 MMR.', $mmr, 1200),
        $def('mythic',    'Mythic / Pro',    'fa-solid fa-gem',            'purple', 'Capai 1500 MMR.', $mmr, 1500),
    ];

    usort($badges, static function (array $a, array $b): int {
        return [$b['earned'], $b['pct']] <=> [$a['earned'], $a['pct']];
    });
    return $badges;
}

function evidenceBaseDir(): string {
    return __DIR__ . '/uploads/evidence';
}

function ensureEvidenceDir(): bool {
    $dir = evidenceBaseDir();
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        return false;
    }
    $htaccess = __DIR__ . '/uploads/.htaccess';
    if (!is_file($htaccess)) {
        @file_put_contents($htaccess, "Options -Indexes -ExecCGI\n<FilesMatch \"\\.(php|phtml|phar|php[0-9])$\">\n    Require all denied\n</FilesMatch>\n<IfModule mod_php.c>\n    php_flag engine off\n</IfModule>\n<IfModule mod_php7.c>\n    php_flag engine off\n</IfModule>\n");
    }
    $index = __DIR__ . '/uploads/index.html';
    if (!is_file($index)) {
        @file_put_contents($index, '');
    }
    return is_writable($dir);
}

function countRoomEvidence(mysqli $conn, int $roomId): int {
    $stmt = mysqli_prepare($conn, "SELECT COUNT(*) AS c FROM match_evidence WHERE room_id = ?");
    mysqli_stmt_bind_param($stmt, 'i', $roomId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    return (int)($row['c'] ?? 0);
}

function saveEvidenceUploads(mysqli $conn, int $roomId, int $userId, ?int $disputeId, string $field, string $caption = '', int $maxFiles = EVIDENCE_MAX_FILES): array {
    $result = ['saved' => 0, 'errors' => []];
    if (!isset($_FILES[$field]) || !is_array($_FILES[$field]) || !isset($_FILES[$field]['name'])) {
        return $result;
    }

    $f = $_FILES[$field];
    $names = is_array($f['name']) ? $f['name'] : [$f['name']];
    $tmpNames = is_array($f['tmp_name']) ? $f['tmp_name'] : [$f['tmp_name']];
    $sizes = is_array($f['size']) ? $f['size'] : [$f['size']];
    $errors = is_array($f['error']) ? $f['error'] : [$f['error']];

    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $caption = truncateText(trim($caption), 160);
    $now = date('Y-m-d H:i:s');
    $existing = countRoomEvidence($conn, $roomId);

    $processed = 0;
    foreach ($names as $i => $originalName) {
        $err = (int)($errors[$i] ?? UPLOAD_ERR_NO_FILE);
        if ($err === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $label = truncateText((string)$originalName, 40);
        if (++$processed > $maxFiles) {
            $result['errors'][] = 'Maksimal ' . $maxFiles . ' gambar per unggahan. "' . $label . '" tidak disimpan.';
            continue;
        }
        if ($existing + $result['saved'] >= EVIDENCE_MAX_PER_ROOM) {
            $result['errors'][] = 'Batas bukti per room (' . EVIDENCE_MAX_PER_ROOM . ') sudah tercapai.';
            break;
        }
        if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE || (int)($sizes[$i] ?? 0) > EVIDENCE_MAX_BYTES) {
            $result['errors'][] = '"' . $label . '" melebihi batas ' . (EVIDENCE_MAX_BYTES / 1048576) . ' MB.';
            continue;
        }
        if ($err !== UPLOAD_ERR_OK) {
            $result['errors'][] = '"' . $label . '" gagal diunggah (kode ' . $err . ').';
            continue;
        }
        $tmp = (string)($tmpNames[$i] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            $result['errors'][] = '"' . $label . '" bukan berkas unggahan yang valid.';
            continue;
        }

        $mime = '';
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = (string)finfo_file($finfo, $tmp);
            finfo_close($finfo);
        }
        $imageInfo = @getimagesize($tmp);
        if (!isset($allowed[$mime]) || $imageInfo === false || ($imageInfo[0] ?? 0) < 16 || ($imageInfo[1] ?? 0) < 16) {
            $result['errors'][] = '"' . $label . '" bukan gambar JPG, PNG, atau WebP yang valid.';
            continue;
        }
        if (!ensureEvidenceDir()) {
            $result['errors'][] = 'Folder uploads/evidence tidak dapat ditulis. Periksa izin folder di server.';
            break;
        }

        $filename = bin2hex(random_bytes(12)) . '.' . $allowed[$mime];
        if (!move_uploaded_file($tmp, evidenceBaseDir() . '/' . $filename)) {
            $result['errors'][] = '"' . $label . '" gagal disimpan di server.';
            continue;
        }

        $path = 'uploads/evidence/' . $filename;
        $stmt = mysqli_prepare($conn, "INSERT INTO match_evidence (room_id, user_id, dispute_id, kind, path, caption, created_at) VALUES (?, ?, ?, 'image', ?, ?, ?)");
        mysqli_stmt_bind_param($stmt, 'iiisss', $roomId, $userId, $disputeId, $path, $caption, $now);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        $result['saved']++;
    }
    return $result;
}

function saveEvidenceLink(mysqli $conn, int $roomId, int $userId, ?int $disputeId, string $url, string $caption = ''): ?string {
    $url = trim($url);
    if ($url === '') {
        return null;
    }
    if (strlen($url) > 255) {
        return 'Tautan bukti terlalu panjang (maksimal 255 karakter).';
    }
    $parts = parse_url($url);
    $scheme = strtolower((string)($parts['scheme'] ?? ''));
    $host = (string)($parts['host'] ?? '');
    if (filter_var($url, FILTER_VALIDATE_URL) === false || !in_array($scheme, ['http', 'https'], true) || !str_contains($host, '.')) {
        return 'Tautan bukti harus diawali http:// atau https:// dan berupa alamat yang valid.';
    }
    if (countRoomEvidence($conn, $roomId) >= EVIDENCE_MAX_PER_ROOM) {
        return 'Batas bukti per room (' . EVIDENCE_MAX_PER_ROOM . ') sudah tercapai.';
    }
    $caption = truncateText(trim($caption), 160);
    $now = date('Y-m-d H:i:s');
    $stmt = mysqli_prepare($conn, "INSERT INTO match_evidence (room_id, user_id, dispute_id, kind, path, caption, created_at) VALUES (?, ?, ?, 'link', ?, ?, ?)");
    mysqli_stmt_bind_param($stmt, 'iiisss', $roomId, $userId, $disputeId, $url, $caption, $now);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    return null;
}

function getRoomEvidence(mysqli $conn, int $roomId, ?int $disputeId = null, bool $onlyMatchLevel = false): array {
    $sql = "SELECT e.id, e.user_id, e.dispute_id, e.kind, e.path, e.caption, e.created_at, u.name AS user_name
            FROM match_evidence e LEFT JOIN users u ON u.id = e.user_id
            WHERE e.room_id = ?";
    $types = 'i';
    $params = [$roomId];
    if ($disputeId !== null) {
        $sql .= ' AND e.dispute_id = ?';
        $types .= 'i';
        $params[] = $disputeId;
    } elseif ($onlyMatchLevel) {
        $sql .= ' AND e.dispute_id IS NULL';
    }
    $sql .= ' ORDER BY e.id ASC';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, $types, ...$params);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $rows = [];
    while ($row = mysqli_fetch_assoc($res)) {
        $rows[] = $row;
    }
    mysqli_stmt_close($stmt);
    return $rows;
}

function evidenceHostLabel(string $url): string {
    $host = (string)parse_url($url, PHP_URL_HOST);
    return preg_replace('/^www\./i', '', $host) ?: 'tautan';
}

function canFileDispute(mysqli $conn, array $room, int $userId, ?array $matchResult): array {
    if ($room['status'] !== 'finished' || !$matchResult) {
        return [false, 'Dispute hanya dapat diajukan setelah pertandingan selesai.'];
    }
    $completed = strtotime((string)$matchResult['completed_at']);
    if ($completed !== false && (time() - $completed) > DISPUTE_WINDOW_DAYS * 86400) {
        return [false, 'Batas waktu pengajuan dispute (' . DISPUTE_WINDOW_DAYS . ' hari setelah pertandingan selesai) sudah lewat.'];
    }

    $stmt = mysqli_prepare($conn, "SELECT COUNT(*) AS c FROM room_slots WHERE room_id = ? AND player_id = ?");
    mysqli_stmt_bind_param($stmt, 'ii', $room['id'], $userId);
    mysqli_stmt_execute($stmt);
    $isParticipant = (int)(mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))['c'] ?? 0) > 0;
    mysqli_stmt_close($stmt);
    if (!$isParticipant) {
        return [false, 'Hanya peserta pertandingan yang dapat mengajukan dispute.'];
    }

    $stmtOpen = mysqli_prepare($conn, "SELECT COUNT(*) AS c FROM match_disputes WHERE room_id = ? AND reporter_id = ? AND status IN ('open', 'reviewing')");
    mysqli_stmt_bind_param($stmtOpen, 'ii', $room['id'], $userId);
    mysqli_stmt_execute($stmtOpen);
    $hasOpen = (int)(mysqli_fetch_assoc(mysqli_stmt_get_result($stmtOpen))['c'] ?? 0) > 0;
    mysqli_stmt_close($stmtOpen);
    if ($hasOpen) {
        return [false, 'Kamu sudah punya dispute yang sedang diproses untuk pertandingan ini.'];
    }
    return [true, ''];
}

function getRoomDisputes(mysqli $conn, int $roomId, ?int $reporterId = null): array {
    $sql = "SELECT d.*, u.name AS reporter_name, h.name AS handler_name
            FROM match_disputes d
            INNER JOIN users u ON u.id = d.reporter_id
            LEFT JOIN users h ON h.id = d.handled_by
            WHERE d.room_id = ?";
    $types = 'i';
    $params = [$roomId];
    if ($reporterId !== null) {
        $sql .= ' AND d.reporter_id = ?';
        $types .= 'i';
        $params[] = $reporterId;
    }
    $sql .= ' ORDER BY d.id DESC';
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, $types, ...$params);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $rows = [];
    while ($row = mysqli_fetch_assoc($res)) {
        $rows[] = $row;
    }
    mysqli_stmt_close($stmt);
    return $rows;
}

function countOpenDisputes(mysqli $conn): int {
    $res = mysqli_query($conn, "SELECT COUNT(*) AS c FROM match_disputes WHERE status IN ('open', 'reviewing')");
    return (int)(($res ? mysqli_fetch_assoc($res) : [])['c'] ?? 0);
}

function getLiveVersion(mysqli $conn, string $scope, int $id = 0): string {
    if ($scope === 'room') {
        $stmt = mysqli_prepare($conn, "
            SELECT CONCAT_WS('|',
                r.status, r.title, r.match_datetime, r.location_server, r.category_id, r.max_slots,
                (SELECT COUNT(*) FROM room_slots s WHERE s.room_id = r.id),
                (SELECT COALESCE(BIT_XOR(CRC32(CONCAT(s.id, ':', COALESCE(s.player_id, 0), ':', s.role_needed, ':', s.team_side))), 0) FROM room_slots s WHERE s.room_id = r.id),
                (SELECT COALESCE(MAX(c.id), 0) FROM room_comments c WHERE c.room_id = r.id),
                (SELECT COUNT(*) FROM room_comments c WHERE c.room_id = r.id),
                (SELECT COALESCE(MAX(m.id), 0) FROM match_results m WHERE m.room_id = r.id),
                (SELECT COUNT(*) FROM match_evidence e WHERE e.room_id = r.id),
                (SELECT COALESCE(SUM(d.id + CRC32(d.status)), 0) FROM match_disputes d WHERE d.room_id = r.id)
            ) AS v
            FROM rooms r WHERE r.id = ? LIMIT 1
        ");
        mysqli_stmt_bind_param($stmt, 'i', $id);
        mysqli_stmt_execute($stmt);
        $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
        return $row ? md5((string)$row['v']) : 'gone';
    }

    if ($scope === 'rooms') {
        $res = mysqli_query($conn, "
            SELECT CONCAT_WS('|',
                (SELECT COUNT(*) FROM rooms),
                (SELECT COALESCE(SUM(CRC32(CONCAT(id, ':', status, ':', title, ':', match_datetime))), 0) FROM rooms),
                (SELECT COALESCE(BIT_XOR(CRC32(CONCAT(id, ':', COALESCE(player_id, 0)))), 0) FROM room_slots),
                (SELECT COUNT(*) FROM room_slots)
            ) AS v
        ");
        $row = $res ? mysqli_fetch_assoc($res) : null;
        return md5((string)($row['v'] ?? ''));
    }

    if ($scope === 'leaderboard') {
        $res = mysqli_query($conn, "
            SELECT CONCAT_WS('|',
                (SELECT COUNT(*) FROM users WHERE role = 'user'),
                (SELECT COALESCE(SUM(CRC32(CONCAT(id, ':', mmr_points, ':', name))), 0) FROM users WHERE role = 'user'),
                (SELECT COALESCE(MAX(id), 0) FROM match_results)
            ) AS v
        ");
        $row = $res ? mysqli_fetch_assoc($res) : null;
        return md5((string)($row['v'] ?? ''));
    }

    return '';
}

function highlightTerm(string $text, string $term): string {
    $safe = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    $term = trim($term);
    if ($term === '') {
        return $safe;
    }
    $safeTerm = preg_quote(htmlspecialchars($term, ENT_QUOTES, 'UTF-8'), '/');
    $out = @preg_replace('/(' . $safeTerm . ')/iu', '<mark class="ah-mark">$1</mark>', $safe);
    return $out ?? $safe;
}

function renderCountdownPill(string $matchDatetime, string $doneLabel = 'Sudah dimulai'): string {
    $ts = strtotime($matchDatetime);
    if ($ts === false) {
        return '';
    }
    return '<span class="ah-countdown" data-countdown="' . $ts . '" data-countdown-done="' . htmlspecialchars($doneLabel, ENT_QUOTES, 'UTF-8') . '">'
        . '<i class="fa-regular fa-clock" aria-hidden="true"></i><span class="ah-countdown__txt">' . htmlspecialchars(timeUntilLabel($matchDatetime), ENT_QUOTES, 'UTF-8') . '</span></span>';
}