<?php

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/room_helper.php';
session_write_close();

if (!function_exists('imagecreatetruecolor')) {
    http_response_code(404);
    exit;
}

const OG_W = 1200;
const OG_H = 630;

$type = inputString($_GET, 'type', 'default');
$id = inputInt($_GET, 'id');

$fontBold = __DIR__ . '/fonts/DejaVuSans-Bold.ttf';
$fontReg = __DIR__ . '/fonts/DejaVuSans.ttf';
$useTtf = function_exists('imagettftext') && is_file($fontBold) && is_file($fontReg);

$img = imagecreatetruecolor(OG_W, OG_H);
imagealphablending($img, true);
imagesavealpha($img, true);

function ogColor($img, string $hex, int $alpha = 0): int {
    $hex = ltrim($hex, '#');
    return imagecolorallocatealpha($img, hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2)), $alpha);
}

function ogRoundRect($img, int $x1, int $y1, int $x2, int $y2, int $r, int $color): void {
    imagefilledrectangle($img, $x1 + $r, $y1, $x2 - $r, $y2, $color);
    imagefilledrectangle($img, $x1, $y1 + $r, $x2, $y2 - $r, $color);
    imagefilledellipse($img, $x1 + $r, $y1 + $r, $r * 2, $r * 2, $color);
    imagefilledellipse($img, $x2 - $r, $y1 + $r, $r * 2, $r * 2, $color);
    imagefilledellipse($img, $x1 + $r, $y2 - $r, $r * 2, $r * 2, $color);
    imagefilledellipse($img, $x2 - $r, $y2 - $r, $r * 2, $r * 2, $color);
}

function ogText($img, string $text, int $x, int $y, float $size, int $color, bool $bold, bool $useTtf, string $fontBold, string $fontReg): void {
    if ($useTtf) {
        imagettftext($img, $size, 0, $x, $y, $color, $bold ? $fontBold : $fontReg, $text);
    } else {
        imagestring($img, 5, $x, $y - 14, $text, $color);
    }
}

function ogTextWidth(string $text, float $size, bool $bold, bool $useTtf, string $fontBold, string $fontReg): int {
    if (!$useTtf) {
        return strlen($text) * 9;
    }
    $box = imagettfbbox($size, 0, $bold ? $fontBold : $fontReg, $text);
    return (int)abs($box[2] - $box[0]);
}

function ogWrap(string $text, float $size, int $maxWidth, int $maxLines, bool $bold, bool $useTtf, string $fontBold, string $fontReg): array {
    $words = preg_split('/\s+/u', trim($text)) ?: [];
    $lines = [];
    $line = '';
    foreach ($words as $w) {
        $try = $line === '' ? $w : $line . ' ' . $w;
        if (ogTextWidth($try, $size, $bold, $useTtf, $fontBold, $fontReg) <= $maxWidth) {
            $line = $try;
            continue;
        }
        if ($line !== '') {
            $lines[] = $line;
        }
        $line = $w;
        if (count($lines) >= $maxLines) {
            break;
        }
    }
    if ($line !== '' && count($lines) < $maxLines) {
        $lines[] = $line;
    }
    if (count($lines) === $maxLines) {
        $joined = implode(' ', $lines);
        if (mb_strlen($joined, 'UTF-8') < mb_strlen(trim($text), 'UTF-8')) {
            $last = rtrim($lines[$maxLines - 1], '.,; ');
            while ($last !== '' && ogTextWidth($last . '…', $size, $bold, $useTtf, $fontBold, $fontReg) > $maxWidth) {
                $last = mb_substr($last, 0, -1, 'UTF-8');
            }
            $lines[$maxLines - 1] = $last . '…';
        }
    }
    return $lines;
}

$eyebrow = 'ArenaHub  -  Platform Scrim & Matchmaking Esports';
$title = 'Temukan lawan scrim & skuad sesuai role kamu';
$subtitle = 'Pilih slot role, bangun skuad, dan naikkan peringkat MMR.';
$pills = [];
$accent = '#3b82f6';

