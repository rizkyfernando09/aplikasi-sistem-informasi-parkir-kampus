<?php
require __DIR__ . '/config.php';
require_staff();

$start = (string)($_GET['start'] ?? date('Y-m-01'));
$end = (string)($_GET['end'] ?? date('Y-m-d'));
$vehicleType = (string)($_GET['vehicle_type'] ?? 'all');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start)) {
    $start = date('Y-m-01');
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $end)) {
    $end = date('Y-m-d');
}
$dateSwapped = false;
if ($start > $end) {
    [$start, $end] = [$end, $start];
    $dateSwapped = true;
}
if (!in_array($vehicleType, ['all', 'Motor', 'Mobil', 'Lainnya'], true)) {
    $vehicleType = 'all';
}

$where = ['pr.entry_time >= ? AND pr.entry_time < DATE_ADD(?, INTERVAL 1 DAY)'];
$params = [$start . ' 00:00:00', $end];
if ($vehicleType !== 'all') {
    $where[] = 'pr.vehicle_type = ?';
    $params[] = $vehicleType;
}
$whereSql = 'WHERE ' . implode(' AND ', $where);

if (($_GET['export'] ?? '') === 'csv') {
    $csvStmt = $pdo->prepare(
        "SELECT pr.*, pa.area_name
         FROM parking_records pr
         LEFT JOIN parking_areas pa ON pr.parking_area_id = pa.id
         $whereSql
         ORDER BY pr.entry_time DESC, pr.id DESC"
    );
    $csvStmt->execute($params);
    $allRows = $csvStmt->fetchAll();

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="laporan-parkir-' . $start . '-sampai-' . $end . '.csv"');
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
    fputcsv($out, ['No', 'Nomor Polisi', 'Jenis Kendaraan', 'Area Parkir', 'Nama Pengendara', 'Keperluan', 'Waktu Masuk', 'Waktu Keluar', 'Status']);
    foreach ($allRows as $i => $r) {
        fputcsv($out, [
            $i + 1,
            csv_safe($r['plate_number']),
            csv_safe($r['vehicle_type']),
            csv_safe($r['area_name'] ?: 'Umum'),
            csv_safe($r['owner_name']),
            csv_safe($r['purpose']),
            csv_safe($r['entry_time']),
            csv_safe($r['exit_time']),
            $r['exit_time'] ? 'Sudah keluar' : 'Masih di kampus',
        ]);
    }
    fclose($out);
    exit;
}

$statStmt = $pdo->prepare(
    "SELECT COUNT(*) AS total_all,
            SUM(CASE WHEN pr.exit_time IS NOT NULL THEN 1 ELSE 0 END) AS total_exited
     FROM parking_records pr
     $whereSql"
);
$statStmt->execute($params);
$statRow = $statStmt->fetch() ?: ['total_all' => 0, 'total_exited' => 0];
$total = (int)$statRow['total_all'];
$exited = (int)$statRow['total_exited'];
$inside = $total - $exited;

