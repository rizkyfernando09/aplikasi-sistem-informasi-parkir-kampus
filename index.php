<?php
require __DIR__ . '/config.php';
require_staff();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $service = new ParkingService($pdo);

    if ($action === 'entry') {
        $plate = normalizePlate((string)($_POST['plate_number'] ?? ''));
        $vehicleType = (string)($_POST['vehicle_type'] ?? '');
        $owner = trim((string)($_POST['owner_name'] ?? ''));
        $purpose = trim((string)($_POST['purpose'] ?? ''));
        $areaId = (int)($_POST['parking_area_id'] ?? 0);
        $vehicle = VehicleFactory::create($vehicleType, $plate, $owner);
        if ($vehicle === null || !$vehicle->isValid()) {
            flash('Nomor polisi (3–15 karakter huruf/angka), nama pengendara, dan jenis kendaraan wajib diisi dengan benar.', 'error');
        } else {
            try {
                $record = new ParkingRecord($vehicle, $purpose, (int)$_SESSION['user_id'], $areaId > 0 ? $areaId : null);
                $service->registerEntry($record);
                flash('Kendaraan berhasil dicatat masuk.');
            } catch (DomainException | InvalidArgumentException $e) {
                flash($e->getMessage(), 'error');
            } catch (Throwable $e) {
                flash('Data kendaraan gagal disimpan. Periksa kembali data dan koneksi database.', 'error');
            }
        }
        header('Location: index.php');
        exit;
    }

    if ($action === 'exit') {
        $id = (int)($_POST['record_id'] ?? 0);
        $success = $service->registerExit($id, (int)$_SESSION['user_id']);
        flash($success ? 'Kendaraan berhasil dicatat keluar.' : 'Data tidak ditemukan atau kendaraan sudah keluar.', $success ? 'success' : 'error');
        header('Location: index.php');
        exit;
    }

    if ($action === 'delete') {
        if (!current_account()->canDeleteRecords()) {
            http_response_code(403);
            exit('Hanya admin yang dapat menghapus catatan.');
        }
        $id = (int)($_POST['record_id'] ?? 0);
        $find = $pdo->prepare('SELECT plate_number FROM parking_records WHERE id = ? LIMIT 1');
        $find->execute([$id]);
        $row = $find->fetch();
        $stmt = $pdo->prepare('DELETE FROM parking_records WHERE id = ?');
        $stmt->execute([$id]);
        if ($stmt->rowCount() > 0 && $row) {
            $service->logActivity((int)$_SESSION['user_id'], 'delete_parking_record', 'Menghapus riwayat parkir #' . $id . ' (' . $row['plate_number'] . ')', 'parking_records', $id);
            flash('Riwayat parkir berhasil dihapus.');
        } else {
            flash('Data riwayat parkir tidak ditemukan.', 'error');
        }
        header('Location: index.php');
        exit;
    }
}

$activeAreas = [];
try {
    $activeAreas = $pdo->query(
        'SELECT pa.id, pa.area_name, pa.area_code, pa.capacity, pa.allowed_vehicle_type,
                (SELECT COUNT(*) FROM parking_records pr WHERE pr.parking_area_id = pa.id AND pr.exit_time IS NULL) AS occupied
         FROM parking_areas pa
         WHERE pa.is_active = 1
         ORDER BY pa.area_name ASC'
    )->fetchAll();
} catch (Throwable $e) {
    $activeAreas = [];
}

$q = trim((string)($_GET['q'] ?? ''));
$status = (string)($_GET['status'] ?? 'all');
if (!in_array($status, ['all', 'inside', 'exited'], true)) {
    $status = 'all';
}
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 25;

