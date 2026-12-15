<?php

require_once __DIR__ . '/database.php';

const ROOM_TYPE_MABAR    = 'mabar';
const ROOM_TYPE_TURNAMEN = 'turnamen';

const MMR_MVP_BONUS = 10;

function ensureRoomTypeColumn(mysqli $conn): void {
    $column = mysqli_query($conn, "SHOW COLUMNS FROM rooms LIKE 'room_type'");
    if ($column && mysqli_num_rows($column) > 0) {
        return;
    }

    try {
        mysqli_query($conn, "ALTER TABLE rooms ADD COLUMN room_type ENUM('mabar', 'turnamen') NOT NULL DEFAULT 'mabar' AFTER category_id");
        mysqli_query(
            $conn,
            "UPDATE rooms r INNER JOIN users u ON u.id = r.host_id SET r.room_type = 'turnamen' WHERE u.role = 'admin'"
        );
    } catch (mysqli_sql_exception $e) {
        $recheck = mysqli_query($conn, "SHOW COLUMNS FROM rooms LIKE 'room_type'");
        if (!$recheck || mysqli_num_rows($recheck) === 0) {
            throw $e;
        }
    }
}

try {
    ensureRoomTypeColumn($conn);
} catch (mysqli_sql_exception $e) {
    http_response_code(500);
    error_log('[ArenaHub] Upgrade DB (jenis room) gagal: ' . $e->getMessage());
    die('Pembaruan struktur database (jenis room) gagal' . (APP_ENV === 'production' ? '' : ': ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8')) . '. Silakan muat ulang halaman setelah masalahnya diperbaiki.');
}

function roomTypeLabel(string $roomType): string {
    return $roomType === ROOM_TYPE_TURNAMEN ? 'Turnamen' : 'Mabar';
}

function roomAwardsMmr(string $roomType, array $teamASlots, array $teamBSlots): bool {
    return $roomType === ROOM_TYPE_TURNAMEN && matchAwardsMmr($teamASlots, $teamBSlots);
}

function getTournamentStats(mysqli $conn, int $userId): array {
    $sql = "
        SELECT
            COUNT(rs.id) AS total_joined,
            SUM(CASE WHEN mr.id IS NOT NULL AND r.room_type = 'turnamen' THEN 1 ELSE 0 END) AS finished_matches,
            SUM(CASE WHEN mr.id IS NOT NULL AND r.room_type = 'turnamen' AND mr.winner_side = rs.team_side THEN 1 ELSE 0 END) AS total_wins
        FROM room_slots rs
        INNER JOIN rooms r ON r.id = rs.room_id
        LEFT JOIN match_results mr ON mr.room_id = rs.room_id
        WHERE rs.player_id = ?
    ";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, "i", $userId);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    $joined   = (int)($row['total_joined'] ?? 0);
    $finished = (int)($row['finished_matches'] ?? 0);
    $wins     = (int)($row['total_wins'] ?? 0);
    $winRate  = $finished > 0 ? (int)round(($wins / $finished) * 100) : 0;

    $stmtMvp = mysqli_prepare(
        $conn,
        "SELECT COUNT(*) AS mvp_count
         FROM match_results mx
         INNER JOIN rooms rx ON rx.id = mx.room_id
         WHERE mx.mvp_player_id = ? AND rx.room_type = 'turnamen'"
    );
    mysqli_stmt_bind_param($stmtMvp, "i", $userId);
    mysqli_stmt_execute($stmtMvp);
    $rowMvp = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtMvp));
    mysqli_stmt_close($stmtMvp);

    return [
        'total_joined'     => $joined,
        'finished_matches' => $finished,
        'total_wins'       => $wins,
        'win_rate'         => $winRate,
        'mvp_count'        => (int)($rowMvp['mvp_count'] ?? 0),
    ];
}