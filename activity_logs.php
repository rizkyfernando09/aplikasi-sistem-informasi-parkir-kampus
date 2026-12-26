<?php
require __DIR__ . '/config.php';
require_admin();

$actionFilter = trim((string)($_GET['action_type'] ?? ''));
$q = trim((string)($_GET['q'] ?? ''));
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 30;

$where = [];
$params = [];
if ($actionFilter !== '') {
    $where[] = 'al.action = ?';
    $params[] = $actionFilter;
}
if ($q !== '') {
    $where[] = '(al.description LIKE ? OR u.full_name LIKE ? OR u.username LIKE ? OR al.ip_address LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%", "%$q%");
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$cntStmt = $pdo->prepare(
    "SELECT COUNT(*) FROM activity_logs al LEFT JOIN users u ON u.id = al.user_id $whereSql"
);
$cntStmt->execute($params);
$total = (int)$cntStmt->fetchColumn();
$totalPages = max(1, (int)ceil($total / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;

$stmt = $pdo->prepare(
    "SELECT al.*, u.full_name, u.username, u.role
     FROM activity_logs al
     LEFT JOIN users u ON u.id = al.user_id
     $whereSql
     ORDER BY al.created_at DESC, al.id DESC
     LIMIT {$perPage} OFFSET {$offset}"
);
$stmt->execute($params);
$logs = $stmt->fetchAll();

$actionTypes = $pdo->query('SELECT DISTINCT action FROM activity_logs ORDER BY action ASC')->fetchAll(PDO::FETCH_COLUMN);

page_header('Log Aktivitas Sistem', 'logs');
?>
<div class="page-intro">
  <div>
    <h2>Jejak audit aktivitas</h2>
    <p>Pantau seluruh aktivitas penting pengguna, petugas, dan administrator di sistem parkir kampus.</p>
  </div>
  <div class="date-chip">☰ Audit Trail</div>
</div>

<div class="card">
  <h3 class="card-title"><span class="title-icon">☰</span> Riwayat aktivitas</h3>
  <form class="filters" method="get">
    <input name="q" value="<?= e($q) ?>" placeholder="Cari deskripsi, nama pengguna, atau IP">
    <select name="action_type">
      <option value="">Semua jenis aksi</option>
      <?php foreach ($actionTypes as $at): ?>
        <option value="<?= e($at) ?>" <?= $actionFilter === $at ? 'selected' : '' ?>><?= e($at) ?></option>
      <?php endforeach; ?>
    </select>
    <button class="btn btn-primary" type="submit">Filter</button>
    <a class="btn btn-light" href="activity_logs.php">Reset</a>
  </form>

  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Waktu</th>
          <th>Pengguna</th>
          <th>Aksi</th>
          <th>Deskripsi</th>
          <th>IP Address</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$logs): ?>
          <tr><td colspan="5" class="empty">Belum ada catatan aktivitas yang cocok.</td></tr>
        <?php else: foreach ($logs as $l): ?>
          <tr>
            <td><?= e(date('d/m/Y H:i:s', strtotime($l['created_at']))) ?></td>
            <td>
              <b><?= e($l['full_name'] ?: 'Sistem') ?></b>
              <?php if (!empty($l['username'])): ?>
                <br><span class="muted">@<?= e($l['username']) ?></span>
              <?php endif; ?>
            </td>
            <td><span class="badge-role"><?= e($l['action']) ?></span></td>
            <td class="wrap-cell"><?= e($l['description'] ?: '—') ?></td>
            <td><?= e($l['ip_address'] ?: '—') ?></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>

  <?php if ($totalPages > 1): ?>
    <div class="pagination">
      <span class="muted">Halaman <?= $page ?> dari <?= $totalPages ?> (<?= $total ?> log)</span>
      <div class="actions">
        <?php if ($page > 1): ?>
          <a class="btn btn-light" href="?<?= e(http_build_query(['q' => $q, 'action_type' => $actionFilter, 'page' => $page - 1])) ?>">← Sebelumnya</a>
        <?php endif; ?>
        <?php if ($page < $totalPages): ?>
          <a class="btn btn-light" href="?<?= e(http_build_query(['q' => $q, 'action_type' => $actionFilter, 'page' => $page + 1])) ?>">Berikutnya →</a>
        <?php endif; ?>
      </div>
    </div>
  <?php endif; ?>
</div>
<?php page_footer(); ?>
