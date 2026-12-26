<?php
require __DIR__ . '/config.php';
require_admin();

$service = new ParkingService($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $vehicleId = (int)($_POST['vehicle_id'] ?? 0);
    $returnStatus = (string)($_POST['return_status'] ?? 'pending');
    if (!in_array($returnStatus, ['pending', 'approved', 'rejected', 'all'], true)) {
        $returnStatus = 'pending';
    }

    if ($action === 'approve') {
        try {
            $service->approveVehicle($vehicleId, (int)$_SESSION['user_id']);
            flash('Kendaraan berhasil disetujui. QR Pass kendaraan kini aktif dan dapat digunakan.');
        } catch (DomainException | InvalidArgumentException $e) {
            flash($e->getMessage(), 'error');
        } catch (Throwable $e) {
            flash('Gagal menyetujui pengajuan kendaraan.', 'error');
        }
        header('Location: approvals.php?status=' . urlencode($returnStatus));
        exit;
    }

    if ($action === 'reject') {
        $reason = trim((string)($_POST['rejection_reason'] ?? ''));
        if ($reason === '') {
            $reason = 'Dokumen STNK PDF tidak jelas atau tidak sesuai dengan data kendaraan.';
        }
        try {
            $service->rejectVehicle($vehicleId, (int)$_SESSION['user_id'], $reason);
            flash('Pengajuan kendaraan ditolak dengan alasan yang dicatat.');
        } catch (DomainException | InvalidArgumentException $e) {
            flash($e->getMessage(), 'error');
        } catch (Throwable $e) {
            flash('Gagal menolak pengajuan kendaraan.', 'error');
        }
        header('Location: approvals.php?status=' . urlencode($returnStatus));
        exit;
    }
}

$statusFilter = (string)($_GET['status'] ?? 'pending');
if (!in_array($statusFilter, ['pending', 'approved', 'rejected', 'all'], true)) {
    $statusFilter = 'pending';
}
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 25;

$whereSql = $statusFilter !== 'all' ? 'WHERE v.approval_status = ?' : '';
$params = $statusFilter !== 'all' ? [$statusFilter] : [];

$countPending = (int)$pdo->query("SELECT COUNT(*) FROM vehicles v JOIN users u ON u.id = v.owner_user_id WHERE v.approval_status = 'pending'")->fetchColumn();
$countApproved = (int)$pdo->query("SELECT COUNT(*) FROM vehicles v JOIN users u ON u.id = v.owner_user_id WHERE v.approval_status = 'approved'")->fetchColumn();
$countRejected = (int)$pdo->query("SELECT COUNT(*) FROM vehicles v JOIN users u ON u.id = v.owner_user_id WHERE v.approval_status = 'rejected'")->fetchColumn();
$countTotal = $countPending + $countApproved + $countRejected;

