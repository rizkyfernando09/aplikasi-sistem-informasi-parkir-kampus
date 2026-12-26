<?php
require __DIR__ . '/config.php';
require_member();

$userId = (int)$_SESSION['user_id'];
$account = current_account();

$userStmt = $pdo->prepare('SELECT id, full_name, username, identity_number, faculty, study_program, department, role, is_active FROM users WHERE id = ? LIMIT 1');
$userStmt->execute([$userId]);
$userRow = $userStmt->fetch();
if (!$userRow || (int)$userRow['is_active'] !== 1) {
    force_logout_session();
    header('Location: login.php');
    exit;
}

$service = new ParkingService($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'add_vehicle') {
        $plate = (string)($_POST['plate_number'] ?? '');
        $vehicleType = (string)($_POST['vehicle_type'] ?? '');
        $brand = (string)($_POST['brand'] ?? '');
        $model = (string)($_POST['model'] ?? '');
        $color = (string)($_POST['color'] ?? '');
        $notes = (string)($_POST['notes'] ?? '');
        $storedStnk = null;
        try {
            $storedStnk = StnkUploadHelper::storeStnkPdf($_FILES['stnk_pdf'] ?? [], __DIR__);
            $created = $service->registerVehicle(
                $userId,
                (string)$userRow['full_name'],
                $plate,
                $vehicleType,
                $brand,
                $model,
                $color,
                $notes,
                $storedStnk
            );
            flash('Kendaraan ' . $created['plate_number'] . ' berhasil didaftarkan. Menunggu persetujuan admin atas bukti STNK sebelum QR Pass dapat digunakan.');
        } catch (InvalidArgumentException | DomainException $e) {
            StnkUploadHelper::deleteStoredFile($storedStnk, __DIR__);
            flash($e->getMessage(), 'error');
        } catch (Throwable $e) {
            StnkUploadHelper::deleteStoredFile($storedStnk, __DIR__);
            flash('Gagal menyimpan data kendaraan. Periksa kembali isian Anda.', 'error');
        }
        header('Location: member.php');
        exit;
    }

    if ($action === 'resubmit_stnk') {
        $vehicleId = (int)($_POST['vehicle_id'] ?? 0);
        $oldStmt = $pdo->prepare('SELECT stnk_file, approval_status FROM vehicles WHERE id = ? AND owner_user_id = ? LIMIT 1');
        $oldStmt->execute([$vehicleId, $userId]);
        $oldRow = $oldStmt->fetch();
        $newStnk = null;
        try {
            if (!$oldRow) {
                throw new DomainException('Kendaraan tidak ditemukan atau bukan milik akun Anda.');
            }
            if (!in_array((string)$oldRow['approval_status'], ['rejected', 'pending'], true)) {
                throw new DomainException('STNK kendaraan yang sudah disetujui tidak perlu diunggah ulang.');
            }
            $newStnk = StnkUploadHelper::storeStnkPdf($_FILES['stnk_pdf'] ?? [], __DIR__);
            $service->resubmitVehicleStnk($vehicleId, $userId, $newStnk);
            StnkUploadHelper::deleteStoredFile($oldRow['stnk_file'] ?? null, __DIR__);
            flash('STNK PDF baru berhasil diunggah ulang dan menunggu peninjauan admin.');
        } catch (InvalidArgumentException | DomainException $e) {
            StnkUploadHelper::deleteStoredFile($newStnk, __DIR__);
            flash($e->getMessage(), 'error');
        } catch (Throwable $e) {
            StnkUploadHelper::deleteStoredFile($newStnk, __DIR__);
            flash('Gagal mengunggah ulang STNK PDF.', 'error');
        }
        header('Location: member.php');
        exit;
    }

    if ($action === 'regenerate_qr') {
        $vehicleId = (int)($_POST['vehicle_id'] ?? 0);
        try {
            $service->regenerateVehiclePassToken($vehicleId, $userId, false);
            flash('QR Pass kendaraan berhasil diperbarui. Silakan unduh ulang kartu QR Anda.');
        } catch (DomainException $e) {
            flash($e->getMessage(), 'error');
        } catch (Throwable $e) {
            flash('Gagal memperbarui QR Pass.', 'error');
        }
        header('Location: member.php');
        exit;
    }

    if ($action === 'delete_vehicle') {
        $vehicleId = (int)($_POST['vehicle_id'] ?? 0);
        $vStmt = $pdo->prepare('SELECT id, plate_number, stnk_file FROM vehicles WHERE id = ? AND owner_user_id = ? LIMIT 1');
        $vStmt->execute([$vehicleId, $userId]);
        $veh = $vStmt->fetch();
        if (!$veh) {
            flash('Kendaraan tidak ditemukan atau bukan milik akun Anda.', 'error');
        } else {
            $activeCheck = $pdo->prepare('SELECT id FROM parking_records WHERE (vehicle_id = ? OR plate_number = ?) AND exit_time IS NULL LIMIT 1');
            $activeCheck->execute([(int)$veh['id'], $veh['plate_number']]);
            if ($activeCheck->fetch()) {
                flash('Kendaraan masih tercatat berada di dalam kampus. Scan keluar terlebih dahulu sebelum menghapus.', 'error');
            } else {
                $del = $pdo->prepare('DELETE FROM vehicles WHERE id = ? AND owner_user_id = ?');
                $del->execute([(int)$veh['id'], $userId]);
                StnkUploadHelper::deleteStoredFile($veh['stnk_file'] ?? null, __DIR__);
                $service->logActivity($userId, 'delete_vehicle', 'Menghapus kendaraan pribadi ' . $veh['plate_number'], 'vehicles', (int)$veh['id']);
                flash('Kendaraan ' . $veh['plate_number'] . ' berhasil dihapus.');
            }
        }
        header('Location: member.php');
        exit;
    }
}