$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 50;
$totalPages = max(1, (int)ceil($total / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;

$stmt = $pdo->prepare(
    "SELECT pr.*, pa.area_name
     FROM parking_records pr
     LEFT JOIN parking_areas pa ON pr.parking_area_id = pa.id
     $whereSql
     ORDER BY pr.entry_time DESC, pr.id DESC
     LIMIT {$perPage} OFFSET {$offset}"
);
$stmt->execute($params);
$records = $stmt->fetchAll();

page_header('Laporan Parkir', 'reports');
?>
<div class="page-intro">
  <div>
    <h2>Rekap kendaraan</h2>
    <p>Lihat catatan berdasarkan periode dan unduh dalam format CSV untuk dokumentasi.</p>
  </div>
  <div class="date-chip">▤ Laporan operasional</div>
</div>

<?php if ($dateSwapped): ?>
  <div class="alert error">Tanggal awal lebih besar dari tanggal akhir; rentang tanggal otomatis ditukar agar data tetap dapat ditampilkan.</div>
<?php endif; ?>

<div class="card" style="margin-bottom:16px">
  <form class="filters" method="get">
    <div class="field" style="margin:0;min-width:145px">
      <label for="start">Dari tanggal</label>
      <input id="start" type="date" name="start" value="<?= e($start) ?>">
    </div>
    <div class="field" style="margin:0;min-width:145px">
      <label for="end">Sampai tanggal</label>
      <input id="end" type="date" name="end" value="<?= e($end) ?>">
    </div>
    <div class="field" style="margin:0;min-width:145px">
      <label for="vehicle_type">Jenis kendaraan</label>
      <select id="vehicle_type" name="vehicle_type">
        <option value="all" <?= $vehicleType === 'all' ? 'selected' : '' ?>>Semua jenis</option>
        <option value="Motor" <?= $vehicleType === 'Motor' ? 'selected' : '' ?>>Motor</option>
        <option value="Mobil" <?= $vehicleType === 'Mobil' ? 'selected' : '' ?>>Mobil</option>
        <option value="Lainnya" <?= $vehicleType === 'Lainnya' ? 'selected' : '' ?>>Lainnya</option>
      </select>
    </div>
    <button class="btn btn-primary" type="submit" style="align-self:end">Tampilkan</button>
    <a class="btn btn-light" style="align-self:end" href="reports.php?<?= e(http_build_query(['start' => $start, 'end' => $end, 'vehicle_type' => $vehicleType, 'export' => 'csv'])) ?>">Unduh CSV</a>
  </form>
</div>

<section class="stats">
  <div class="stat"><div class="stat-top"><div class="stat-label">Total kendaraan masuk</div><div class="stat-icon">↘</div></div><div class="stat-number"><?= $total ?></div></div>
  <div class="stat"><div class="stat-top"><div class="stat-label">Sudah keluar</div><div class="stat-icon">↗</div></div><div class="stat-number"><?= $exited ?></div></div>
  <div class="stat"><div class="stat-top"><div class="stat-label">Masih di kampus</div><div class="stat-icon">P</div></div><div class="stat-number"><?= $inside ?></div></div>
  <div class="stat"><div class="stat-top"><div class="stat-label">Periode</div><div class="stat-icon">▦</div></div><div class="stat-number stat-number-sm"><?= e(date('d/m/y', strtotime($start))) ?> – <?= e(date('d/m/y', strtotime($end))) ?></div></div>
</section>

<div class="card">
  <h3 class="card-title"><span class="title-icon">▤</span> Detail laporan</h3>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>No.</th>
          <th>Nomor polisi</th>
          <th>Jenis</th>
          <th>Area</th>
          <th>Pengendara</th>
          <th>Keperluan</th>
          <th>Waktu masuk</th>
          <th>Waktu keluar</th>
          <th>Status</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$records): ?>
          <tr><td colspan="9" class="empty">Tidak ada catatan untuk periode ini.</td></tr>
        <?php else: foreach ($records as $i => $r): ?>
          <tr>
            <td><?= $offset + $i + 1 ?></td>
            <td class="plate"><?= e($r['plate_number']) ?></td>
            <td><?= e($r['vehicle_type']) ?></td>
            <td><?= e($r['area_name'] ?: 'Umum') ?></td>
            <td><?= e($r['owner_name']) ?></td>
            <td><?= e($r['purpose'] ?: '—') ?></td>
            <td><?= e(date('d/m/Y H:i', strtotime($r['entry_time']))) ?></td>
            <td><?= $r['exit_time'] ? e(date('d/m/Y H:i', strtotime($r['exit_time']))) : '—' ?></td>
            <td><?= $r['exit_time'] ? '<span class="pill pill-out">Sudah keluar</span>' : '<span class="pill pill-inside">Di kampus</span>' ?></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>

  <?php if ($totalPages > 1): ?>
    <div class="pagination">
      <span class="muted">Halaman <?= $page ?> dari <?= $totalPages ?> (<?= $total ?> data)</span>
      <div class="actions">
        <?php if ($page > 1): ?>
          <a class="btn btn-light" href="?<?= e(http_build_query(['start' => $start, 'end' => $end, 'vehicle_type' => $vehicleType, 'page' => $page - 1])) ?>">← Sebelumnya</a>
        <?php endif; ?>
        <?php if ($page < $totalPages): ?>
          <a class="btn btn-light" href="?<?= e(http_build_query(['start' => $start, 'end' => $end, 'vehicle_type' => $vehicleType, 'page' => $page + 1])) ?>">Berikutnya →</a>
        <?php endif; ?>
      </div>
    </div>
  <?php endif; ?>
  <p class="table-note">Ekspor CSV telah dilengkapi sanitasi karakter formula sehingga aman dibuka di Microsoft Excel atau LibreOffice Calc.</p>
</div>
<?php page_footer(); ?>
