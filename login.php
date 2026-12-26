<?php
require __DIR__ . '/config.php';
if (!empty($_SESSION['user_id'])) {
    $acc = current_account();
    $home = $acc->canManageUsers() ? 'index.php' : ($acc->isStaff() ? 'scan_qr.php' : 'member.php');
    header('Location: ' . $home);
    exit;
}

$next = sanitize_next_url($_GET['next'] ?? ($_POST['next'] ?? ''));
$error = '';
$oldUsername = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $oldUsername = $username;
    $clientIp = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');

    $lockSeconds = LoginRateLimiter::remainingLockSeconds($clientIp, $username);
    if ($lockSeconds > 0) {
        $waitMin = (int)ceil($lockSeconds / 60);
        $error = 'Terlalu banyak percobaan login gagal. Silakan tunggu sekitar ' . $waitMin . ' menit sebelum mencoba kembali.';
    } else {
        $stmt = $pdo->prepare('SELECT id, full_name, username, identity_number, faculty, study_program, department, password_hash, role FROM users WHERE (username = ? OR email = ?) AND is_active = 1 LIMIT 1');
        $stmt->execute([$username, strtolower($username)]);
        $user = $stmt->fetch();
        if ($user && password_verify($password, $user['password_hash'])) {
            LoginRateLimiter::clear($clientIp, $username);
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int)$user['id'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['identity_number'] = $user['identity_number'] ?? '';
            $_SESSION['faculty'] = $user['faculty'] ?? '';
            $_SESSION['study_program'] = $user['study_program'] ?? '';
            $_SESSION['department'] = $user['department'] ?? '';
            $_SESSION['role'] = $user['role'];
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([(int)$user['id']]);
            try {
                (new ParkingService($pdo))->logActivity((int)$user['id'], 'login', 'Pengguna berhasil masuk ke sistem', 'users', (int)$user['id']);
            } catch (Throwable $e) {
                // Jangan menggagalkan login bila logging gagal
            }
            $acc = current_account();
            $defaultHome = $acc->canManageUsers() ? 'index.php' : ($acc->isStaff() ? 'scan_qr.php' : 'member.php');
            header('Location: ' . ($next !== '' ? $next : $defaultHome));
            exit;
        }
        LoginRateLimiter::recordFailure($clientIp, $username);
        $error = 'Username/email atau kata sandi tidak sesuai, atau akun sedang nonaktif.';
    }
}
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Login | Parkir Kampus UBP</title>
  <link rel="stylesheet" href="pages/style.css">
</head>
<body class="login-body">
  <section class="login-visual">
    <div class="login-brand">
      <img src="pages/logo-ubp.jpg" alt="Logo UBP">
      <div>
        <b>Parkir Kampus UBP</b>
        <small>Universitas Buana Perjuangan Karawang</small>
      </div>
    </div>
    <div class="login-message">
      <div class="eyebrow">CAMPUS PARKING MANAGEMENT</div>
      <h1>Pengelolaan parkir kampus, lebih tertib dan terpantau.</h1>
      <p>Sistem pencatatan kendaraan masuk dan keluar untuk mendukung administrasi parkir kampus secara terstruktur.</p>
    </div>
    <footer>© <?= date('Y') ?> Universitas Buana Perjuangan Karawang</footer>
  </section>

  <section class="login-panel">
    <div class="login-box">
      <div class="login-logo-small">
        <img src="pages/logo-ubp.jpg" alt="Logo UBP">
        <b>Parkir Kampus UBP</b>
      </div>
      <div class="eyebrow">PORTAL PARKIR KAMPUS</div>
      <h2>Selamat datang</h2>
      <p>Masuk menggunakan akun admin, petugas parkir, mahasiswa, atau dosen yang telah terdaftar.</p>
      <?php if ($error): ?>
        <div class="alert error"><?= e($error) ?></div>
      <?php endif; ?>
      <form method="post" autocomplete="on">
        <?= csrf_field() ?>
        <?php if ($next !== ''): ?>
          <input type="hidden" name="next" value="<?= e($next) ?>">
        <?php endif; ?>
        <div class="field">
          <label for="username">Username atau Email Kampus</label>
          <input id="username" name="username" value="<?= e($oldUsername) ?>" autocomplete="username" placeholder="Masukkan username atau email kampus" required autofocus>
        </div>
        <div class="field">
          <label for="password">Kata sandi</label>
          <div class="password-wrap">
            <input id="password" type="password" name="password" autocomplete="current-password" placeholder="Masukkan kata sandi" required>
            <button type="button" class="password-toggle" data-toggle-password="password" aria-label="Tampilkan kata sandi" aria-pressed="false">
              <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2.5 12s3.5-5.5 9.5-5.5 9.5 5.5 9.5 5.5-3.5 5.5-9.5 5.5S2.5 12 2.5 12Z"/><circle cx="12" cy="12" r="2.5"/></svg>
            </button>
          </div>
        </div>
        <button class="btn btn-primary full btn-lg" type="submit">Masuk ke Dashboard →</button>
      </form>
      <div class="auth-switch">
        Mahasiswa atau Dosen belum punya akun? <a href="register.php">Daftar sekarang →</a>
      </div>
    </div>
  </section>
  <script src="pages/app.js"></script>
</body>
</html>
