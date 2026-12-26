<?php
require __DIR__ . '/config.php';
require_login();

$userId = (int)$_SESSION['user_id'];
$service = new ParkingService($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? 'change_password');

    if ($action === 'update_profile') {
        $phone = trim((string)($_POST['phone'] ?? ''));
        $address = trim((string)($_POST['address'] ?? ''));
        if ($phone !== '' && !preg_match('/^[0-9+\-\s()]{9,20}$/', $phone)) {
            flash('Nomor HP / WhatsApp tidak valid (9–20 karakter angka).', 'error');
        } else {
            $upd = $pdo->prepare('UPDATE users SET phone = ?, address = ? WHERE id = ?');
            $upd->execute([
                $phone !== '' ? $phone : null,
                $address !== '' ? $address : null,
                $userId,
            ]);
            $service->logActivity($userId, 'update_profile', 'Memperbarui informasi kontak profil', 'users', $userId);
            flash('Informasi kontak profil berhasil diperbarui.');
        }
        header('Location: profile.php');
        exit;
    }

    $current = (string)($_POST['current_password'] ?? '');
    $new = (string)($_POST['new_password'] ?? '');
    $confirm = (string)($_POST['confirm_password'] ?? '');
    $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = ?');
    $stmt->execute([$userId]);
    $row = $stmt->fetch();
    if (!$row || !password_verify($current, $row['password_hash'])) {
        flash('Kata sandi saat ini tidak benar.', 'error');
    } elseif (strlen($new) < 8) {
        flash('Kata sandi baru minimal 8 karakter.', 'error');
    } elseif ($new !== $confirm) {
        flash('Konfirmasi kata sandi tidak sama.', 'error');
    } else {
        $stmt = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
        $stmt->execute([password_hash($new, PASSWORD_DEFAULT), $userId]);
        $service->logActivity($userId, 'change_password', 'Mengubah kata sandi akun sendiri', 'users', $userId);
        flash('Kata sandi berhasil diperbarui.');
    }
    header('Location: profile.php');
    exit;
}

$account = current_account();
$uStmt = $pdo->prepare('SELECT identity_number, faculty, study_program, department, email, phone, address FROM users WHERE id = ? LIMIT 1');
$uStmt->execute([$userId]);
$uInfo = $uStmt->fetch() ?: [];
page_header('Profil & Kata Sandi', 'profile');
?>
<div class="page-intro">
  <div>
    <h2>Pengaturan akun</h2>
    <p>Periksa identitas akun, perbarui kontak, dan ubah kata sandi secara berkala.</p>
  </div>
</div>

<section class="two-col">
  <div class="card">
    <h3 class="card-title"><span class="title-icon">♙</span> Informasi akun</h3>
    <div class="summary-list">
      <div class="summary-row"><span>Nama lengkap</span><b><?= e($_SESSION['full_name']) ?></b></div>
      <div class="summary-row"><span>Username</span><b><?= e($_SESSION['username']) ?></b></div>
      <div class="summary-row"><span>Peran</span><b><?= e($account->getLabel()) ?></b></div>
      <div class="summary-row"><span>NIM / NIDN / ID</span><b><?= e($uInfo['identity_number'] ?: '—') ?></b></div>
      <?php if (!$account->isStaff()): ?>
        <div class="summary-row"><span>Fakultas</span><b><?= e($uInfo['faculty'] ?: '—') ?></b></div>
        <div class="summary-row"><span>Program Studi</span><b><?= e($uInfo['study_program'] ?: ($uInfo['department'] ?: '—')) ?></b></div>
      <?php else: ?>
        <div class="summary-row"><span>Unit Kerja</span><b><?= e($uInfo['department'] ?: '—') ?></b></div>
      <?php endif; ?>
      <div class="summary-row"><span>Email</span><b><?= e($uInfo['email'] ?: '—') ?></b></div>
    </div>

    <form method="post" style="margin-top:16px">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="update_profile">
      <div class="field">
        <label for="prof_phone">No. HP / WhatsApp</label>
        <input id="prof_phone" name="phone" value="<?= e($uInfo['phone'] ?? '') ?>" maxlength="20" placeholder="Contoh: 081234567890">
      </div>
      <div class="field">
        <label for="prof_address">Alamat lengkap</label>
        <textarea id="prof_address" name="address" rows="2" placeholder="Masukkan alamat lengkap"><?= e($uInfo['address'] ?? '') ?></textarea>
      </div>
      <button class="btn btn-light full" type="submit">Simpan perubahan kontak</button>
    </form>
  </div>

  <div class="card">
    <h3 class="card-title"><span class="title-icon">⚿</span> Ubah kata sandi</h3>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="change_password">
      <div class="field">
        <label for="cur_pwd">Kata sandi saat ini</label>
        <div class="password-wrap">
          <input id="cur_pwd" type="password" name="current_password" required autocomplete="current-password">
          <button type="button" class="password-toggle" data-toggle-password="cur_pwd" aria-label="Tampilkan kata sandi" aria-pressed="false">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2.5 12s3.5-5.5 9.5-5.5 9.5 5.5 9.5 5.5-3.5 5.5-9.5 5.5S2.5 12 2.5 12Z"/><circle cx="12" cy="12" r="2.5"/></svg>
          </button>
        </div>
      </div>
      <div class="field">
        <label for="new_pwd">Kata sandi baru (minimal 8 karakter)</label>
        <div class="password-wrap">
          <input id="new_pwd" type="password" name="new_password" minlength="8" required autocomplete="new-password">
          <button type="button" class="password-toggle" data-toggle-password="new_pwd" aria-label="Tampilkan kata sandi baru" aria-pressed="false">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2.5 12s3.5-5.5 9.5-5.5 9.5 5.5 9.5 5.5-3.5 5.5-9.5 5.5S2.5 12 2.5 12Z"/><circle cx="12" cy="12" r="2.5"/></svg>
          </button>
        </div>
      </div>
      <div class="field">
        <label for="cfm_pwd">Konfirmasi kata sandi baru</label>
        <div class="password-wrap">
          <input id="cfm_pwd" type="password" name="confirm_password" minlength="8" required autocomplete="new-password">
          <button type="button" class="password-toggle" data-toggle-password="cfm_pwd" aria-label="Tampilkan konfirmasi kata sandi" aria-pressed="false">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2.5 12s3.5-5.5 9.5-5.5 9.5 5.5 9.5 5.5-3.5 5.5-9.5 5.5S2.5 12 2.5 12Z"/><circle cx="12" cy="12" r="2.5"/></svg>
          </button>
        </div>
      </div>
      <button class="btn btn-primary full" type="submit">Simpan kata sandi baru</button>
    </form>
  </div>
</section>
<?php page_footer(); ?>