$where = [];
$params = [];
if ($q !== '') {
    $where[] = '(pr.plate_number LIKE ? OR pr.owner_name LIKE ? OR pr.purpose LIKE ? OR u.identity_number LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%", "%$q%");
}
if ($status === 'inside') {
    $where[] = 'pr.exit_time IS NULL';
}
if ($status === 'exited') {
    $where[] = 'pr.exit_time IS NOT NULL';
}
$sqlWhere = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$countStmt = $pdo->prepare(
    "SELECT COUNT(*)
     FROM parking_records pr
     LEFT JOIN vehicles v ON pr.vehicle_id = v.id
     LEFT JOIN users u ON v.owner_user_id = u.id
     $sqlWhere"
);
$countStmt->execute($params);
$totalFiltered = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalFiltered / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;

$stmt = $pdo->prepare(
    "SELECT pr.*, u.role AS owner_role, u.identity_number AS owner_identity, pa.area_name,
            TIMESTAMPDIFF(HOUR, pr.entry_time, COALESCE(pr.exit_time, NOW())) AS hours_parked
     FROM parking_records pr
     LEFT JOIN vehicles v ON pr.vehicle_id = v.id
     LEFT JOIN users u ON v.owner_user_id = u.id
     LEFT JOIN parking_areas pa ON pr.parking_area_id = pa.id
     $sqlWhere
     ORDER BY pr.entry_time DESC, pr.id DESC
     LIMIT {$perPage} OFFSET {$offset}"
);
$stmt->execute($params);
$records = $stmt->fetchAll();

$totalToday = (int)$pdo->query("SELECT COUNT(*) FROM parking_records WHERE entry_time >= CURDATE() AND entry_time < CURDATE() + INTERVAL 1 DAY")->fetchColumn();
$insideNow = (int)$pdo->query("SELECT COUNT(*) FROM parking_records WHERE exit_time IS NULL")->fetchColumn();
$exitedToday = (int)$pdo->query("SELECT COUNT(*) FROM parking_records WHERE exit_time >= CURDATE() AND exit_time < CURDATE() + INTERVAL 1 DAY")->fetchColumn();
$totalAll = (int)$pdo->query("SELECT COUNT(*) FROM parking_records")->fetchColumn();
$qrSessionEnabled = get_setting($pdo, 'qr_session_enabled', '1') === '1';

page_header('Dashboard Parkir', 'dashboard');
?>
<section class="hero">
  <div class="hero-copy">
    <div class="eyebrow">UNIVERSITAS BUANA PERJUANGAN KARAWANG</div>
    <h2>Sistem Informasi Parkir Kampus</h2>
    <p>Kelola kendaraan masuk dan keluar secara terstruktur. Pantau aktivitas parkir, kapasitas blok area, telusuri riwayat, dan kelola data dari satu dashboard.</p>
  </div>
  <div class="hero-brand">
    <img src="pages/logo-ubp.jpg" alt="Logo UBP Karawang">
    <div>
      <b>UBP KARAWANG</b>
      <small>Campus Parking Management</small>
    </div>
  </div>
</section>

<div class="page-intro">
  <div>
    <h2>Ringkasan aktivitas</h2>
    <p>Statistik operasional parkir kampus hari ini.</p>
  </div>
  <div class="date-chip">▦ <?= e(format_tanggal_id()) ?></div>
</div>

<section class="stats">
  <div class="stat"><div class="stat-top"><div class="stat-label">Kendaraan masuk hari ini</div><div class="stat-icon">↘</div></div><div class="stat-number"><?= $totalToday ?></div></div>
  <div class="stat"><div class="stat-top"><div class="stat-label">Masih berada di kampus</div><div class="stat-icon">P</div></div><div class="stat-number"><?= $insideNow ?></div></div>
  <div class="stat"><div class="stat-top"><div class="stat-label">Kendaraan keluar hari ini</div><div class="stat-icon">↗</div></div><div class="stat-number"><?= $exitedToday ?></div></div>
  <div class="stat"><div class="stat-top"><div class="stat-label">Total catatan parkir</div><div class="stat-icon">▤</div></div><div class="stat-number"><?= $totalAll ?></div></div>
</section>

