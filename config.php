<?php
declare(strict_types=1);

/** Fallback fungsi mbstring agar aplikasi tetap berjalan bila ekstensi mbstring belum aktif di hosting. */
if (!function_exists('mb_strlen')) {
    function mb_strlen(string $string, ?string $encoding = null): int
    {
        $chars = @preg_split('//u', $string, -1, PREG_SPLIT_NO_EMPTY);
        return is_array($chars) ? count($chars) : strlen($string);
    }
}

if (!function_exists('mb_substr')) {
    function mb_substr(string $string, int $start, ?int $length = null, ?string $encoding = null): string
    {
        $chars = @preg_split('//u', $string, -1, PREG_SPLIT_NO_EMPTY);
        if (!is_array($chars)) {
            $res = $length === null ? substr($string, $start) : substr($string, $start, $length);
            return $res === false ? '' : $res;
        }
        return implode('', array_slice($chars, $start, $length));
    }
}

if (!function_exists('mb_strtoupper')) {
    function mb_strtoupper(string $string, ?string $encoding = null): string
    {
        return strtoupper($string);
    }
}

if (!function_exists('mb_strtolower')) {
    function mb_strtolower(string $string, ?string $encoding = null): string
    {
        return strtolower($string);
    }
}

/** Muat konfigurasi dari file .env lokal tanpa ketergantungan library eksternal. */
function load_env_file(string $path): void
{
    if (!is_file($path) || !is_readable($path)) {
        return;
    }
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return;
    }
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || strpos($line, '#') === 0) {
            continue;
        }
        $pos = strpos($line, '=');
        if ($pos === false) {
            continue;
        }
        $key = trim(substr($line, 0, $pos));
        $val = trim(substr($line, $pos + 1));
        if ($key === '') {
            continue;
        }
        if ((substr($val, 0, 1) === '"' && substr($val, -1) === '"') || (substr($val, 0, 1) === "'" && substr($val, -1) === "'")) {
            $val = substr($val, 1, -1);
        }
        if (getenv($key) === false && !array_key_exists($key, $_ENV)) {
            $_ENV[$key] = $val;
            putenv($key . '=' . $val);
        }
    }
}

function env_val(string $key, string $default = ''): string
{
    $v = $_ENV[$key] ?? getenv($key);
    if ($v === false || $v === null) {
        return $default;
    }
    return (string)$v;
}

load_env_file(__DIR__ . '/.env');

$appTimezone = env_val('APP_TIMEZONE', 'Asia/Jakarta');
if (!@date_default_timezone_set($appTimezone)) {
    date_default_timezone_set('Asia/Jakarta');
}

if (!headers_sent()) {
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

$isHttps = (
    (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443)
    || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https')
);
$secureCookie = $isHttps || env_val('APP_SECURE_COOKIE', '0') === '1';

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $secureCookie,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

$host = env_val('DB_HOST', 'localhost');
$port = env_val('DB_PORT', '3306');
$db   = env_val('DB_NAME', 'parkir_kampus');
$user = env_val('DB_USER', 'root');
$pass = env_val('DB_PASS', '');

try {
    $pdo = new PDO(
        "mysql:host={$host};port={$port};dbname={$db};charset=utf8mb4",
        $user,
        $pass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
    $tzOffset = date('P');
    if (preg_match('/^[+-]\d{2}:\d{2}$/', $tzOffset)) {
        $pdo->exec("SET time_zone = '{$tzOffset}'");
    }
} catch (PDOException $e) {
    http_response_code(500);
    if (is_json_request()) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'message' => 'Koneksi database gagal.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    exit('Koneksi database gagal. Aktifkan MySQL dan periksa konfigurasi database terlebih dahulu.');
}

require_once __DIR__ . '/classes/Domain.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function is_json_request(): bool
{
    $accept = (string)($_SERVER['HTTP_ACCEPT'] ?? '');
    $xhr = (string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '');
    return stripos($accept, 'application/json') !== false || strcasecmp($xhr, 'XMLHttpRequest') === 0;
}

function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e($_SESSION['csrf_token']) . '">';
}

function verify_csrf(): void
{
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        http_response_code(419);
        if (is_json_request()) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'ok' => false,
                'message' => 'Token keamanan kedaluwarsa. Muat ulang halaman lalu coba lagi.',
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        exit('Permintaan tidak valid. Silakan muat ulang halaman dan coba lagi.');
    }
}

function force_logout_session(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            (bool)$params['secure'],
            (bool)$params['httponly']
        );
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

function sanitize_next_url(?string $next): string
{
    $next = trim((string)$next);
    if ($next === '' || strlen($next) > 255) {
        return '';
    }
    if (strpos($next, '://') !== false || strpos($next, '//') === 0 || strpos($next, "\r") !== false || strpos($next, "\n") !== false) {
        return '';
    }
    if (!preg_match('/^[a-zA-Z0-9_.-]+\.php(\?[a-zA-Z0-9_=&%.-]*)?$/', $next)) {
        return '';
    }
    return $next;
}

