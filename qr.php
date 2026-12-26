<?php
require __DIR__ . '/config.php';
require_login();

$account = current_account();
$pass = $_GET['pass'] ?? '';
$token = $_GET['token'] ?? '';

if (is_string($pass) && $pass !== '') {
    $vehicle = null;
    $activeRecord = null;
    if (preg_match('/^[a-f0-9]{64}$/', $pass)) {
        $stmt = $pdo->prepare(
            'SELECT v.*, u.full_name, u.role, u.identity_number, u.faculty, u.study_program, u.department, u.is_active AS user_active
             FROM vehicles v
             JOIN users u ON u.id = v.owner_user_id
             WHERE v.pass_token = ?
             LIMIT 1'
        );
        $stmt->execute([$pass]);
        $vehicle = $stmt->fetch();

        if ($vehicle && !$account->isStaff() && (int)$vehicle['owner_user_id'] !== (int)$_SESSION['user_id']) {
            http_response_code(403);
            exit('Akses ditolak. Anda hanya dapat melihat QR Pass kendaraan Anda sendiri.');
        }

        if ($vehicle) {
            $actStmt = $pdo->prepare(
                'SELECT entry_time FROM parking_records
                 WHERE (vehicle_id = ? OR plate_number = ?) AND exit_time IS NULL
                 ORDER BY id DESC LIMIT 1'
            );
            $actStmt->execute([(int)$vehicle['id'], $vehicle['plate_number']]);
            $activeRecord = $actStmt->fetch();
        }
    }

    page_header('Informasi QR Pass Kendaraan', '');
    ?>
    <div class="card" style="max-width:640px;margin:0 auto">
      <h3 class="card-title">Detail QR Pass Kendaraan</h3>
      <?php if ($vehicle): ?>
        <?php
          $ownerRole = UserAccountFactory::create((int)$vehicle['owner_user_id'], (string)$vehicle['full_name'], (string)$vehicle['role']);
          $brandModel = trim(((string)($vehicle['brand'] ?? '')) . ' ' . ((string)($vehicle['model'] ?? '')));
          $approvalStatus = (string)($vehicle['approval_status'] ?? 'pending');
          $isPassActive = (int)$vehicle['is_active'] === 1 && (int)$vehicle['user_active'] === 1 && $approvalStatus === 'approved';
          if ($approvalStatus === 'pending') {
              $alertMsg = 'QR Pass belum aktif — Bukti STNK kendaraan ini masih menunggu persetujuan admin.';
          } elseif ($approvalStatus === 'rejected') {
              $alertMsg = 'QR Pass ditolak oleh admin.' . (!empty($vehicle['rejection_reason']) ? ' Alasan: ' . e($vehicle['rejection_reason']) : '');
          } elseif (!$isPassActive) {
              $alertMsg = 'QR Pass atau akun pemilik sedang nonaktif.';
          } elseif ($activeRecord) {
              $alertMsg = 'QR Pass valid — Kendaraan sedang berada di dalam kampus (masuk ' . e(date('d/m/Y H:i', strtotime($activeRecord['entry_time']))) . ').';
          } else {
              $alertMsg = 'QR Pass valid — Kendaraan siap dipindai untuk akses masuk.';
          }
          $approvalLabel = $approvalStatus === 'approved' ? 'Disetujui Admin' : ($approvalStatus === 'rejected' ? 'Ditolak Admin' : 'Menunggu Approval Admin');
        ?>
        <div class="alert <?= $isPassActive ? 'success' : 'error' ?>">
          <?= $alertMsg ?>
        </div>
        <?php if ($isPassActive): ?>
          <div style="text-align:center;margin-bottom:14px">
            <div class="pass-qr-stage" id="qrDetailStage" data-qr-payload="UBP:P:<?= e($vehicle['pass_token']) ?>"></div>
          </div>
        <?php endif; ?>
        <div class="summary-list">
          <div class="summary-row"><span>Status Verifikasi STNK</span><b><?= e($approvalLabel) ?></b></div>
          <div class="summary-row"><span>Nomor polisi</span><b><?= e($vehicle['plate_number']) ?></b></div>
          <div class="summary-row"><span>Jenis kendaraan</span><b><?= e($vehicle['vehicle_type']) ?></b></div>
          <div class="summary-row"><span>Merk / Model</span><b><?= e($brandModel ?: '—') ?></b></div>
          <div class="summary-row"><span>Warna</span><b><?= e($vehicle['color'] ?: '—') ?></b></div>
          <div class="summary-row"><span>Nama pemilik</span><b><?= e($vehicle['full_name']) ?></b></div>
          <div class="summary-row"><span>Peran sivitas</span><b><?= e($ownerRole->getLabel()) ?></b></div>
          <div class="summary-row"><span>NIM / NIDN</span><b><?= e($vehicle['identity_number'] ?: '—') ?></b></div>
          <div class="summary-row"><span>Fakultas</span><b><?= e($vehicle['faculty'] ?: '—') ?></b></div>
          <div class="summary-row"><span>Program Studi</span><b><?= e($vehicle['study_program'] ?: ($vehicle['department'] ?: '—')) ?></b></div>
          <div class="summary-row"><span>Status parkir saat ini</span><b><?= $activeRecord ? 'Di dalam kampus' : 'Di luar kampus' ?></b></div>
        </div>
      <?php else: ?>
        <div class="alert error">QR Pass tidak dikenal atau sudah diperbarui pemiliknya.</div>
      <?php endif; ?>
      <div class="actions" style="margin-top:14px;flex-wrap:wrap">
        <?php if ($vehicle && $isPassActive): ?>
          <a class="btn btn-success" href="pass_card.php?vehicle_id=<?= (int)$vehicle['id'] ?>">Buka Halaman Kartu QR</a>
        <?php endif; ?>
        <?php if ($account->isStaff()): ?>
          <a class="btn btn-primary" href="scan_qr.php">Buka pemindai QR</a>
        <?php else: ?>
          <a class="btn btn-primary" href="member.php">Kembali ke Kartu &amp; Kendaraan Saya</a>
        <?php endif; ?>
      </div>
    </div>
    <?php if ($vehicle && $isPassActive): ?>
      <script src="pages/vendor/qrcode.min.js"></script>
      <script>
      (function () {
        const el = document.getElementById('qrDetailStage');
        if (el && window.QRCode && el.dataset.qrPayload) {
          new QRCode(el, { text: el.dataset.qrPayload, width: 260, height: 260, colorDark: '#000000', colorLight: '#ffffff', correctLevel: QRCode.CorrectLevel.L });
        }
      })();
      </script>
    <?php endif; ?>
    <?php
    page_footer();
    exit;
}

