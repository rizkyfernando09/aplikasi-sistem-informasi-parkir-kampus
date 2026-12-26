<?php
require __DIR__ . '/config.php';
require_admin();

$service = new ParkingService($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $campusName = trim((string)($_POST['campus_name'] ?? ''));
    $systemName = trim((string)($_POST['system_name'] ?? ''));
    $qrSessionEnabled = isset($_POST['qr_session_enabled']) ? '1' : '0';
    $cooldown = max(0, min(300, (int)($_POST['scan_cooldown_seconds'] ?? 20)));

    if ($campusName === '' || $systemName === '') {
        flash('Nama institusi dan nama sistem wajib diisi.', 'error');
    } else {
        $items = [
            ['campus_name', $campusName, 'Nama institusi'],
            ['system_name', $systemName, 'Nama aplikasi'],
            ['qr_session_enabled', $qrSessionEnabled, 'Mengaktifkan QR sesi parkir tamu'],
            ['scan_cooldown_seconds', (string)$cooldown, 'Jeda anti-pindai ganda (detik)'],
        ];
        $stmt = $pdo->prepare(
            'INSERT INTO settings (setting_key, setting_value, description, updated_by)
             VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)'
        );
        foreach ($items as $it) {
            $stmt->execute([$it[0], $it[1], $it[2], (int)$_SESSION['user_id']]);
        }
        $service->logActivity((int)$_SESSION['user_id'], 'update_settings', 'Memperbarui pengaturan sistem parkir', 'settings', null);
        flash('Pengaturan sistem berhasil disimpan.');
    }
    header('Location: settings.php');
    exit;
}

$campusName = get_setting($pdo, 'campus_name', 'Universitas Buana Perjuangan Karawang');
$systemName = get_setting($pdo, 'system_name', 'Sistem Informasi Parkir Kampus');
$qrSessionEnabled = get_setting($pdo, 'qr_session_enabled', '1') === '1';
$cooldownSeconds = (int)get_setting($pdo, 'scan_cooldown_seconds', '20');

page_header('Pengaturan Sistem', 'settings');
?>
<div class="page-intro">
  <div>
    <h2>Konfigurasi operasional</h2>
    <p>Sesuaikan identitas institusi, fitur QR sesi tamu, dan jeda anti-pindai ganda (cooldown).</p>
  </div>
  <div class="date-chip">⚙ Pengaturan</div>
</div>

<div class="card" style="max-width:680px">
  <h3 class="card-title"><span class="title-icon">⚙</span> Pengaturan umum</h3>
  <form method="post">
    <?= csrf_field() ?>
    <div class="field">
      <label for="campus_name">Nama institusi *</label>
      <input id="campus_name" name="campus_name" value="<?= e($campusName) ?>" maxlength="150" required>
    </div>
    <div class="field">
      <label for="system_name">Nama sistem aplikasi *</label>
      <input id="system_name" name="system_name" value="<?= e($systemName) ?>" maxlength="150" required>
    </div>
    <div class="field">
      <label for="scan_cooldown_seconds">Jeda anti-pindai ganda QR Pass (detik, 0–300)</label>
      <input id="scan_cooldown_seconds" type="number" name="scan_cooldown_seconds" min="0" max="300" value="<?= $cooldownSeconds ?>" required>
      <small class="muted field-hint">Mencegah kendaraan yang baru dipindai masuk/keluar langsung tercatat ganda secara tidak sengaja.</small>
    </div>
    <div class="field">
      <label class="checkbox-inline">
        <input type="checkbox" name="qr_session_enabled" value="1" <?= $qrSessionEnabled ? 'checked' : '' ?>>
        <span>Aktifkan QR Sesi untuk pencatatan manual kendaraan tamu</span>
      </label>
    </div>
    <button class="btn btn-primary" type="submit">Simpan pengaturan</button>
  </form>
</div>
<?php page_footer(); ?>
