<?php
require __DIR__ . '/config.php';
require_login();

$account = current_account();
$vehicleId = (int)($_GET['vehicle_id'] ?? 0);
$passParam = (string)($_GET['pass'] ?? '');
$sessionToken = (string)($_GET['session'] ?? '');

$mode = 'pass';
$cardData = null;
$errorMsg = '';

if ($sessionToken !== '') {
    $mode = 'session';
    if (!$account->isStaff()) {
        http_response_code(403);
        exit('Akses ditolak. Halaman struk QR sesi khusus admin dan petugas.');
    }
    if (!preg_match('/^[a-f0-9]{64}$/', $sessionToken)) {
        $errorMsg = 'Token QR sesi tidak valid.';
    } else {
        $stmt = $pdo->prepare(
            'SELECT pr.*, pa.area_name
             FROM parking_records pr
             LEFT JOIN parking_areas pa ON pr.parking_area_id = pa.id
             WHERE pr.qr_token = ?
             LIMIT 1'
        );
        $stmt->execute([$sessionToken]);
        $rec = $stmt->fetch();
        if (!$rec) {
            $errorMsg = 'Data sesi parkir tidak ditemukan.';
        } else {
            $isActive = empty($rec['exit_time']);
            $cardData = [
                'is_active' => $isActive,
                'badge' => 'QR SESI PARKIR TAMU',
                'plate' => (string)$rec['plate_number'],
                'vehicle_sub' => (string)$rec['vehicle_type'] . (!empty($rec['area_name']) ? ' · ' . $rec['area_name'] : ''),
                'owner' => (string)$rec['owner_name'],
                'identity' => $rec['purpose'] ?: 'Kunjungan Kampus',
                'department' => 'Masuk: ' . date('d/m/Y H:i', strtotime((string)$rec['entry_time'])),
                'status_label' => $isActive ? 'Aktif — Tunjukkan saat keluar kampus' : 'Sesi sudah selesai (QR tidak berlaku)',
                'status_inside' => $isActive,
                'qr_payload' => 'UBP:S:' . $sessionToken,
                'back_url' => 'index.php',
                'back_label' => 'Kembali ke Dashboard',
            ];
        }
    }
} else {
    $stmt = null;
    if ($vehicleId > 0) {
        $stmt = $pdo->prepare(
            'SELECT v.*, u.full_name, u.role, u.identity_number, u.faculty, u.study_program, u.department, u.is_active AS user_active
             FROM vehicles v
             JOIN users u ON u.id = v.owner_user_id
             WHERE v.id = ?
             LIMIT 1'
        );
        $stmt->execute([$vehicleId]);
    } elseif ($passParam !== '' && preg_match('/^[a-f0-9]{64}$/', $passParam)) {
        $stmt = $pdo->prepare(
            'SELECT v.*, u.full_name, u.role, u.identity_number, u.faculty, u.study_program, u.department, u.is_active AS user_active
             FROM vehicles v
             JOIN users u ON u.id = v.owner_user_id
             WHERE v.pass_token = ?
             LIMIT 1'
        );
        $stmt->execute([$passParam]);
    }

    $v = $stmt ? $stmt->fetch() : false;
    if (!$v) {
        $errorMsg = 'Data kendaraan atau QR Pass tidak ditemukan.';
    } elseif (!$account->isStaff() && (int)$v['owner_user_id'] !== (int)$_SESSION['user_id']) {
        http_response_code(403);
        exit('Akses ditolak. Anda hanya dapat membuka Kartu QR kendaraan milik sendiri.');
    } else {
        $approvalStatus = (string)($v['approval_status'] ?? 'pending');
        $isActive = (int)$v['is_active'] === 1 && (int)$v['user_active'] === 1 && $approvalStatus === 'approved' && !empty($v['pass_token']);

        $actStmt = $pdo->prepare(
            'SELECT entry_time FROM parking_records WHERE vehicle_id = ? AND exit_time IS NULL ORDER BY id DESC LIMIT 1'
        );
        $actStmt->execute([(int)$v['id']]);
        $activeRec = $actStmt->fetch();

        $ownerRole = UserAccountFactory::create((int)$v['owner_user_id'], (string)$v['full_name'], (string)$v['role']);
        $brandModel = trim(((string)($v['brand'] ?? '')) . ' ' . ((string)($v['model'] ?? '')));
        $vehSub = implode(' · ', array_filter([$v['vehicle_type'], $brandModel, $v['color'] ?? '']));
        $academic = trim(($v['study_program'] ?? '') . (!empty($v['faculty']) ? ' · ' . $v['faculty'] : '')) ?: ($v['department'] ?: 'UBP Karawang');

        $statusLabel = !$isActive
            ? ($approvalStatus === 'pending' ? 'Terkunci — Menunggu persetujuan STNK oleh admin' : 'QR Pass tidak aktif / ditolak admin')
            : ($activeRec ? 'Sedang parkir di dalam kampus (masuk ' . date('d/m H:i', strtotime((string)$activeRec['entry_time'])) . ')' : 'Siap dipindai di Pos Masuk / Keluar');

        $cardData = [
            'is_active' => $isActive,
            'badge' => strtoupper($ownerRole->getLabel()),
            'plate' => (string)$v['plate_number'],
            'vehicle_sub' => $vehSub,
            'owner' => (string)$v['full_name'],
            'identity' => (string)($v['identity_number'] ?: '—'),
            'department' => $academic,
            'status_label' => $statusLabel,
            'status_inside' => (bool)$activeRec,
            'qr_payload' => 'UBP:P:' . (string)$v['pass_token'],
            'back_url' => $account->isStaff() ? 'index.php' : 'member.php',
            'back_label' => $account->isStaff() ? 'Kembali ke Dashboard' : 'Kembali ke Kendaraan Saya',
        ];
    }
}