if (!$account->isStaff()) {
    http_response_code(403);
    exit('Akses ditolak.');
}

$record = null;
if (is_string($token) && preg_match('/^[a-f0-9]{64}$/', $token)) {
    $stmt = $pdo->prepare('SELECT plate_number, vehicle_type, owner_name, purpose, entry_time, exit_time FROM parking_records WHERE qr_token = ? LIMIT 1');
    $stmt->execute([$token]);
    $record = $stmt->fetch();
}
$isValid = $record && empty($record['exit_time']);
page_header('Informasi QR Parkir', '');
?>
<div class="card" style="max-width:640px;margin:0 auto">
  <h3 class="card-title">Informasi kendaraan</h3>
  <?php if ($record): ?>
    <div class="alert <?= $isValid ? 'success' : 'error' ?>"><?= $isValid ? 'Sesi parkir masih aktif.' : 'Sesi parkir sudah berakhir; QR tidak berlaku lagi.' ?></div>
    <div class="summary-list">
      <div class="summary-row"><span>Nomor polisi</span><b><?= e($record['plate_number']) ?></b></div>
      <div class="summary-row"><span>Jenis kendaraan</span><b><?= e($record['vehicle_type']) ?></b></div>
      <div class="summary-row"><span>Nama pengendara</span><b><?= e($record['owner_name']) ?></b></div>
      <div class="summary-row"><span>Keperluan</span><b><?= e($record['purpose'] ?: '—') ?></b></div>
      <div class="summary-row"><span>Waktu masuk</span><b><?= e(date('d/m/Y H:i', strtotime($record['entry_time']))) ?></b></div>
      <div class="summary-row"><span>Waktu keluar</span><b><?= $record['exit_time'] ? e(date('d/m/Y H:i', strtotime($record['exit_time']))) : 'Belum keluar' ?></b></div>
    </div>
  <?php else: ?>
    <div class="alert error">QR tidak dikenal atau tidak valid.</div>
  <?php endif; ?>
  <a class="btn btn-primary" href="scan_qr.php" style="margin-top:14px">Buka pemindai QR</a>
</div>
<?php page_footer(); ?>