function current_account(): UserAccount
{
    return UserAccountFactory::create(
        (int)($_SESSION['user_id'] ?? 0),
        (string)($_SESSION['full_name'] ?? 'Pengguna'),
        (string)($_SESSION['role'] ?? 'petugas')
    );
}

function require_login(): void
{
    global $pdo;
    $userId = (int)($_SESSION['user_id'] ?? 0);

    $validUser = null;
    if ($userId > 0) {
        static $checkedUserId = null;
        static $cachedUser = null;
        if ($checkedUserId === $userId) {
            $validUser = $cachedUser;
        } else {
            $stmt = $pdo->prepare('SELECT id, full_name, username, role, is_active FROM users WHERE id = ? LIMIT 1');
            $stmt->execute([$userId]);
            $row = $stmt->fetch();
            $checkedUserId = $userId;
            $cachedUser = ($row && (int)$row['is_active'] === 1) ? $row : null;
            $validUser = $cachedUser;
        }
    }

    if (!$validUser) {
        if ($userId > 0) {
            force_logout_session();
        }
        if (is_json_request()) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'ok' => false,
                'message' => 'Sesi login telah berakhir atau akun dinonaktifkan. Silakan masuk kembali.',
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $target = 'login.php';
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
            $script = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
            $qs = (string)($_SERVER['QUERY_STRING'] ?? '');
            $candidate = $script . ($qs !== '' ? '?' . $qs : '');
            $safeNext = sanitize_next_url($candidate);
            if ($safeNext !== '' && $script !== 'login.php' && $script !== 'logout.php') {
                $target .= '?next=' . urlencode($safeNext);
            }
        }
        header('Location: ' . $target);
        exit;
    }

    $_SESSION['full_name'] = (string)$validUser['full_name'];
    $_SESSION['username'] = (string)$validUser['username'];
    $_SESSION['role'] = (string)$validUser['role'];
}

function require_staff(): void
{
    require_login();
    if (!current_account()->isStaff()) {
        if (is_json_request()) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'message' => 'Akses ditolak. Fitur ini khusus admin dan petugas parkir.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        header('Location: member.php');
        exit;
    }
}

function require_member(): void
{
    require_login();
    if (!current_account()->canManageOwnVehicles()) {
        header('Location: index.php');
        exit;
    }
}

function require_admin(): void
{
    require_login();
    if (!current_account()->canManageUsers()) {
        if (is_json_request()) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'message' => 'Akses ditolak. Halaman ini khusus administrator.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        http_response_code(403);
        exit('Akses ditolak. Halaman ini hanya dapat dibuka oleh admin.');
    }
}

function flash(string $message, string $type = 'success'): void
{
    $_SESSION['flash'] = ['message' => $message, 'type' => $type];
}

function take_flash(): ?array
{
    if (empty($_SESSION['flash'])) {
        return null;
    }
    $f = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $f;
}

function get_all_settings(PDO $pdo): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $cache = [];
    try {
        $rows = $pdo->query('SELECT setting_key, setting_value FROM settings')->fetchAll();
        foreach ($rows as $r) {
            $cache[(string)$r['setting_key']] = (string)($r['setting_value'] ?? '');
        }
    } catch (Throwable $e) {
        // Fallback jika tabel settings belum tersedia
    }
    return $cache;
}

function get_setting(PDO $pdo, string $key, string $default = ''): string
{
    $all = get_all_settings($pdo);
    return array_key_exists($key, $all) && $all[$key] !== '' ? $all[$key] : $default;
}

function format_tanggal_id(?string $datetime = null, bool $withTime = false): string
{
    $ts = $datetime ? strtotime($datetime) : time();
    if ($ts === false) {
        return '—';
    }
    $months = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];
    $day = date('d', $ts);
    $month = $months[(int)date('n', $ts)] ?? date('F', $ts);
    $year = date('Y', $ts);
    $base = $day . ' ' . $month . ' ' . $year;
    return $withTime ? ($base . ' ' . date('H:i', $ts)) : $base;
}

function csv_safe($value): string
{
    $s = (string)($value ?? '');
    if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
        return "'" . $s;
    }
    return $s;
}

function rupiah($amount): string
{
    return 'Rp ' . number_format((float)$amount, 0, ',', '.');
}