$campusName = get_setting($pdo, 'campus_name', 'Universitas Buana Perjuangan Karawang');
page_header($mode === 'session' ? 'Struk QR Sesi Parkir' : 'Kartu Akses QR Pass', $account->isStaff() ? 'dashboard' : 'member');
?>
<div class="pass-page-shell">
  <?php if ($errorMsg !== '' || !$cardData): ?>
    <div class="card">
      <div class="alert error"><?= e($errorMsg ?: 'Data Kartu QR tidak ditemukan.') ?></div>
      <a class="btn btn-primary" href="<?= $account->isStaff() ? 'index.php' : 'member.php' ?>">Kembali</a>
    </div>
  <?php else: ?>
    <div class="pass-card-full" id="passCardContainer">
      <div class="pass-card-head">
        <div class="eyebrow"><?= e(mb_strtoupper($campusName)) ?></div>
        <h2><?= $mode === 'session' ? 'STRUK QR SESI PARKIR' : 'KARTU AKSES PARKIR KAMPUS' ?></h2>
      </div>

      <div class="pass-card-body">
        <div>
          <span class="badge-role"><?= e($cardData['badge']) ?></span>
          <?php if ($cardData['is_active']): ?>
            <span class="pill <?= $cardData['status_inside'] ? 'pill-inside' : 'pill-out' ?>" style="margin-left:6px">
              <?= $cardData['status_inside'] ? 'Di dalam kampus' : 'Di luar kampus' ?>
            </span>
          <?php else: ?>
            <span class="pill pill-danger" style="margin-left:6px">Tidak Aktif</span>
          <?php endif; ?>
        </div>

        <?php if ($cardData['is_active']): ?>
          <div class="pass-qr-stage" id="bigQrStage" data-qr-payload="<?= e($cardData['qr_payload']) ?>"></div>
        <?php else: ?>
          <div class="alert error" style="margin:18px 0"><?= e($cardData['status_label']) ?></div>
        <?php endif; ?>

        <div class="pass-plate-big"><?= e($cardData['plate']) ?></div>
        <div class="pass-vehicle-sub"><?= e($cardData['vehicle_sub']) ?></div>

        <div class="summary-list" style="text-align:left">
          <div class="summary-row"><span>Pemilik / Pengendara</span><b><?= e($cardData['owner']) ?></b></div>
          <div class="summary-row"><span><?= $mode === 'session' ? 'Keperluan' : 'NIM / NIDN' ?></span><b><?= e($cardData['identity']) ?></b></div>
          <div class="summary-row"><span><?= $mode === 'session' ? 'Waktu Masuk' : 'Akademik / Unit' ?></span><b><?= e($cardData['department']) ?></b></div>
          <div class="summary-row"><span>Status Akses</span><b><?= e($cardData['status_label']) ?></b></div>
        </div>

        <p class="table-note">Naikkan kecerahan layar HP Anda lalu tunjukkan QR ini ke kamera petugas di gerbang. Anda tidak perlu mengunduh gambar jika membuka halaman ini.</p>

        <div class="pass-actions-bar">
          <?php if ($cardData['is_active']): ?>
            <button type="button" class="btn btn-primary" id="btnFullscreenCard">⛶ Layar Penuh</button>
            <button type="button" class="btn btn-success" id="btnDownloadCardPng">⬇ Unduh Kartu PNG</button>
            <button type="button" class="btn btn-light" id="btnCopyPlate">Salin Nopol</button>
            <?php if ($mode === 'session'): ?>
              <button type="button" class="btn btn-light" id="btnPrintCard">Cetak Struk</button>
            <?php endif; ?>
          <?php endif; ?>
          <a class="btn btn-light" href="<?= e($cardData['back_url']) ?>">← <?= e($cardData['back_label']) ?></a>
        </div>
      </div>
    </div>
  <?php endif; ?>