<?php if ($activeAreas): ?>
  <section class="area-strip">
    <?php foreach ($activeAreas as $ar): ?>
      <?php
        $cap = (int)($ar['capacity'] ?? 0);
        $occ = (int)($ar['occupied'] ?? 0);
        $availText = $cap > 0 ? ($occ . ' / ' . $cap . ' terisi') : ($occ . ' terparkir');
        $isFull = $cap > 0 && $occ >= $cap;
      ?>
      <div class="area-chip <?= $isFull ? 'area-full' : '' ?>">
        <b><?= e($ar['area_name']) ?> <small>(<?= e($ar['area_code']) ?>)</small></b>
        <span><?= e($ar['allowed_vehicle_type']) ?> · <?= e($availText) ?></span>
      </div>
    <?php endforeach; ?>
  </section>
<?php endif; ?>

<section class="grid-main">
  <div class="card">
    <h3 class="card-title"><span class="title-icon">＋</span> Catat kendaraan masuk</h3>
    <form method="post" autocomplete="off">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="entry">
      <div class="field">
        <label for="plate_number">Nomor polisi *</label>
        <input id="plate_number" name="plate_number" placeholder="Contoh: T 1234 ABC" maxlength="15" required>
      </div>
      <div class="field">
        <label for="vehicle_type">Jenis kendaraan *</label>
        <select id="vehicle_type" name="vehicle_type" required>
          <option value="">Pilih jenis kendaraan</option>
          <option>Motor</option>
          <option>Mobil</option>
          <option>Lainnya</option>
        </select>
      </div>
      <?php if ($activeAreas): ?>
        <div class="field">
          <label for="parking_area_id">Area / Blok Parkir</label>
          <select id="parking_area_id" name="parking_area_id">
            <option value="">Otomatis / Umum</option>
            <?php foreach ($activeAreas as $ar): ?>
              <option value="<?= (int)$ar['id'] ?>"><?= e($ar['area_name']) ?> (<?= e($ar['allowed_vehicle_type']) ?>)</option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php endif; ?>
      <div class="field">
        <label for="owner_name">Nama pengendara *</label>
        <input id="owner_name" name="owner_name" placeholder="Nama pengendara" maxlength="100" required>
      </div>
      <div class="field">
        <label for="purpose">Keperluan</label>
        <input id="purpose" name="purpose" placeholder="Kuliah, kerja, kunjungan..." maxlength="150">
      </div>
      <button class="btn btn-primary full" type="submit">＋ Simpan kendaraan masuk</button>
    </form>
    <p class="table-note">Waktu masuk tercatat otomatis. Pastikan nomor polisi benar sebelum menyimpan.</p>
  </div>

  <div class="card">
    <h3 class="card-title"><span class="title-icon">▤</span> Riwayat kendaraan</h3>
    <form class="filters" method="get">
      <input name="q" value="<?= e($q) ?>" placeholder="Cari nomor polisi, nama, keperluan, NIM/NIDN">
      <select name="status">
        <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>Semua status</option>
        <option value="inside" <?= $status === 'inside' ? 'selected' : '' ?>>Masih di kampus</option>
        <option value="exited" <?= $status === 'exited' ? 'selected' : '' ?>>Sudah keluar</option>
      </select>
      <button class="btn btn-primary" type="submit">Cari</button>
      <a class="btn btn-light" href="index.php">Reset</a>
    </form>

    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>No.</th>
            <th>Nomor polisi</th>
            <th>Jenis</th>
            <th>Pengendara / keperluan</th>
            <th>Masuk</th>
            <th>Keluar</th>
            <th>Status</th>
            <th>QR Sesi</th>
            <th>Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$records): ?>
            <tr><td colspan="9" class="empty">Belum ada data yang cocok.</td></tr>
          <?php else: foreach ($records as $i => $r): ?>
            <?php $isOverdue = empty($r['exit_time']) && (int)($r['hours_parked'] ?? 0) >= 24; ?>
            <tr>
              <td><?= $offset + $i + 1 ?></td>
              <td>
                <span class="plate"><?= e($r['plate_number']) ?></span>
                <?php if (!empty($r['area_name'])): ?>
                  <br><small class="muted"><?= e($r['area_name']) ?></small>
                <?php endif; ?>
              </td>
              <td><?= e($r['vehicle_type']) ?></td>
              <td>
                <?= e($r['owner_name']) ?>
                <?php if (!empty($r['owner_role'])): ?>
                  <span class="badge-role"><?= e(UserAccountFactory::create(0, '', (string)$r['owner_role'])->getLabel()) ?></span>
                <?php endif; ?>
                <br>
                <span class="muted"><?= e($r['purpose'] ?: '—') ?><?= !empty($r['owner_identity']) ? ' · ' . e($r['owner_identity']) : '' ?></span>
              </td>
              <td><?= e(date('d/m/y H:i', strtotime($r['entry_time']))) ?></td>
              <td><?= $r['exit_time'] ? e(date('d/m/y H:i', strtotime($r['exit_time']))) : '—' ?></td>
              <td>
                <?php if (!$r['exit_time']): ?>
                  <span class="pill pill-inside">Di kampus</span>
                  <?php if ($isOverdue): ?>
                    <br><span class="pill pill-danger">&gt; 24 jam</span>
                  <?php endif; ?>
                <?php else: ?>
                  <span class="pill pill-out">Sudah keluar</span>
                <?php endif; ?>
              </td>
              <td>
                <?php if ($qrSessionEnabled && !$r['exit_time'] && !empty($r['qr_token'])): ?>
                  <div class="qr-quiet-box">
                    <div class="qr-code qr-thumb" data-token="<?= e($r['qr_token']) ?>"></div>
                  </div>
                  <div class="actions" style="margin-top:6px">
                    <a class="btn btn-primary btn-xs" href="pass_card.php?session=<?= e($r['qr_token']) ?>">Halaman QR</a>
                    <button
                      type="button"
                      class="btn btn-light btn-xs show-session-qr"
                      data-token="<?= e($r['qr_token']) ?>"
                      data-plate="<?= e($r['plate_number']) ?>"
                      data-owner="<?= e($r['owner_name']) ?>"
                      data-entry="<?= e(date('d/m/Y H:i', strtotime($r['entry_time']))) ?>"
                    >Modal / Cetak</button>
                  </div>
                <?php else: ?>
                  <span class="muted">Tidak aktif</span>
                <?php endif; ?>
              </td>
              <td>
                <div class="actions">
                  <?php if (!$r['exit_time']): ?>
                    <form method="post" onsubmit="return confirm('Catat kendaraan ini keluar sekarang?')">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="exit">
                      <input type="hidden" name="record_id" value="<?= (int)$r['id'] ?>">
                      <button class="btn btn-success" type="submit">Keluar</button>
                    </form>
                  <?php endif; ?>
                  <?php if (current_account()->canDeleteRecords()): ?>
                    <form method="post" onsubmit="return confirm('Hapus catatan ini?')">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="record_id" value="<?= (int)$r['id'] ?>">
                      <button class="btn btn-danger" type="submit">Hapus</button>
                    </form>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>

    <?php if ($totalPages > 1): ?>
      <div class="pagination">
        <span class="muted">Halaman <?= $page ?> dari <?= $totalPages ?> (<?= $totalFiltered ?> data)</span>
        <div class="actions">
          <?php if ($page > 1): ?>
            <a class="btn btn-light" href="?<?= e(http_build_query(['q' => $q, 'status' => $status, 'page' => $page - 1])) ?>">← Sebelumnya</a>
          <?php endif; ?>
          <?php if ($page < $totalPages): ?>
            <a class="btn btn-light" href="?<?= e(http_build_query(['q' => $q, 'status' => $status, 'page' => $page + 1])) ?>">Berikutnya →</a>
          <?php endif; ?>
        </div>
      </div>
    <?php endif; ?>
    <p class="table-note">Gunakan menu Laporan Parkir untuk rekap berdasarkan rentang tanggal dan ekspor CSV.</p>
  </div>