$vehiclesStmt = $pdo->prepare(
    'SELECT v.*,
            (SELECT pr.entry_time FROM parking_records pr
             WHERE pr.vehicle_id = v.id AND pr.exit_time IS NULL
             ORDER BY pr.id DESC LIMIT 1) AS active_entry_time
     FROM vehicles v
     WHERE v.owner_user_id = ?
     ORDER BY v.created_at DESC, v.id DESC'
);
$vehiclesStmt->execute([$userId]);
$vehicles = $vehiclesStmt->fetchAll();

$historyStmt = $pdo->prepare(
    'SELECT DISTINCT pr.*
     FROM parking_records pr
     JOIN vehicles v ON pr.vehicle_id = v.id
     WHERE v.owner_user_id = ?
     ORDER BY pr.entry_time DESC, pr.id DESC
     LIMIT 100'
);
$historyStmt->execute([$userId]);
$history = $historyStmt->fetchAll();

$vehicleCount = count($vehicles);
$insideCount = count(array_filter($vehicles, fn($v) => !empty($v['active_entry_time'])));
$historyCount = count($history);
$identityDisplay = $userRow['identity_number'] ?: 'Belum diisi';
$academicDisplay = trim(
    ($userRow['study_program'] ?? '')
    . (!empty($userRow['faculty']) ? ' · ' . $userRow['faculty'] : '')
) ?: ($userRow['department'] ?: 'UBP Karawang');

page_header('Kartu & Kendaraan Saya', 'member');
?>
<section class="hero">
  <div class="hero-copy">
    <div class="eyebrow">PORTAL <?= e(strtoupper($account->getLabel())) ?> · UBP KARAWANG</div>
    <h2>QR Pass Parkir Kampus</h2>
    <p>Daftarkan kendaraan Anda satu kali beserta bukti STNK PDF. Setelah diverifikasi admin, QR Pass identik aktif dan dapat diunduh untuk scan masuk/keluar otomatis.</p>
  </div>
  <div class="hero-brand">
    <img src="pages/logo-ubp.jpg" alt="Logo UBP Karawang">
    <div>
      <b><?= e($account->getLabel()) ?></b>
      <small><?= e($academicDisplay) ?></small>
    </div>
  </div>