</div>

<?php if ($cardData && $cardData['is_active']): ?>
<script src="pages/vendor/qrcode.min.js"></script>
<script>
(function () {
  const stage = document.getElementById('bigQrStage');
  const cardEl = document.getElementById('passCardContainer');
  const qrPayload = stage.dataset.qrPayload || '';

  if (window.QRCode && qrPayload) {
    new QRCode(stage, {
      text: qrPayload,
      width: 280,
      height: 280,
      colorDark: '#000000',
      colorLight: '#ffffff',
      correctLevel: QRCode.CorrectLevel.L
    });
  } else {
    stage.textContent = 'Pustaka QR gagal dimuat.';
  }

  const fsBtn = document.getElementById('btnFullscreenCard');
  if (fsBtn) {
    fsBtn.addEventListener('click', async () => {
      try {
        if (!document.fullscreenElement && cardEl.requestFullscreen) {
          await cardEl.requestFullscreen();
          if (window.showToast) window.showToast('Mode layar penuh aktif. Tekan ESC atau tombol kembali untuk keluar.', 'info', 2800);
        } else if (document.fullscreenElement && document.exitFullscreen) {
          await document.exitFullscreen();
        }
      } catch (e) {
        if (window.showToast) window.showToast('Browser tidak mendukung mode layar penuh otomatis.', 'warning', 3000);
      }
    });
  }

  const copyBtn = document.getElementById('btnCopyPlate');
  if (copyBtn) {
    copyBtn.addEventListener('click', async () => {
      const plate = <?= json_encode($cardData['plate'], JSON_UNESCAPED_UNICODE) ?>;
      try {
        await navigator.clipboard.writeText(plate);
        if (window.showToast) window.showToast('Nomor polisi ' + plate + ' disalin ke clipboard.', 'success', 2500);
      } catch (e) {
        if (window.showToast) window.showToast('Gagal menyalin nomor polisi.', 'error', 2500);
      }
    });
  }

  const printBtn = document.getElementById('btnPrintCard');
  if (printBtn) {
    printBtn.addEventListener('click', () => {
      if (window.showToast) window.showToast('Membuka dialog cetak struk QR...', 'info', 2200);
      window.print();
    });
  }

  function drawRoundedRect(ctx, x, y, w, h, r) {
    ctx.beginPath();
    ctx.moveTo(x + r, y);
    ctx.arcTo(x + w, y, x + w, y + h, r);
    ctx.arcTo(x + w, y + h, x, y + h, r);
    ctx.arcTo(x, y + h, x, y, r);
    ctx.arcTo(x, y, x + w, y, r);
    ctx.closePath();
  }

  function waitForQrSource(container, timeoutMs) {
    return new Promise((resolve, reject) => {
      const start = Date.now();
      (function poll() {
        const c = container.querySelector('canvas');
        if (c && c.width > 0) return resolve(c);
        const img = container.querySelector('img');
        if (img && img.complete && img.naturalWidth > 0) return resolve(img);
        if (Date.now() - start >= timeoutMs) return reject(new Error('QR belum siap diunduh.'));
        setTimeout(poll, 40);
      })();
    });
  }

  const dlBtn = document.getElementById('btnDownloadCardPng');
  if (dlBtn) {
    dlBtn.addEventListener('click', async () => {
      if (window.showToast) window.showToast('Menyiapkan file PNG Kartu QR...', 'info', 1800);
      try {
        const qrSource = await waitForQrSource(stage, 2500);
        const canvas = document.createElement('canvas');
        canvas.width = 640;
        canvas.height = 860;
        const ctx = canvas.getContext('2d');

        ctx.fillStyle = '#f3f6fb';
        ctx.fillRect(0, 0, canvas.width, canvas.height);

        ctx.fillStyle = '#ffffff';
        drawRoundedRect(ctx, 28, 28, 584, 804, 24);
        ctx.fill();
        ctx.strokeStyle = '#dbe4ef';
        ctx.lineWidth = 2;
        ctx.stroke();

        ctx.fillStyle = '#10213c';
        drawRoundedRect(ctx, 28, 28, 584, 130, 24);
        ctx.fill();
        ctx.fillRect(28, 120, 584, 38);

        ctx.fillStyle = '#7fe2f4';
        ctx.font = 'bold 14px Inter, Arial, sans-serif';
        ctx.textAlign = 'center';
        ctx.fillText(<?= json_encode(mb_strtoupper($campusName), JSON_UNESCAPED_UNICODE) ?>, 320, 74, 540);

        ctx.fillStyle = '#ffffff';
        ctx.font = 'bold 26px Inter, Arial, sans-serif';
        ctx.fillText(<?= json_encode($mode === 'session' ? 'STRUK QR SESI PARKIR' : 'KARTU AKSES PARKIR KAMPUS', JSON_UNESCAPED_UNICODE) ?>, 320, 114, 540);

        ctx.fillStyle = '#eaf7fb';
        drawRoundedRect(ctx, 190, 182, 260, 36, 18);
        ctx.fill();
        ctx.fillStyle = '#087fae';
        ctx.font = 'bold 15px Inter, Arial, sans-serif';
        ctx.fillText(<?= json_encode($cardData['badge'], JSON_UNESCAPED_UNICODE) ?>, 320, 206, 240);

        ctx.fillStyle = '#ffffff';
        drawRoundedRect(ctx, 135, 240, 370, 370, 18);
        ctx.fill();
        ctx.strokeStyle = '#e4eaf2';
        ctx.lineWidth = 2;
        ctx.stroke();

        ctx.drawImage(qrSource, 150, 255, 340, 340);

        ctx.fillStyle = '#10213c';
        ctx.font = 'bold 34px Inter, Arial, sans-serif';
        ctx.fillText(<?= json_encode($cardData['plate'], JSON_UNESCAPED_UNICODE) ?>, 320, 662, 540);

        ctx.fillStyle = '#0784ad';
        ctx.font = '600 16px Inter, Arial, sans-serif';
        ctx.fillText(<?= json_encode($cardData['vehicle_sub'], JSON_UNESCAPED_UNICODE) ?>, 320, 692, 540);

        ctx.strokeStyle = '#e4eaf2';
        ctx.beginPath();
        ctx.moveTo(70, 718);
        ctx.lineTo(570, 718);
        ctx.stroke();

        ctx.fillStyle = '#18263d';
        ctx.font = 'bold 20px Inter, Arial, sans-serif';
        ctx.fillText(<?= json_encode($cardData['owner'], JSON_UNESCAPED_UNICODE) ?>, 320, 754, 540);

        ctx.fillStyle = '#64748b';
        ctx.font = '15px Inter, Arial, sans-serif';
        ctx.fillText(<?= json_encode($cardData['identity'] . ' · ' . $cardData['department'], JSON_UNESCAPED_UNICODE) ?>, 320, 784, 540);

        ctx.fillStyle = '#94a3b8';
        ctx.font = '12px Inter, Arial, sans-serif';
        ctx.fillText('Tunjukkan QR ini kepada petugas saat masuk & keluar kampus', 320, 814, 540);

        const safePlate = (<?= json_encode($cardData['plate'], JSON_UNESCAPED_UNICODE) ?> || 'kendaraan').replace(/[^A-Za-z0-9_-]+/g, '-').toLowerCase();
        const link = document.createElement('a');
        link.download = 'kartu-parkir-' + safePlate + '.png';
        link.href = canvas.toDataURL('image/png');
        link.click();

        if (window.showToast) window.showToast('Kartu QR berhasil diunduh (PNG).', 'success', 3500);
      } catch (err) {
        if (window.showToast) window.showToast(err.message || 'Gagal mengunduh Kartu QR.', 'error', 3500);
      }
    });
  }
})();
</script>
<?php endif; ?>
<?php page_footer(); ?>