function page_header(string $title, string $active = 'dashboard'): void
{
    global $pdo;
    $name = $_SESSION['full_name'] ?? 'Pengguna';
    $account = current_account();
    $role = $account->getLabel();
    $homeUrl = $account->canManageUsers() ? 'index.php' : ($account->isStaff() ? 'scan_qr.php' : 'member.php');
    $flash = take_flash();
    $campusName = get_setting($pdo, 'campus_name', 'Universitas Buana Perjuangan Karawang');
    $systemName = get_setting($pdo, 'system_name', 'Parkir Kampus UBP');

    $pendingApprovals = 0;
    if ($account->canManageUsers()) {
        try {
            $pendingApprovals = (int)$pdo->query(
                "SELECT COUNT(*) FROM vehicles v JOIN users u ON u.id = v.owner_user_id WHERE v.approval_status = 'pending'"
            )->fetchColumn();
        } catch (Throwable $e) {
            $pendingApprovals = 0;
        }
    }

    echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>' . e($title) . ' | ' . e($systemName) . '</title><link rel="stylesheet" href="pages/style.css"></head><body>';
    echo '<aside class="sidebar"><a class="brand" href="' . e($homeUrl) . '"><img src="pages/logo-ubp.jpg" alt="Logo UBP"><span><b>Parkir Kampus</b><small>UBP Karawang</small></span></a>';
    echo '<div class="side-label">' . ($account->canManageUsers() ? 'MONITORING &amp; POS' : ($account->isStaff() ? 'POS OPERASIONAL' : 'MENU UTAMA')) . '</div><nav class="nav" aria-label="Navigasi utama">';
    if ($account->canManageUsers()) {
        $items = [
            'dashboard' => ['index.php', '▦', 'Dashboard Monitoring'],
            'scan' => ['scan_qr.php', '◎', 'Scan QR (Gerbang)'],
            'reports' => ['reports.php', '▤', 'Laporan Parkir'],
        ];
    } elseif ($account->isStaff()) {
        $items = [
            'scan' => ['scan_qr.php', '◎', 'Pos Scan QR'],
            'dashboard' => ['index.php', '▦', 'Pos Parkir Manual'],
            'reports' => ['reports.php', '▤', 'Rekap Operasional'],
        ];
    } else {
        $items = [
            'member' => ['member.php', '▦', 'Kartu & Kendaraan Saya'],
            'profile' => ['profile.php', '♙', 'Profil & Kata Sandi'],
        ];
    }
    foreach ($items as $key => $it) {
        echo '<a class="nav-link ' . ($active === $key ? 'active' : '') . '" href="' . e($it[0]) . '"><span class="nav-icon">' . $it[1] . '</span><span>' . e($it[2]) . '</span></a>';
    }
    if ($account->canManageUsers()) {
        echo '<div class="side-label">ADMINISTRASI</div>';
        $badgeHtml = $pendingApprovals > 0 ? '<span class="nav-badge" aria-label="' . $pendingApprovals . ' menunggu approval">' . $pendingApprovals . '</span>' : '';
        echo '<a class="nav-link ' . ($active === 'approvals' ? 'active' : '') . '" href="approvals.php"><span class="nav-icon">✓</span><span>Approval Kendaraan</span>' . $badgeHtml . '</a>';
        echo '<a class="nav-link ' . ($active === 'users' ? 'active' : '') . '" href="users.php"><span class="nav-icon">♙</span><span>Kelola Pengguna</span></a>';
        echo '<a class="nav-link ' . ($active === 'areas' ? 'active' : '') . '" href="areas.php"><span class="nav-icon">◫</span><span>Area Parkir</span></a>';
        echo '<a class="nav-link ' . ($active === 'logs' ? 'active' : '') . '" href="activity_logs.php"><span class="nav-icon">☰</span><span>Log Aktivitas</span></a>';
        echo '<a class="nav-link ' . ($active === 'settings' ? 'active' : '') . '" href="settings.php"><span class="nav-icon">⚙</span><span>Pengaturan</span></a>';
    }
    echo '</nav><div class="sidebar-bottom"><div class="security-note"><span class="green-dot"></span><span><b>Sistem aktif</b><small>' . ($account->isStaff() ? 'Area administrasi parkir' : 'Portal akses sivitas') . '</small></span></div><div class="side-campus">' . e(mb_strtoupper($campusName)) . '</div></div></aside>';
    echo '<div class="main-shell"><header class="topbar"><div><div class="top-eyebrow">' . e(mb_strtoupper($campusName)) . '</div><h1>' . e($title) . '</h1></div>';
    echo '<div class="profile-wrap"><button type="button" class="profile-button" id="profileButton" aria-expanded="false"><span class="avatar">' . e(mb_strtoupper(mb_substr($name, 0, 1))) . '</span><span class="profile-copy"><b>' . e($name) . '</b><small>' . e($role) . '</small></span><span class="chevron">⌄</span></button><div class="profile-menu" id="profileMenu"><div class="menu-user"><b>' . e($name) . '</b><small>' . e($role) . '</small></div><a href="profile.php">Profil &amp; kata sandi</a><form method="post" action="logout.php">' . csrf_field() . '<button type="submit">Keluar dari akun</button></form></div></div></header><main class="content">';
    if ($flash) {
        echo '<div class="alert ' . e($flash['type']) . '" id="serverFlashData" data-message="' . e($flash['message']) . '" data-type="' . e($flash['type']) . '">' . e($flash['message']) . '</div>';
    }
}

function page_footer(): void
{
    echo '</main><footer>© ' . date('Y') . ' <b>Parkir Kampus UBP Karawang</b> · Sistem pencatatan kendaraan</footer></div><script src="pages/app.js"></script></body></html>';
}