$filteredTotal = $statusFilter === 'pending' ? $countPending : ($statusFilter === 'approved' ? $countApproved : ($statusFilter === 'rejected' ? $countRejected : $countTotal));
$totalPages = max(1, (int)ceil($filteredTotal / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;

$stmt = $pdo->prepare(
    "SELECT v.*,
            u.full_name AS owner_full_name, u.username, u.role, u.identity_number, u.faculty, u.study_program, u.email,
            adm.full_name AS approved_by_name
     FROM vehicles v
     JOIN users u ON u.id = v.owner_user_id
     LEFT JOIN users adm ON adm.id = v.approved_by
     $whereSql
     ORDER BY FIELD(v.approval_status, 'pending', 'rejected', 'approved'), v.created_at DESC, v.id DESC
     LIMIT {$perPage} OFFSET {$offset}"
);
$stmt->execute($params);
$vehicles = $stmt->fetchAll();

page_header('Approval Kendaraan & STNK', 'approvals');
?>
<div class="page-intro">
  <div>
    <h2>Verifikasi bukti STNK kendaraan</h2>
    <p>Periksa dokumen scan STNK (PDF) milik Mahasiswa dan Dosen sebelum mengaktifkan QR Pass parkir mereka.</p>
  </div>
  <div class="date-chip">✓ Approval STNK</div>
</div>

<section class="stats">
  <div class="stat">
    <div class="stat-top"><div class="stat-label">Menunggu approval</div><div class="stat-icon">!</div></div>
    <div class="stat-number"><?= $countPending ?></div>
  </div>
  <div class="stat">
    <div class="stat-top"><div class="stat-label">Sudah disetujui</div><div class="stat-icon">✓</div></div>
    <div class="stat-number"><?= $countApproved ?></div>
  </div>
  <div class="stat">
    <div class="stat-top"><div class="stat-label">Ditolak</div><div class="stat-icon">✕</div></div>
    <div class="stat-number"><?= $countRejected ?></div>
  </div>
  <div class="stat">
    <div class="stat-top"><div class="stat-label">Total pengajuan</div><div class="stat-icon">▤</div></div>
    <div class="stat-number"><?= $countTotal ?></div>
  </div>
</section>

<div class="card">
  <h3 class="card-title"><span class="title-icon">✓</span> Daftar verifikasi kendaraan</h3>
  <form class="filters" method="get">
    <select name="status">
      <option value="pending" <?= $statusFilter === 'pending' ? 'selected' : '' ?>>Menunggu approval (<?= $countPending ?>)</option>
      <option value="approved" <?= $statusFilter === 'approved' ? 'selected' : '' ?>>Disetujui (<?= $countApproved ?>)</option>
      <option value="rejected" <?= $statusFilter === 'rejected' ? 'selected' : '' ?>>Ditolak (<?= $countRejected ?>)</option>
      <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>Semua status (<?= $countTotal ?>)</option>
    </select>
    <button class="btn btn-primary" type="submit">Tampilkan</button>
    <a class="btn btn-light" href="approvals.php">Reset</a>
  </form>

  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>No.</th>
          <th>Pemilik &amp; Akademik</th>
          <th>Kendaraan</th>
          <th>Bukti STNK (PDF)</th>
          <th>Status</th>
          <th>Aksi Admin</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$vehicles): ?>
          <tr><td colspan="6" class="empty">Tidak ada data pengajuan kendaraan pada filter ini.</td></tr>
        <?php else: foreach ($vehicles as $i => $v): ?>
          <?php
            $roleLabel = UserAccountFactory::create((int)$v['owner_user_id'], (string)$v['owner_full_name'], (string)$v['role'])->getLabel();
            $brandModel = trim(((string)($v['brand'] ?? '')) . ' ' . ((string)($v['model'] ?? '')));
            $vehDetails = array_filter([$v['vehicle_type'], $brandModel, $v['color'] ?? '']);
          ?>
          <tr>
            <td><?= $offset + $i + 1 ?></td>
            <td>
              <b><?= e($v['owner_full_name']) ?></b>
              <span class="badge-role"><?= e($roleLabel) ?></span><br>
              <span class="muted">
                <?= e($v['identity_number'] ?: '—') ?>
                <?= !empty($v['study_program']) ? ' · ' . e($v['study_program']) : '' ?>
                <?= !empty($v['faculty']) ? ' (' . e($v['faculty']) . ')' : '' ?>
              </span>
            </td>
            <td>
              <span class="plate"><?= e($v['plate_number']) ?></span><br>
              <span class="muted"><?= e(implode(' · ', $vehDetails)) ?></span>
            </td>
            <td>
              <?php if (!empty($v['stnk_file'])): ?>
                <a class="btn btn-light" href="view_stnk.php?vehicle_id=<?= (int)$v['id'] ?>" target="_blank" rel="noopener">Lihat STNK (PDF)</a>
              <?php else: ?>
                <span class="muted">Belum diunggah</span>
              <?php endif; ?>
            </td>
            <td>
              <?php if ($v['approval_status'] === 'approved'): ?>
                <span class="pill pill-inside">Disetujui</span>
                <?php if (!empty($v['approved_at'])): ?>
                  <br><small class="muted"><?= e(date('d/m/Y H:i', strtotime($v['approved_at']))) ?></small>
                <?php endif; ?>
              <?php elseif ($v['approval_status'] === 'rejected'): ?>
                <span class="pill pill-danger">Ditolak</span>
                <?php if (!empty($v['rejection_reason'])): ?>
                  <br><small class="muted"><?= e($v['rejection_reason']) ?></small>
                <?php endif; ?>
              <?php else: ?>
                <span class="pill pill-out">Menunggu approval</span>
              <?php endif; ?>
            </td>
            <td>
              <div class="actions">
                <?php if ($v['approval_status'] !== 'approved'): ?>
                  <form method="post" onsubmit="return confirm('Setujui STNK dan aktifkan QR Pass kendaraan <?= e($v['plate_number']) ?>?')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="approve">
                    <input type="hidden" name="vehicle_id" value="<?= (int)$v['id'] ?>">
                    <input type="hidden" name="return_status" value="<?= e($statusFilter) ?>">
                    <button class="btn btn-success" type="submit">Setujui QR</button>
                  </form>
                <?php endif; ?>
                <?php if ($v['approval_status'] !== 'rejected'): ?>
                  <button
                    type="button"
                    class="btn btn-danger open-reject-modal"
                    data-vehicle-id="<?= (int)$v['id'] ?>"
                    data-plate="<?= e($v['plate_number']) ?>"
                  >Tolak</button>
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
      <span class="muted">Halaman <?= $page ?> dari <?= $totalPages ?> (<?= $filteredTotal ?> data)</span>
      <div class="actions">
        <?php if ($page > 1): ?>
          <a class="btn btn-light" href="?<?= e(http_build_query(['status' => $statusFilter, 'page' => $page - 1])) ?>">← Sebelumnya</a>
        <?php endif; ?>
        <?php if ($page < $totalPages): ?>
          <a class="btn btn-light" href="?<?= e(http_build_query(['status' => $statusFilter, 'page' => $page + 1])) ?>">Berikutnya →</a>
        <?php endif; ?>
      </div>
    </div>
  <?php endif; ?>
  <p class="table-note">QR Pass kendaraan tidak dapat diunduh maupun dipindai petugas sebelum statusnya <b>Disetujui</b>.</p>
</div>

<div class="modal-backdrop" id="rejectModal" hidden>
  <div class="modal-card" role="dialog" aria-modal="true" aria-labelledby="rejectModalTitle">
    <h3 id="rejectModalTitle" class="card-title">Tolak Pengajuan STNK</h3>
    <p class="table-note" style="margin:0 0 12px">Kendaraan: <b id="rejectPlateLabel">—</b></p>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="reject">
      <input type="hidden" name="vehicle_id" id="rejectVehicleId" value="">
      <input type="hidden" name="return_status" value="<?= e($statusFilter) ?>">
      <div class="field">
        <label for="rejectReasonInput">Alasan penolakan *</label>
        <textarea id="rejectReasonInput" name="rejection_reason" rows="3" maxlength="255" required placeholder="Contoh: Foto/scan STNK tidak jelas atau nomor polisi tidak sesuai"></textarea>
      </div>
      <div class="actions" style="justify-content:flex-end">
        <button type="button" class="btn btn-light" id="cancelRejectModal">Batal</button>
        <button type="submit" class="btn btn-danger">Konfirmasi Tolak</button>
      </div>
    </form>
  </div>
</div>

<script>
(function () {
  const modal = document.getElementById('rejectModal');
  const vehicleInput = document.getElementById('rejectVehicleId');
  const plateLabel = document.getElementById('rejectPlateLabel');
  const reasonInput = document.getElementById('rejectReasonInput');

  document.querySelectorAll('.open-reject-modal').forEach(function (btn) {
    btn.addEventListener('click', function () {
      vehicleInput.value = btn.dataset.vehicleId || '';
      plateLabel.textContent = btn.dataset.plate || '—';
      reasonInput.value = 'Foto/scan STNK tidak jelas atau nomor polisi tidak sesuai.';
      modal.hidden = false;
      reasonInput.focus();
    });
  });

  document.getElementById('cancelRejectModal').addEventListener('click', function () {
    modal.hidden = true;
  });
  modal.addEventListener('click', function (e) {
    if (e.target === modal) modal.hidden = true;
  });
})();
</script>
<?php page_footer(); ?>