</section>

<div class="card" style="margin-top:16px">
  <h3 class="card-title">Scan QR Akses Parkir (Masuk &amp; Keluar Otomatis)</h3>
  <p class="table-note" style="margin:0 0 12px">Pindai Kartu QR Mahasiswa/Dosen untuk mencatat masuk dan keluar secara otomatis tanpa mengetik nomor polisi, atau pindai QR sesi tamu saat keluar.</p>
  <a class="btn btn-primary" href="scan_qr.php">Buka Scan QR</a>
</div>

<div class="modal-backdrop" id="sessionQrModal" hidden>
  <div class="modal-card" role="dialog" aria-modal="true" aria-labelledby="sessionQrTitle">
    <h3 id="sessionQrTitle" class="card-title">Struk QR Sesi Parkir Tamu</h3>
    <div id="modalQrBox" class="modal-qr-box"></div>
    <div class="summary-list" style="margin-top:12px">
      <div class="summary-row"><span>Nomor Polisi</span><b id="modalQrPlate">—</b></div>
      <div class="summary-row"><span>Pengendara</span><b id="modalQrOwner">—</b></div>
      <div class="summary-row"><span>Waktu Masuk</span><b id="modalQrEntry">—</b></div>
    </div>
    <p class="table-note">Tunjukkan QR ini kepada petugas saat kendaraan akan keluar dari area kampus.</p>
    <div class="actions" style="margin-top:14px;justify-content:flex-end">
      <button type="button" class="btn btn-primary" id="printSessionQr">Cetak Struk</button>
      <button type="button" class="btn btn-light" id="closeSessionQr">Tutup</button>
    </div>
  </div>