if ($type === 'room' && $id > 0) {
    $stmt = mysqli_prepare($conn, "
        SELECT r.title, r.match_datetime, r.status, r.room_type, c.name AS category_name, u.name AS host_name,
               (SELECT COUNT(*) FROM room_slots s WHERE s.room_id = r.id AND s.player_id IS NOT NULL) AS filled,
               (SELECT COUNT(*) FROM room_slots s WHERE s.room_id = r.id) AS total
        FROM rooms r
        INNER JOIN categories c ON c.id = r.category_id
        INNER JOIN users u ON u.id = r.host_id
        WHERE r.id = ? LIMIT 1
    ");
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $room = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    if ($room) {
        $eyebrow = strtoupper(roomTypeLabel((string)$room['room_type'])) . '  -  ' . $room['category_name'];
        $title = (string)$room['title'];
        $subtitle = date('d M Y, H:i', (int)strtotime((string)$room['match_datetime'])) . ' WIB   -   Host: ' . $room['host_name'];
        $pills = [
            'Roster ' . (int)$room['filled'] . '/' . max(1, (int)$room['total']),
            strtoupper((string)$room['status']),
        ];
        $accent = match ($room['status']) {
            'open'     => '#10b981',
            'full'     => '#f59e0b',
            'finished' => '#3b82f6',
            default    => '#f43f5e',
        };
    }
} elseif ($type === 'player' && $id > 0) {
    $ranked = findRankedPlayer($conn, $id);
    if ($ranked) {
        $badge = getTierBadge((int)$ranked['mmr_points']);
        $eyebrow = 'PROFIL PEMAIN  -  Peringkat #' . (int)$ranked['rank'];
        $title = (string)$ranked['name'];
        $subtitle = 'Role: ' . $ranked['fav_role'] . '   -   Tier ' . $badge['tier'];
        $pills = [
            (int)$ranked['mmr_points'] . ' MMR',
            (int)$ranked['win_rate'] . '% Win Rate',
            (int)$ranked['finished_matches'] . ' Match',
            (int)$ranked['mvp_count'] . ' MVP',
        ];
        $accent = '#8b5cf6';
    }
} elseif ($type === 'leaderboard') {
    $ranked = getRankedPlayers($conn);
    $eyebrow = 'OFFICIAL STANDINGS';
    $title = 'Leaderboard Peringkat MMR';
    $top = array_slice($ranked, 0, 3);
    $subtitle = count($top) > 0
        ? 'Teratas: ' . implode('   ', array_map(static fn(array $p, int $i): string => '#' . ($i + 1) . ' ' . $p['name'], $top, array_keys($top)))
        : 'Poin MMR hanya berubah lewat Turnamen resmi.';
    $pills = [count($ranked) . ' Pemain'];
    $accent = '#f59e0b';
}

for ($y = 0; $y < OG_H; $y++) {
    $t = $y / OG_H;
    $r = (int)(11 + (23 - 11) * $t);
    $g = (int)(15 + (37 - 15) * $t);
    $b = (int)(25 + (84 - 25) * $t);
    imageline($img, 0, $y, OG_W, $y, imagecolorallocate($img, $r, $g, $b));
}

$glow = ogColor($img, $accent, 112);
imagefilledellipse($img, 1060, 90, 560, 560, $glow);
imagefilledellipse($img, 1180, 560, 380, 380, ogColor($img, '#6366f1', 114));

imagefilledrectangle($img, 0, 0, 14, OG_H, ogColor($img, $accent));

ogRoundRect($img, 72, 64, 136, 128, 16, ogColor($img, '#2563eb'));
$bolt = [102, 76, 84, 104, 98, 104, 92, 120, 118, 92, 104, 92, 112, 76];
imagefilledpolygon($img, $bolt, ogColor($img, '#ffffff'));
ogText($img, 'ArenaHub', 152, 112, 30, ogColor($img, '#ffffff'), true, $useTtf, $fontBold, $fontReg);

ogText($img, truncateText($eyebrow, 70), 72, 214, 17, ogColor($img, '#93c5fd'), true, $useTtf, $fontBold, $fontReg);

$titleLines = ogWrap($title, 44, 1000, 3, true, $useTtf, $fontBold, $fontReg);
$y = 280;
foreach ($titleLines as $ln) {
    ogText($img, $ln, 72, $y, 44, ogColor($img, '#ffffff'), true, $useTtf, $fontBold, $fontReg);
    $y += 62;
}

$subLines = ogWrap($subtitle, 22, 1000, 2, false, $useTtf, $fontBold, $fontReg);
$y += 10;
foreach ($subLines as $ln) {
    ogText($img, $ln, 72, $y, 22, ogColor($img, '#cbd5e1'), false, $useTtf, $fontBold, $fontReg);
    $y += 36;
}

$px = 72;
$py = 530;
foreach ($pills as $pill) {
    $w = ogTextWidth($pill, 20, true, $useTtf, $fontBold, $fontReg) + 44;
    ogRoundRect($img, $px, $py, $px + $w, $py + 52, 26, ogColor($img, '#0f172a', 20));
    ogRoundRect($img, $px + 2, $py + 2, $px + $w - 2, $py + 50, 24, ogColor($img, '#1e293b'));
    ogText($img, $pill, $px + 22, $py + 34, 20, ogColor($img, '#e2e8f0'), true, $useTtf, $fontBold, $fontReg);
    $px += $w + 16;
}

header('Content-Type: image/png');
header('Cache-Control: public, max-age=300');
imagepng($img, null, 6);
imagedestroy($img);