</section>

<div class="page-intro">
  <div>
    <h2>Ringkasan akses pribadi</h2>
    <p>Identitas pemilik, kendaraan terdaftar, dan status parkir saat ini.</p>
  </div>
  <div class="date-chip">▦ <?= e(format_tanggal_id()) ?></div>
</div>

<section class="stats">
  <div class="stat">
    <div class="stat-top"><div class="stat-label">Kendaraan terdaftar</div><div class="stat-icon">P</div></div>
    <div class="stat-number"><?= $vehicleCount ?></div>
  </div>
  <div class="stat">
    <div class="stat-top"><div class="stat-label">Sedang parkir di kampus</div><div class="stat-icon">↘</div></div>
    <div class="stat-number"><?= $insideCount ?></div>
  </div>
  <div class="stat">
    <div class="stat-top"><div class="stat-label">Total riwayat parkir</div><div class="stat-icon">▤</div></div>
    <div class="stat-number"><?= $historyCount ?></div>
  </div>
  <div class="stat">
    <div class="stat-top"><div class="stat-label"><?= $account->getRoleKey() === 'dosen' ? 'NIDN / ID Dosen' : 'NIM Mahasiswa' ?></div><div class="stat-icon">♙</div></div>
    <div class="stat-number stat-number-sm"><?= e($identityDisplay) ?></div>
  </div>
</section>

