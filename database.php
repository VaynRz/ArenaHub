<?php

declare(strict_types=1);

$appConfig = is_file(__DIR__ . '/config.php') ? (array)(require __DIR__ . '/config.php') : [];
$rawEnv = $appConfig['app_env'] ?? (getenv('ARENAHUB_ENV') !== false ? getenv('ARENAHUB_ENV') : '');
$appEnv = strtolower(trim((string)$rawEnv));
if ($appEnv === '') {
    $reqHost = strtolower(trim((string)($_SERVER['HTTP_HOST'] ?? 'localhost')));
    $reqHost = (string)preg_replace('/:\d+$/', '', $reqHost);
    $isLocalHost = in_array($reqHost, ['localhost', '127.0.0.1', '::1', ''], true)
        || str_ends_with($reqHost, '.test')
        || str_ends_with($reqHost, '.local');
    $appEnv = $isLocalHost ? 'local' : 'production';
}
if (!defined('APP_ENV')) {
    define('APP_ENV', $appEnv === 'production' ? 'production' : 'local');
}
if (APP_ENV === 'production') {
    @ini_set('display_errors', '0');
}

if (session_status() === PHP_SESSION_NONE) {
    @ini_set('session.use_strict_mode', '1');
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

date_default_timezone_set('Asia/Jakarta');

if (!headers_sent()) {
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

const MMR_WIN   = 25;
const MMR_LOSS  = -15;
const MMR_DRAW  = 5;
const MMR_FLOOR = 100;

const MIN_ROOM_SLOTS = 2;
const MAX_ROOM_SLOTS = 30;

const ITEMS_PER_PAGE = 12;
const LEADERBOARD_PER_PAGE = 25;

const LOGIN_MAX_FAILS_PER_EMAIL = 5;
const LOGIN_MAX_FAILS_PER_IP    = 50;
const LOGIN_LOCK_SECONDS        = 900;

const LOGIN_ATTEMPTS_DDL = "CREATE TABLE IF NOT EXISTS login_attempts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            email VARCHAR(100) NOT NULL,
            ip_address VARCHAR(45) NOT NULL,
            attempted_at DATETIME NOT NULL,
            INDEX idx_login_attempts_email_ip (email, ip_address, attempted_at),
            INDEX idx_login_attempts_ip (ip_address, attempted_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

const FIELD_MAX = [
    'name'           => 100,
    'email'          => 100,
    'contact'        => 50,
    'role'           => 50,
    'password'       => 72,
    'room_title'     => 150,
    'room_location'  => 150,
    'category_name'  => 50,
    'category_roles' => 255,
    'comment'        => 500,
    'match_notes'    => 500,
    'bio'            => 160,
    'game_nick'      => 50,
];

$db_host = (string)($appConfig['db_host'] ?? (getenv('ARENAHUB_DB_HOST') ?: 'localhost'));
$db_user = (string)($appConfig['db_user'] ?? (getenv('ARENAHUB_DB_USER') ?: 'root'));
$db_pass = (string)($appConfig['db_pass'] ?? (getenv('ARENAHUB_DB_PASS') !== false ? getenv('ARENAHUB_DB_PASS') : ''));
$db_name = (string)($appConfig['db_name'] ?? (getenv('ARENAHUB_DB_NAME') ?: 'arenahub_db'));

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $conn = mysqli_connect($db_host, $db_user, $db_pass);
} catch (mysqli_sql_exception $e) {
    error_log('[ArenaHub] Koneksi MySQL gagal: ' . $e->getMessage());
    http_response_code(500);
    $detail = APP_ENV === 'production' ? '' : ': ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
    die('Koneksi ke layanan database gagal' . $detail . '. Silakan coba beberapa saat lagi.');
}

mysqli_query($conn, "CREATE DATABASE IF NOT EXISTS `$db_name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
mysqli_select_db($conn, $db_name);
mysqli_set_charset($conn, 'utf8mb4');

mysqli_query($conn, "SET time_zone = '" . date('P') . "'");

function getExistingTables(mysqli $conn): array {
    $tables = [];
    $res = mysqli_query($conn, 'SHOW TABLES');
    if ($res) {
        while ($row = mysqli_fetch_row($res)) {
            $tables[] = strtolower((string)$row[0]);
        }
    }
    return $tables;
}

$checkTable = mysqli_query($conn, "SHOW TABLES LIKE 'users'");
$installerLocked = false;
if ($checkTable && mysqli_num_rows($checkTable) === 0) {
    mysqli_query($conn, "SELECT GET_LOCK('arenahub_installer', 15)");
    $installerLocked = true;
    $checkTable = mysqli_query($conn, "SHOW TABLES LIKE 'users'");
}
if ($checkTable && mysqli_num_rows($checkTable) === 0) {
    $tablesBefore = getExistingTables($conn);

    $initQueries = [
        "CREATE TABLE IF NOT EXISTS users (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL,
            email VARCHAR(100) NOT NULL UNIQUE,
            password VARCHAR(255) NOT NULL,
            role ENUM('admin', 'user') NOT NULL DEFAULT 'user',
            fav_role VARCHAR(50) NOT NULL DEFAULT 'Jungler',
            contact_info VARCHAR(50) NOT NULL,
            mmr_points INT NOT NULL DEFAULT 1000,
            avatar VARCHAR(64) NULL DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS categories (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(50) NOT NULL,
            category_type ENUM('Mobile', 'PC', 'Cross-Platform') NOT NULL DEFAULT 'PC',
            default_roles VARCHAR(255) NOT NULL,
            icon_class VARCHAR(60) NOT NULL DEFAULT 'fa-solid fa-trophy',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS rooms (
            id INT AUTO_INCREMENT PRIMARY KEY,
            host_id INT NOT NULL,
            category_id INT NOT NULL,
            title VARCHAR(150) NOT NULL,
            match_datetime DATETIME NOT NULL,
            location_server VARCHAR(150) NOT NULL,
            fee_notes VARCHAR(150) NOT NULL DEFAULT '-',
            max_slots INT NOT NULL DEFAULT 4,
            room_type ENUM('mabar', 'turnamen') NOT NULL DEFAULT 'mabar',
            status ENUM('open', 'full', 'finished', 'cancelled') NOT NULL DEFAULT 'open',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_rooms_host FOREIGN KEY (host_id) REFERENCES users(id) ON DELETE CASCADE,
            CONSTRAINT fk_rooms_category FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS room_slots (
            id INT AUTO_INCREMENT PRIMARY KEY,
            room_id INT NOT NULL,
            player_id INT DEFAULT NULL,
            role_needed VARCHAR(50) NOT NULL,
            team_side ENUM('Tim A', 'Tim B') NOT NULL DEFAULT 'Tim A',
            joined_at TIMESTAMP NULL DEFAULT NULL,
            CONSTRAINT fk_slots_room FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE CASCADE,
            CONSTRAINT fk_slots_player FOREIGN KEY (player_id) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS room_comments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            room_id INT NOT NULL,
            user_id INT NOT NULL,
            message TEXT NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_comments_room FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE CASCADE,
            CONSTRAINT fk_comments_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "CREATE TABLE IF NOT EXISTS match_results (
            id INT AUTO_INCREMENT PRIMARY KEY,
            room_id INT NOT NULL UNIQUE,
            score_team_a INT NOT NULL DEFAULT 0,
            score_team_b INT NOT NULL DEFAULT 0,
            winner_side ENUM('Tim A', 'Tim B', 'Draw') NOT NULL,
            mvp_player_id INT NULL DEFAULT NULL,
            match_notes TEXT,
            completed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_results_room FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE CASCADE,
            CONSTRAINT fk_results_mvp FOREIGN KEY (mvp_player_id) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        LOGIN_ATTEMPTS_DDL,

        "INSERT INTO categories (id, name, category_type, default_roles, icon_class) VALUES
        (1, 'Mobile Legends', 'Mobile', 'Exp Laner, Jungler, Mid Laner, Gold Laner, Roamer', 'fa-solid fa-gamepad'),
        (2, 'Valorant', 'PC', 'Duelist, Initiator, Controller, Sentinel', 'fa-solid fa-crosshairs'),
        (3, 'PUBG Mobile', 'Mobile', 'IGL, Rusher, Sniper, Support', 'fa-solid fa-bullseye'),
        (4, 'Dota 2', 'PC', 'Carry, Midlaner, Offlaner, Soft Support, Hard Support', 'fa-solid fa-headset')"
    ];

    if (APP_ENV !== 'production') {
        $initQueries[] = "INSERT INTO users (id, name, email, password, role, fav_role, contact_info, mmr_points) VALUES
        (1, 'Admin ArenaHub', 'admin@arenahub.id', '$2y$10$92IXUNpkjO0rOQ5byMi.YerDsDxM/63jDEm6IpoBpV7.gTERiOW1e', 'admin', 'All Role', '081200000001', 1550),
        (2, 'Andrean Nur Wahid', 'andrean@unesa.ac.id', '$2y$10$92IXUNpkjO0rOQ5byMi.YerDsDxM/63jDEm6IpoBpV7.gTERiOW1e', 'user', 'Duelist', '081234560250', 1325),
        (3, 'Viandika', 'viandika@unesa.ac.id', '$2y$10$92IXUNpkjO0rOQ5byMi.YerDsDxM/63jDEm6IpoBpV7.gTERiOW1e', 'user', 'Jungler', '081234560084', 1225),
        (4, 'Naufal', 'naufal@unesa.ac.id', '$2y$10$92IXUNpkjO0rOQ5byMi.YerDsDxM/63jDEm6IpoBpV7.gTERiOW1e', 'user', 'Controller', '081234560104', 1150),
        (5, 'Gabriel Renhard Yanengga', 'gabriel@unesa.ac.id', '$2y$10$92IXUNpkjO0rOQ5byMi.YerDsDxM/63jDEm6IpoBpV7.gTERiOW1e', 'user', 'Roamer', '081234560249', 1075)";
        $initQueries[] = "INSERT INTO rooms (id, host_id, category_id, title, match_datetime, location_server, fee_notes, max_slots, room_type, status) VALUES
        (1, 3, 2, 'Scrim Valorant TI 2025 F - Butuh Duelist & Sentinel', DATE_ADD(NOW(), INTERVAL 2 DAY), 'Discord ArenaHub Voice #2', '-', 4, 'mabar', 'open'),
        (2, 2, 1, 'Push Rank Mythic MLBB - Kurang Roamer & Gold Laner', DATE_ADD(NOW(), INTERVAL 1 DAY), 'Discord ArenaHub Voice #1', '-', 4, 'mabar', 'open'),
        (3, 4, 2, 'Scrim Valorant Antar Kelas Teknik Informatika', DATE_SUB(NOW(), INTERVAL 2 DAY), 'Server Singapore - Custom Lobby', '-', 4, 'turnamen', 'finished')";
        $initQueries[] = "INSERT INTO room_slots (room_id, player_id, role_needed, team_side, joined_at) VALUES
        (1, 3, 'Initiator', 'Tim A', NOW()),
        (1, 4, 'Controller', 'Tim A', NOW()),
        (1, NULL, 'Duelist', 'Tim B', NULL),
        (1, NULL, 'Sentinel', 'Tim B', NULL),
        (2, 2, 'Mid Laner', 'Tim A', NOW()),
        (2, 3, 'Jungler', 'Tim A', NOW()),
        (2, NULL, 'Roamer', 'Tim B', NULL),
        (2, NULL, 'Gold Laner', 'Tim B', NULL),
        (3, 4, 'Controller', 'Tim A', NOW()),
        (3, 2, 'Duelist', 'Tim A', NOW()),
        (3, 3, 'Initiator', 'Tim B', NOW()),
        (3, 5, 'Sentinel', 'Tim B', NOW())";
        $initQueries[] = "INSERT INTO room_comments (room_id, user_id, message) VALUES
        (1, 3, 'Lobby custom sudah dibuat, masuk voice Discord 10 menit sebelum map veto ya.'),
        (1, 4, 'Siap kapten, mic dan koneksi aman. Map pertama Ascent!')";
        $initQueries[] = "INSERT INTO match_results (room_id, score_team_a, score_team_b, winner_side, mvp_player_id, match_notes) VALUES
        (3, 13, 10, 'Tim A', 2, 'Scrim sengit di map Ascent! Clutch 1v2 di ronde terakhir mengamankan kemenangan Tim A.')";
    }

    try {
        foreach ($initQueries as $q) {
            mysqli_query($conn, $q);
        }
    } catch (mysqli_sql_exception $e) {
        mysqli_query($conn, 'SET FOREIGN_KEY_CHECKS = 0');
        foreach (array_diff(getExistingTables($conn), $tablesBefore) as $createdTable) {
            mysqli_query($conn, "DROP TABLE IF EXISTS `$createdTable`");
        }
        mysqli_query($conn, 'SET FOREIGN_KEY_CHECKS = 1');

        http_response_code(500);
        error_log('[ArenaHub] Instalasi DB gagal: ' . $e->getMessage()); die('Instalasi database otomatis gagal' . (APP_ENV === 'production' ? '' : ': ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8')) . '. Silakan muat ulang halaman setelah masalahnya diperbaiki.');
    }
}
if ($installerLocked) {
    mysqli_query($conn, "SELECT RELEASE_LOCK('arenahub_installer')");
}

function upgradeSchema(mysqli $conn): void {
    $existingTables = getExistingTables($conn);
    if (!in_array('login_attempts', $existingTables, true)) {
        mysqli_query($conn, LOGIN_ATTEMPTS_DDL);
    }
    if (in_array('users', $existingTables, true) && !in_array('password_resets', $existingTables, true)) {

        mysqli_query($conn, "CREATE TABLE IF NOT EXISTS password_resets (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            code_hash VARCHAR(255) NOT NULL,
            attempts TINYINT NOT NULL DEFAULT 0,
            expires_at DATETIME NOT NULL,
            used_at DATETIME NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_password_resets_user (user_id, created_at),
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }
    if (in_array('users', $existingTables, true)) {

        $bioColumn = mysqli_query($conn, "SHOW COLUMNS FROM users LIKE 'bio'");
        if ($bioColumn && mysqli_num_rows($bioColumn) === 0) {
            mysqli_query($conn, "ALTER TABLE users ADD COLUMN bio VARCHAR(160) NOT NULL DEFAULT '' AFTER contact_info");
        }
        $nickColumn = mysqli_query($conn, "SHOW COLUMNS FROM users LIKE 'game_nick'");
        if ($nickColumn && mysqli_num_rows($nickColumn) === 0) {
            mysqli_query($conn, "ALTER TABLE users ADD COLUMN game_nick VARCHAR(50) NOT NULL DEFAULT '' AFTER bio");
        }
        $avatarColumn = mysqli_query($conn, "SHOW COLUMNS FROM users LIKE 'avatar'");
        if ($avatarColumn && mysqli_num_rows($avatarColumn) === 0) {
            try {
                mysqli_query($conn, "ALTER TABLE users ADD COLUMN avatar VARCHAR(64) NULL DEFAULT NULL");
            } catch (mysqli_sql_exception $e) {
                $recheckAvatar = mysqli_query($conn, "SHOW COLUMNS FROM users LIKE 'avatar'");
                if (!$recheckAvatar || mysqli_num_rows($recheckAvatar) === 0) {
                    throw $e;
                }
            }
        }
    }
    if (!in_array('match_results', $existingTables, true)) {
        return;
    }
    $mvpColumn = mysqli_query($conn, "SHOW COLUMNS FROM match_results LIKE 'mvp_player_id'");
    if ($mvpColumn && mysqli_num_rows($mvpColumn) === 0) {
        try {
            mysqli_query(
                $conn,
                "ALTER TABLE match_results
                    ADD COLUMN mvp_player_id INT NULL DEFAULT NULL AFTER winner_side,
                    ADD CONSTRAINT fk_results_mvp FOREIGN KEY (mvp_player_id) REFERENCES users(id) ON DELETE SET NULL"
            );
        } catch (mysqli_sql_exception $e) {
            $recheck = mysqli_query($conn, "SHOW COLUMNS FROM match_results LIKE 'mvp_player_id'");
            if (!$recheck || mysqli_num_rows($recheck) === 0) {
                throw $e;
            }
        }
    }
}

try {
    upgradeSchema($conn);
} catch (mysqli_sql_exception $e) {
    http_response_code(500);
    error_log('[ArenaHub] Upgrade DB gagal: ' . $e->getMessage()); die('Pembaruan struktur database gagal' . (APP_ENV === 'production' ? '' : ': ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8')) . '. Silakan muat ulang halaman setelah masalahnya diperbaiki.');
}

function e(?string $value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function initialOf(?string $name): string {
    $name = trim((string)($name ?? ''));
    if ($name === '') {
        return '?';
    }
    if (function_exists('mb_substr') && function_exists('mb_strtoupper')) {
        return mb_strtoupper(mb_substr($name, 0, 1, 'UTF-8'), 'UTF-8');
    }
    return strtoupper(substr($name, 0, 1));
}

function getTierBadge(int $mmr): array {
    if ($mmr >= 1500) {
        return [
            'tier'   => 'Mythic / Pro',
            'bg'     => 'bg-purple-500/20',
            'text'   => 'text-purple-300',
            'border' => 'border-purple-500/40',
            'icon'   => 'fa-solid fa-crown text-purple-400'
        ];
    } elseif ($mmr >= 1200) {
        return [
            'tier'   => 'Gold',
            'bg'     => 'bg-amber-500/20',
            'text'   => 'text-amber-300',
            'border' => 'border-amber-500/40',
            'icon'   => 'fa-solid fa-medal text-amber-400'
        ];
    } elseif ($mmr >= 1000) {
        return [
            'tier'   => 'Silver',
            'bg'     => 'bg-slate-400/20',
            'text'   => 'text-slate-200',
            'border' => 'border-slate-400/40',
            'icon'   => 'fa-solid fa-shield-halved text-slate-300'
        ];
    }
    return [
        'tier'   => 'Bronze',
        'bg'     => 'bg-orange-700/20',
        'text'   => 'text-orange-300',
        'border' => 'border-orange-600/40',
        'icon'   => 'fa-solid fa-award text-orange-400'
    ];
}

if (!defined('DISCORD_VOICE_URL')) {
    define('DISCORD_VOICE_URL', 'https://discord.gg/8EvY64gfK');
}
if (!defined('ROLE_FLEX')) {
    define('ROLE_FLEX', 'Flex / All Role');
}

function isFlexibleRole(string $role): bool {
    $norm = strtolower(trim($role));
    return in_array($norm, ['flex', 'flex / all role', 'all role', 'bebas', 'any', 'any role'], true);
}

function findLocalAsset(string $baseRelPath, array $exts = ['jpg', 'jpeg', 'png', 'webp', 'svg']): ?string {
    foreach ($exts as $ext) {
        $rel = $baseRelPath . '.' . $ext;
        $abs = __DIR__ . '/' . $rel;
        if (is_file($abs)) {
            return $rel . '?v=' . (int)@filemtime($abs);
        }
    }
    return null;
}

function getHeroBannerPath(): ?string {
    return findLocalAsset('assets/img/hero-banner', ['jpg', 'jpeg', 'png', 'webp']);
}

function getGameCoverSlug(string $categoryName): string {
    $n = strtolower(trim($categoryName));
    if (str_contains($n, 'mobile legend') || str_contains($n, 'mlbb')) { return 'mlbb'; }
    if (str_contains($n, 'valorant')) { return 'valorant'; }
    if (str_contains($n, 'pubg')) { return 'pubg'; }
    if (str_contains($n, 'dota')) { return 'dota2'; }
    $slug = trim((string)preg_replace('/[^a-z0-9]+/', '-', $n), '-');
    return $slug !== '' ? $slug : 'default';
}

function getGameCoverPath(string $categoryName): ?string {
    $slug = getGameCoverSlug($categoryName);
    $found = findLocalAsset('assets/img/games/' . $slug, ['jpg', 'jpeg', 'png', 'webp']);
    if ($found !== null) {
        return $found;
    }
    return findLocalAsset('assets/img/games/default', ['jpg', 'jpeg', 'png', 'webp']);
}

function getRoleOptionsFromDb(mysqli $conn): array {
    $options = ['Semua Game' => [ROLE_FLEX]];
    $res = mysqli_query($conn, "SELECT name, default_roles FROM categories ORDER BY id ASC");
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            $catName = trim((string)$row['name']);
            $rolesRaw = explode(',', (string)$row['default_roles']);
            $cleanRoles = [];
            foreach ($rolesRaw as $r) {
                $rt = trim($r);
                if ($rt !== '') {
                    $cleanRoles[] = $rt;
                }
            }
            if ($catName !== '' && count($cleanRoles) > 0) {
                $options[$catName] = $cleanRoles;
            }
        }
    }
    if (count($options) <= 1) {
        $options = array_merge($options, [
            'Mobile Legends' => ['Exp Laner', 'Jungler', 'Mid Laner', 'Gold Laner', 'Roamer'],
            'Valorant'       => ['Duelist', 'Initiator', 'Controller', 'Sentinel'],
            'PUBG Mobile'    => ['IGL', 'Rusher', 'Sniper', 'Support'],
            'Dota 2'         => ['Carry', 'Midlaner', 'Offlaner', 'Soft Support', 'Hard Support'],
        ]);
    }
    return $options;
}

function flattenRoleOptions(array $roleOptions): array {
    $names = [];
    foreach ($roleOptions as $roles) {
        foreach ($roles as $role) {
            $names[(string)$role] = true;
        }
    }
    return array_map('strval', array_keys($names));
}

function normalizeRoleList(string $raw): array {
    $roles = [];
    foreach (explode(',', $raw) as $part) {
        $role = trim((string)preg_replace('/\s+/u', ' ', $part));
        if ($role === '') {
            continue;
        }
        $key = function_exists('mb_strtolower') ? mb_strtolower($role, 'UTF-8') : strtolower($role);
        if (!isset($roles[$key])) {
            $roles[$key] = $role;
        }
    }
    return array_values($roles);
}

function getMmrDelta(string $winnerSide, string $playerSide): int {
    if ($winnerSide === 'Draw') {
        return MMR_DRAW;
    }
    return $playerSide === $winnerSide ? MMR_WIN : MMR_LOSS;
}

function countFilledSlots(array $slots): int {
    $filled = 0;
    foreach ($slots as $slot) {
        if (($slot['player_id'] ?? null) !== null) {
            $filled++;
        }
    }
    return $filled;
}

function matchAwardsMmr(array $teamASlots, array $teamBSlots): bool {
    return countFilledSlots($teamASlots) > 0 && countFilledSlots($teamBSlots) > 0;
}

function inputString(array $source, string $key, string $default = ''): string {
    $value = $source[$key] ?? null;
    if (!is_string($value)) {
        return $default;
    }
    $value = trim($value);
    return preg_match('//u', $value) === 1 ? $value : $default;
}

function inputInt(array $source, string $key): int {
    return preg_match('/^[0-9]{1,10}$/', inputString($source, $key)) === 1 ? (int)inputString($source, $key) : 0;
}

function inputRaw(array $source, string $key): string {
    $value = $source[$key] ?? '';
    return is_string($value) ? $value : '';
}

function textLength(string $value): int {
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
}

function escapeLike(string $value): string {
    return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
}

function parseMatchDatetime(string $input): ?string {
    $input = trim($input);

    $input = preg_replace('/\s+/', ' ', $input) ?? $input;
    $formats = ['Y-m-d\TH:i', 'Y-m-d\TH:i:s', 'Y-m-d H:i', 'j/n/Y H:i', 'j-n-Y H:i', 'j/n/Y G:i', 'j-n-Y G:i', 'j/n/Y G.i', 'j-n-Y G.i'];
    foreach ($formats as $format) {
        $dt = DateTime::createFromFormat('!' . $format, $input);
        $errors = DateTime::getLastErrors();
        $clean = $errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0);
        if ($dt !== false && $clean) {
            $year = (int)$dt->format('Y');
            return ($year >= 2000 && $year <= 2100) ? $dt->format('Y-m-d H:i:s') : null;
        }
    }
    return null;
}

function isRoomLocked(string $status): bool {
    return in_array($status, ['finished', 'cancelled'], true);
}

function isDuplicateKeyError(Throwable $e): bool {
    return $e instanceof mysqli_sql_exception && (int)$e->getCode() === 1062;
}

function isLocalRequest(): bool {
    return in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
}

function timeUntilLabel(string $matchDatetime): string {
    $timestamp = strtotime($matchDatetime);
    if ($timestamp === false) {
        return '';
    }
    $diff = $timestamp - time();
    if ($diff <= 0) {
        return 'Sudah dimulai';
    }
    if ($diff < 60) {
        return 'Mulai sebentar lagi';
    }
    if ($diff < 3600) {
        return 'Mulai ' . intdiv($diff, 60) . ' menit lagi';
    }
    if ($diff < 86400) {
        return 'Mulai ' . intdiv($diff, 3600) . ' jam lagi';
    }
    $days = intdiv($diff, 86400);
    return $days < 30 ? 'Mulai ' . $days . ' hari lagi' : 'Mulai lebih dari sebulan lagi';
}

function getPageNumber(array $source, int $totalPages): int {
    $page = inputInt($source, 'page');
    return max(1, min($page > 0 ? $page : 1, max(1, $totalPages)));
}

function buildPageUrl(string $baseFile, array $query, int $page): string {
    unset($query['page']);
    if ($page > 1) {
        $query['page'] = $page;
    }
    $queryString = http_build_query($query);
    return $baseFile . ($queryString !== '' ? '?' . $queryString : '');
}

function renderPagination(int $page, int $totalPages, string $baseFile, array $query = []): string {
    if ($totalPages <= 1) {
        return '';
    }

    $linkClass = 'px-3 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 border border-slate-800 text-slate-300 text-xs font-semibold transition';
    $html = '<nav class="mt-8 flex flex-wrap items-center justify-center gap-1.5" aria-label="Navigasi halaman">';

    if ($page > 1) {
        $html .= '<a href="' . e(buildPageUrl($baseFile, $query, $page - 1)) . '" class="' . $linkClass . '" rel="prev"><i class="fa-solid fa-angle-left mr-1"></i>Sebelumnya</a>';
    }

    $lastShown = 0;
    for ($i = 1; $i <= $totalPages; $i++) {
        if ($i !== 1 && $i !== $totalPages && abs($i - $page) > 2) {
            continue;
        }
        if ($i - $lastShown > 1) {
            $html .= '<span class="px-1.5 text-xs text-slate-500">&hellip;</span>';
        }
        if ($i === $page) {
            $html .= '<span class="px-3 py-1.5 rounded-lg bg-blue-600 border border-blue-500 text-white text-xs font-bold font-mono-num" aria-current="page">' . $i . '</span>';
        } else {
            $html .= '<a href="' . e(buildPageUrl($baseFile, $query, $i)) . '" class="' . $linkClass . ' font-mono-num">' . $i . '</a>';
        }
        $lastShown = $i;
    }

    if ($page < $totalPages) {
        $html .= '<a href="' . e(buildPageUrl($baseFile, $query, $page + 1)) . '" class="' . $linkClass . '" rel="next">Berikutnya<i class="fa-solid fa-angle-right ml-1"></i></a>';
    }

    return $html . '</nav>';
}

function csrfToken(): string {
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrfField(): string {
    return '<input type="hidden" name="csrf_token" value="' . e(csrfToken()) . '">';
}

function verifyCsrfToken(): bool {
    $sent = $_POST['csrf_token'] ?? '';
    $known = $_SESSION['csrf_token'] ?? '';
    return is_string($sent) && is_string($known) && $known !== '' && hash_equals($known, $sent);
}

function requireCsrf(string $redirectTo): void {
    if (!verifyCsrfToken()) {
        setFlash('error', 'Sesi formulir tidak valid atau sudah kedaluwarsa. Silakan muat ulang halaman lalu coba lagi.');
        header('Location: ' . $redirectTo);
        exit;
    }
}

function isLoggedIn(): bool {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

function isAdmin(): bool {
    return isLoggedIn() && (($_SESSION['user_role'] ?? '') === 'admin');
}

function startUserSession(array $user): void {
    session_regenerate_id(true);
    unset($_SESSION['csrf_token']);
    $_SESSION['user_id'] = (int)$user['id'];
    $_SESSION['user_name'] = (string)$user['name'];
    $_SESSION['user_role'] = (string)$user['role'];
    $_SESSION['user_fav_role'] = (string)$user['fav_role'];
    $_SESSION['user_mmr'] = (int)$user['mmr_points'];
}

function getCurrentUser(mysqli $conn): ?array {
    if (!isLoggedIn()) {
        return null;
    }
    $uid = (int)$_SESSION['user_id'];
    $stmt = mysqli_prepare($conn, "SELECT id, name, email, role, fav_role, contact_info, bio, game_nick, mmr_points, created_at FROM users WHERE id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, "i", $uid);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $user = mysqli_fetch_assoc($res);
    mysqli_stmt_close($stmt);

    if ($user) {
        $_SESSION['user_name'] = $user['name'];
        $_SESSION['user_role'] = $user['role'];
        $_SESSION['user_fav_role'] = $user['fav_role'];
        $_SESSION['user_mmr'] = (int)$user['mmr_points'];
        return $user;
    }

    unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['user_role'], $_SESSION['user_fav_role'], $_SESSION['user_mmr']);
    return null;
}

function requireLogin(): void {
    global $conn;
    if (isLoggedIn() && $conn instanceof mysqli) {
        getCurrentUser($conn);
    }
    if (!isLoggedIn()) {
        setFlash('error', 'Silakan masuk terlebih dahulu untuk mengakses halaman tersebut.');
        header('Location: login.php');
        exit;
    }
}

function requireAdmin(): void {
    requireLogin();
    if (!isAdmin()) {
        setFlash('error', 'Akses ditolak! Halaman tersebut khusus untuk Administrator.');
        header('Location: index.php');
        exit;
    }
}

function getClientIp(): string {
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    return filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : 'unknown';
}

function loginAttemptKey(string $email): string {
    $email = trim($email);
    if (function_exists('mb_strtolower') && function_exists('mb_substr')) {
        return mb_substr(mb_strtolower($email, 'UTF-8'), 0, FIELD_MAX['email'], 'UTF-8');
    }
    return substr(strtolower($email), 0, FIELD_MAX['email']);
}

function isLoginThrottled(mysqli $conn, string $email): bool {
    $ip = getClientIp();
    $key = loginAttemptKey($email);
    $since = date('Y-m-d H:i:s', time() - LOGIN_LOCK_SECONDS);

    $stmtIp = mysqli_prepare($conn, "SELECT COUNT(*) AS c FROM login_attempts WHERE ip_address = ? AND email NOT LIKE 'rl:%' AND attempted_at >= ?");
    mysqli_stmt_bind_param($stmtIp, "ss", $ip, $since);
    mysqli_stmt_execute($stmtIp);
    $failsByIp = (int)(mysqli_fetch_assoc(mysqli_stmt_get_result($stmtIp))['c'] ?? 0);
    mysqli_stmt_close($stmtIp);

    $stmtEmail = mysqli_prepare($conn, "SELECT COUNT(*) AS c FROM login_attempts WHERE ip_address = ? AND email = ? AND attempted_at >= ?");
    mysqli_stmt_bind_param($stmtEmail, "sss", $ip, $key, $since);
    mysqli_stmt_execute($stmtEmail);
    $failsByEmail = (int)(mysqli_fetch_assoc(mysqli_stmt_get_result($stmtEmail))['c'] ?? 0);
    mysqli_stmt_close($stmtEmail);

    return $failsByIp >= LOGIN_MAX_FAILS_PER_IP || $failsByEmail >= LOGIN_MAX_FAILS_PER_EMAIL;
}

function recordLoginFailure(mysqli $conn, string $email): void {
    $ip = getClientIp();
    $key = loginAttemptKey($email);
    $now = date('Y-m-d H:i:s');
    $expired = date('Y-m-d H:i:s', time() - 86400);

    $stmtIns = mysqli_prepare($conn, "INSERT INTO login_attempts (email, ip_address, attempted_at) VALUES (?, ?, ?)");
    mysqli_stmt_bind_param($stmtIns, "sss", $key, $ip, $now);
    mysqli_stmt_execute($stmtIns);
    mysqli_stmt_close($stmtIns);

    $stmtDel = mysqli_prepare($conn, "DELETE FROM login_attempts WHERE attempted_at < ?");
    mysqli_stmt_bind_param($stmtDel, "s", $expired);
    mysqli_stmt_execute($stmtDel);
    mysqli_stmt_close($stmtDel);
}

function clearLoginFailures(mysqli $conn, string $email): void {
    $ip = getClientIp();
    $key = loginAttemptKey($email);
    $stmt = mysqli_prepare($conn, "DELETE FROM login_attempts WHERE ip_address = ? AND email = ?");
    mysqli_stmt_bind_param($stmt, "ss", $ip, $key);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
}

function setFlash(string $type, string $message): void {
    $_SESSION['flash'] = [
        'type'    => $type,
        'message' => $message
    ];
}

function getFlash(): ?array {
    if (!isset($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

function syncRoomStatus(mysqli $conn, int $room_id): void {
    $stmt = mysqli_prepare($conn, "SELECT status FROM rooms WHERE id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, "i", $room_id);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $room = mysqli_fetch_assoc($res);
    mysqli_stmt_close($stmt);

    if (!$room || in_array($room['status'], ['finished', 'cancelled'], true)) {
        return;
    }

    $stmtCount = mysqli_prepare($conn, "SELECT COUNT(*) AS empty_count FROM room_slots WHERE room_id = ? AND player_id IS NULL");
    mysqli_stmt_bind_param($stmtCount, "i", $room_id);
    mysqli_stmt_execute($stmtCount);
    $resCount = mysqli_stmt_get_result($stmtCount);
    $rowCount = mysqli_fetch_assoc($resCount);
    mysqli_stmt_close($stmtCount);

    $emptySlots = (int)($rowCount['empty_count'] ?? 0);
    $newStatus = ($emptySlots === 0) ? 'full' : 'open';

    $stmtUpd = mysqli_prepare($conn, "UPDATE rooms SET status = ? WHERE id = ?");
    mysqli_stmt_bind_param($stmtUpd, "si", $newStatus, $room_id);
    mysqli_stmt_execute($stmtUpd);
    mysqli_stmt_close($stmtUpd);
}

function isProductionEnv(): bool {
    return defined('APP_ENV') && APP_ENV === 'production';
}

function safeSubstr(string $text, int $start, ?int $length = null): string {
    if (function_exists('mb_substr')) {
        return $length === null ? mb_substr($text, $start, null, 'UTF-8') : mb_substr($text, $start, $length, 'UTF-8');
    }
    return $length === null ? substr($text, $start) : substr($text, $start, $length);
}

function safeStripos(string $haystack, string $needle): int|false {
    if (function_exists('mb_stripos')) {
        return mb_stripos($haystack, $needle, 0, 'UTF-8');
    }
    return stripos($haystack, $needle);
}

function isReservedDisplayName(string $name): bool {
    $norm = strtolower(trim((string)preg_replace('/\s+/', ' ', $name)));
    foreach (['admin', 'administrator', 'moderator', 'official arenahub', 'arenahub official'] as $word) {
        if ($norm === $word || str_contains($norm, $word)) {
            return true;
        }
    }
    return false;
}

function checkActionRateLimit(mysqli $conn, string $bucket, int $maxHits, int $windowSec): bool {
    $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
    $key = substr('rl:' . $bucket, 0, 100);
    $stmtCnt = mysqli_prepare(
        $conn,
        "SELECT COUNT(*) AS c FROM login_attempts WHERE email = ? AND ip_address = ? AND attempted_at >= DATE_SUB(NOW(), INTERVAL ? SECOND)"
    );
    mysqli_stmt_bind_param($stmtCnt, "ssi", $key, $ip, $windowSec);
    mysqli_stmt_execute($stmtCnt);
    $rowCnt = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtCnt));
    mysqli_stmt_close($stmtCnt);
    if ((int)($rowCnt['c'] ?? 0) >= $maxHits) {
        return false;
    }
    $stmtIns = mysqli_prepare($conn, "INSERT INTO login_attempts (email, ip_address, attempted_at) VALUES (?, ?, NOW())");
    mysqli_stmt_bind_param($stmtIns, "ss", $key, $ip);
    mysqli_stmt_execute($stmtIns);
    mysqli_stmt_close($stmtIns);
    return true;
}

require_once __DIR__ . '/features.php';