</div>

<script src="pages/vendor/qrcode.min.js"></script>
<script>
(function () {
  document.querySelectorAll('.qr-code[data-token]').forEach(function (el) {
    const payload = 'UBP:S:' + el.dataset.token;
    if (window.QRCode) {
      new QRCode(el, {
        text: payload,
        width: 112,
        height: 112,
        colorDark: '#000000',
        colorLight: '#ffffff',
        correctLevel: QRCode.CorrectLevel.L
      });
    } else {
      el.textContent = 'QR gagal dimuat';
    }
  });

  const modal = document.getElementById('sessionQrModal');
  const qrBox = document.getElementById('modalQrBox');
  const plateEl = document.getElementById('modalQrPlate');
  const ownerEl = document.getElementById('modalQrOwner');
  const entryEl = document.getElementById('modalQrEntry');

  document.querySelectorAll('.show-session-qr').forEach(function (btn) {
    btn.addEventListener('click', function () {
      const payload = 'UBP:S:' + btn.dataset.token;
      qrBox.innerHTML = '';
      if (window.QRCode) {
        new QRCode(qrBox, {
          text: payload,
          width: 260,
          height: 260,
          colorDark: '#000000',
          colorLight: '#ffffff',
          correctLevel: QRCode.CorrectLevel.L
        });
      }
      plateEl.textContent = btn.dataset.plate || '—';
      ownerEl.textContent = btn.dataset.owner || '—';
      entryEl.textContent = btn.dataset.entry || '—';
      modal.hidden = false;
      if (window.showToast) window.showToast('Struk QR tamu siap dipindai atau dicetak.', 'info', 2500);
    });
  });

  document.getElementById('closeSessionQr').addEventListener('click', function () {
    modal.hidden = true;
  });
  modal.addEventListener('click', function (e) {
    if (e.target === modal) modal.hidden = true;
  });
  document.getElementById('printSessionQr').addEventListener('click', function () {
    window.print();
  });
})();
</script>
<?php page_footer(); ?>