<section class="grid-main">
  <div class="card">
    <h3 class="card-title"><span class="title-icon">＋</span> Daftarkan kendaraan pribadi</h3>
    <form method="post" enctype="multipart/form-data" autocomplete="off">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add_vehicle">
      <div class="field">
        <label for="plate_number">Nomor polisi *</label>
        <input id="plate_number" name="plate_number" placeholder="Contoh: T 4321 UBP" maxlength="15" required>
      </div>
      <div class="field">
        <label for="vehicle_type">Jenis kendaraan *</label>
        <select id="vehicle_type" name="vehicle_type" required>
          <option value="">Pilih jenis kendaraan</option>
          <option value="Motor">Motor</option>
          <option value="Mobil">Mobil</option>
          <option value="Lainnya">Lainnya</option>
        </select>
      </div>
      <div class="field">
        <label for="brand">Merk kendaraan *</label>
        <input id="brand" name="brand" placeholder="Contoh: Honda, Yamaha, Toyota" maxlength="60" required>
      </div>
      <div class="field">
        <label for="model">Tipe / Model</label>
        <input id="model" name="model" placeholder="Contoh: Vario 160, Avanza" maxlength="60">
      </div>
      <div class="field">
        <label for="color">Warna *</label>
        <input id="color" name="color" placeholder="Contoh: Hitam, Putih, Silver" maxlength="40" required>
      </div>
      <div class="field">
        <label for="notes">Catatan tambahan</label>
        <input id="notes" name="notes" placeholder="Opsional" maxlength="255">
      </div>
      <div class="field">
        <label for="stnk_pdf">Bukti Scan STNK (PDF) *</label>
        <input id="stnk_pdf" type="file" name="stnk_pdf" accept="application/pdf,.pdf" required>
        <small class="muted field-hint">Wajib format PDF (maks. 5 MB). QR Pass aktif setelah disetujui admin.</small>
      </div>
      <button class="btn btn-primary full" type="submit">＋ Simpan &amp; Ajukan Approval</button>
    </form>
    <p class="table-note">Setiap kendaraan memerlukan verifikasi STNK PDF oleh admin sebelum QR Pass aktif dan dapat diunduh.</p>
  </div>

  <div class="card">
    <h3 class="card-title"><span class="title-icon">◎</span> Kendaraan &amp; Kartu QR Pass Saya</h3>
    <?php if (!$vehicles): ?>
      <div class="empty">Belum ada kendaraan terdaftar. Silakan tambahkan kendaraan di formulir sebelah kiri untuk mendapatkan QR Pass parkir.</div>
    <?php else: ?>
      <div class="vehicle-cards">
        <?php foreach ($vehicles as $i => $v): ?>
          <?php
            $brandModel = trim(((string)($v['brand'] ?? '')) . ' ' . ((string)($v['model'] ?? '')));
            $detailParts = array_filter([$v['vehicle_type'], $brandModel, $v['color'] ?? '']);
            $approvalStatus = (string)($v['approval_status'] ?? 'pending');
            $isApproved = $approvalStatus === 'approved';
          ?>
          <article class="vehicle-card">
            <div class="vehicle-card-info">
              <div class="vehicle-card-top">
                <span class="plate vehicle-card-plate"><?= e($v['plate_number']) ?></span>
                <?php if ($approvalStatus === 'approved'): ?>
                  <span class="pill pill-inside">Disetujui Admin</span>
                <?php elseif ($approvalStatus === 'rejected'): ?>
                  <span class="pill pill-danger">Ditolak Admin</span>
                <?php else: ?>
                  <span class="pill pill-out">Menunggu Approval</span>
                <?php endif; ?>
              </div>
              <div class="vehicle-card-meta"><?= e(implode(' · ', $detailParts)) ?></div>
              <div class="vehicle-card-status">
                <?php if (!empty($v['active_entry_time'])): ?>
                  <span class="pill pill-inside">Sedang di kampus (<?= e(date('d/m H:i', strtotime($v['active_entry_time']))) ?>)</span>
                <?php else: ?>
                  <span class="muted">Status parkir: Di luar kampus</span>
                <?php endif; ?>
              </div>
              <?php if ($approvalStatus === 'rejected' && !empty($v['rejection_reason'])): ?>
                <div class="alert error" style="margin:8px 0 0;padding:8px 10px;font-size:12px">Alasan ditolak: <?= e($v['rejection_reason']) ?></div>
              <?php endif; ?>
              <?php if (!empty($v['stnk_file'])): ?>
                <div style="margin-top:8px"><a class="link-primary" href="view_stnk.php?vehicle_id=<?= (int)$v['id'] ?>" target="_blank" rel="noopener">Lihat STNK (PDF)</a></div>
              <?php endif; ?>

              <div class="actions actions-wrap" style="margin-top:12px">
                <?php if ($isApproved && !empty($v['pass_token'])): ?>
                  <a class="btn btn-primary" href="pass_card.php?vehicle_id=<?= (int)$v['id'] ?>">Buka Kartu QR</a>
                  <button
                    class="btn btn-success download-pass-btn"
                    type="button"
                    data-pass="<?= e($v['pass_token']) ?>"
                  >Unduh PNG</button>
                  <form method="post" onsubmit="return confirm('Buat ulang token QR Pass untuk kendaraan ini? Kartu QR lama tidak akan berlaku lagi.')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="regenerate_qr">
                    <input type="hidden" name="vehicle_id" value="<?= (int)$v['id'] ?>">
                    <button class="btn btn-light" type="submit">Reset QR</button>
                  </form>
                <?php endif; ?>
                <?php if ($approvalStatus === 'rejected' || $approvalStatus === 'pending'): ?>
                  <form method="post" enctype="multipart/form-data" class="resubmit-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="resubmit_stnk">
                    <input type="hidden" name="vehicle_id" value="<?= (int)$v['id'] ?>">
                    <input type="file" name="stnk_pdf" accept="application/pdf,.pdf" required class="file-compact">
                    <button class="btn btn-primary" type="submit"><?= $approvalStatus === 'rejected' ? 'Kirim Ulang PDF' : 'Ganti PDF' ?></button>
                  </form>
                <?php endif; ?>
                <form method="post" onsubmit="return confirm('Hapus kendaraan <?= e($v['plate_number']) ?>?')">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete_vehicle">
                  <input type="hidden" name="vehicle_id" value="<?= (int)$v['id'] ?>">
                  <button class="btn btn-danger" type="submit">Hapus</button>
                </form>
              </div>
            </div>

            <div class="vehicle-card-qr">
              <?php if ($isApproved && !empty($v['pass_token'])): ?>
                <a href="pass_card.php?vehicle_id=<?= (int)$v['id'] ?>" class="qr-quiet-box qr-clickable" title="Klik untuk memperbesar Kartu QR">
                  <div
                    class="qr-code"
                    data-pass="<?= e($v['pass_token']) ?>"
                    data-plate="<?= e($v['plate_number']) ?>"
                    data-owner="<?= e($userRow['full_name']) ?>"
                    data-role="<?= e($account->getLabel()) ?>"
                    data-identity="<?= e($identityDisplay) ?>"
                    data-department="<?= e($academicDisplay) ?>"
                    data-vehicle="<?= e(implode(' · ', $detailParts)) ?>"
                  ></div>
                </a>
                <small class="muted">Ketuk QR untuk layar penuh</small>
              <?php elseif ($approvalStatus === 'rejected'): ?>
                <span class="muted">Ditolak · Unggah ulang STNK PDF</span>
              <?php else: ?>
                <span class="muted">Terkunci · Menunggu approval admin</span>
              <?php endif; ?>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
      <p class="table-note">QR di atas menggunakan format ringkas beresolusi tinggi sehingga <b>langsung terbaca kamera petugas</b> tanpa perlu mengunduh, atau ketuk QR / klik <b>Buka Kartu QR</b> untuk tampilan layar penuh.</p>
    <?php endif; ?>
  </div>
</section>

<div class="card" style="margin-top:16px">
  <h3 class="card-title"><span class="title-icon">▤</span> Riwayat parkir saya</h3>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>No.</th>
          <th>Nomor polisi</th>
          <th>Jenis</th>
          <th>Keperluan</th>
          <th>Waktu masuk</th>
          <th>Waktu keluar</th>
          <th>Status</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$history): ?>
          <tr><td colspan="7" class="empty">Belum ada riwayat parkir tercatat untuk kendaraan Anda.</td></tr>
        <?php else: foreach ($history as $idx => $r): ?>
          <tr>
            <td><?= $idx + 1 ?></td>
            <td class="plate"><?= e($r['plate_number']) ?></td>
            <td><?= e($r['vehicle_type']) ?></td>
            <td><?= e($r['purpose'] ?: '—') ?></td>
            <td><?= e(date('d/m/Y H:i', strtotime($r['entry_time']))) ?></td>
            <td><?= $r['exit_time'] ? e(date('d/m/Y H:i', strtotime($r['exit_time']))) : '—' ?></td>
            <td>
              <?= $r['exit_time'] ? '<span class="pill pill-out">Sudah keluar</span>' : '<span class="pill pill-inside">Di kampus</span>' ?>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>

<script src="pages/vendor/qrcode.min.js"></script>
<script>
(function () {
  const passContainers = new Map();

  document.querySelectorAll('.qr-code[data-pass]').forEach(function (el) {
    const token = el.dataset.pass;
    const payload = 'UBP:P:' + token;
    passContainers.set(token, { el: el, payload: payload });
    if (window.QRCode) {
      new QRCode(el, {
        text: payload,
        width: 176,
        height: 176,
        colorDark: '#000000',
        colorLight: '#ffffff',
        correctLevel: QRCode.CorrectLevel.L
      });
    } else {
      el.textContent = 'QR tidak dapat dimuat';
    }
  });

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
    return new Promise(function (resolve, reject) {
      const start = Date.now();
      (function poll() {
        const qrCanvas = container.querySelector('canvas');
        if (qrCanvas && qrCanvas.width > 0) {
          resolve(qrCanvas);
          return;
        }
        const qrImg = container.querySelector('img');
        if (qrImg && qrImg.complete && qrImg.naturalWidth > 0) {
          resolve(qrImg);
          return;
        }
        if (Date.now() - start >= timeoutMs) {
          reject(new Error('QR gagal dirender tepat waktu.'));
          return;
        }
        setTimeout(poll, 40);
      })();
    });
  }

  document.querySelectorAll('.download-pass-btn').forEach(function (btn) {
    btn.addEventListener('click', async function () {
      const token = btn.dataset.pass;
      const entry = passContainers.get(token);
      if (!entry || !window.QRCode) {
        if (window.showToast) window.showToast('QR Code belum siap diunduh.', 'error', 3000);
        return;
      }

      if (window.showToast) window.showToast('Menyiapkan file PNG Kartu QR...', 'info', 1800);

      const el = entry.el;
      const tempBox = document.createElement('div');
      tempBox.style.position = 'fixed';
      tempBox.style.left = '-9999px';
      document.body.appendChild(tempBox);

      try {
        new QRCode(tempBox, {
          text: entry.payload,
          width: 340,
          height: 340,
          colorDark: '#000000',
          colorLight: '#ffffff',
          correctLevel: QRCode.CorrectLevel.L
        });

        const qrSource = await waitForQrSource(tempBox, 2500);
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
        ctx.fillText('UNIVERSITAS BUANA PERJUANGAN KARAWANG', 320, 74, 540);

        ctx.fillStyle = '#ffffff';
        ctx.font = 'bold 26px Inter, Arial, sans-serif';
        ctx.fillText('KARTU AKSES PARKIR KAMPUS', 320, 114, 540);

        ctx.fillStyle = '#eaf7fb';
        drawRoundedRect(ctx, 210, 182, 220, 36, 18);
        ctx.fill();
        ctx.fillStyle = '#087fae';
        ctx.font = 'bold 15px Inter, Arial, sans-serif';
        ctx.fillText((el.dataset.role || '').toUpperCase(), 320, 206, 200);

        ctx.fillStyle = '#ffffff';
        drawRoundedRect(ctx, 135, 240, 370, 370, 18);
        ctx.fill();
        ctx.strokeStyle = '#e4eaf2';
        ctx.lineWidth = 2;
        ctx.stroke();

        ctx.drawImage(qrSource, 150, 255, 340, 340);

        ctx.fillStyle = '#10213c';
        ctx.font = 'bold 34px Inter, Arial, sans-serif';
        ctx.fillText(el.dataset.plate || '', 320, 662, 540);

        ctx.fillStyle = '#0784ad';
        ctx.font = '600 16px Inter, Arial, sans-serif';
        ctx.fillText(el.dataset.vehicle || '', 320, 692, 540);

        ctx.strokeStyle = '#e4eaf2';
        ctx.beginPath();
        ctx.moveTo(70, 718);
        ctx.lineTo(570, 718);
        ctx.stroke();

        ctx.fillStyle = '#18263d';
        ctx.font = 'bold 20px Inter, Arial, sans-serif';
        ctx.fillText(el.dataset.owner || '', 320, 754, 540);

        ctx.fillStyle = '#64748b';
        ctx.font = '15px Inter, Arial, sans-serif';
        ctx.fillText('ID: ' + (el.dataset.identity || '—') + '  ·  ' + (el.dataset.department || ''), 320, 784, 540);

        ctx.fillStyle = '#94a3b8';
        ctx.font = '12px Inter, Arial, sans-serif';
        ctx.fillText('Tunjukkan QR Pass ini kepada petugas saat masuk & keluar kampus', 320, 814, 540);

        const safePlate = (el.dataset.plate || 'kendaraan').replace(/[^A-Za-z0-9_-]+/g, '-').toLowerCase();
        const link = document.createElement('a');
        link.download = 'kartu-parkir-' + safePlate + '.png';
        link.href = canvas.toDataURL('image/png');
        link.click();
        if (window.showToast) window.showToast('Kartu QR ' + (el.dataset.plate || '') + ' berhasil diunduh.', 'success', 3500);
      } catch (err) {
        if (window.showToast) window.showToast(err.message || 'Gagal menyiapkan gambar Kartu QR.', 'error', 3500);
      } finally {
        document.body.removeChild(tempBox);
      }
    });
  });
})();
</script>
<?php page_footer(); ?>
