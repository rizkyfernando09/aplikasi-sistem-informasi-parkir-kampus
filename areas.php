<?php
require __DIR__ . '/config.php';
require_admin();

$service = new ParkingService($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'create') {
        $name = trim((string)($_POST['area_name'] ?? ''));
        $code = strtoupper(trim((string)($_POST['area_code'] ?? '')));
        $desc = trim((string)($_POST['location_description'] ?? ''));
        $capRaw = trim((string)($_POST['capacity'] ?? ''));
        $capacity = $capRaw !== '' ? max(0, (int)$capRaw) : null;
        $allowed = (string)($_POST['allowed_vehicle_type'] ?? 'Semua');

        if ($name === '' || !preg_match('/^[A-Z0-9_-]{2,20}$/', $code) || !in_array($allowed, ['Semua', 'Motor', 'Mobil', 'Lainnya'], true)) {
            flash('Nama area, kode area (2–20 huruf/angka), dan jenis kendaraan wajib diisi dengan benar.', 'error');
        } else {
            try {
                $stmt = $pdo->prepare(
                    'INSERT INTO parking_areas (area_name, area_code, location_description, capacity, allowed_vehicle_type, is_active) VALUES (?, ?, ?, ?, ?, 1)'
                );
                $stmt->execute([
                    mb_substr($name, 0, 100),
                    $code,
                    $desc !== '' ? mb_substr($desc, 0, 255) : null,
                    $capacity,
                    $allowed,
                ]);
                $newId = (int)$pdo->lastInsertId();
                $service->logActivity((int)$_SESSION['user_id'], 'create_area', 'Menambahkan area parkir ' . $name . ' (' . $code . ')', 'parking_areas', $newId);
                flash('Area parkir berhasil ditambahkan.');
            } catch (PDOException $e) {
                flash('Kode area ' . $code . ' sudah digunakan.', 'error');
            }
        }
        header('Location: areas.php');
        exit;
    }

    if ($action === 'toggle') {
        $id = (int)($_POST['id'] ?? 0);
        $stmt = $pdo->prepare('UPDATE parking_areas SET is_active = IF(is_active = 1, 0, 1) WHERE id = ?');
        $stmt->execute([$id]);
        if ($stmt->rowCount() > 0) {
            $service->logActivity((int)$_SESSION['user_id'], 'toggle_area', 'Mengubah status aktif area parkir #' . $id, 'parking_areas', $id);
            flash('Status area parkir diperbarui.');
        }
        header('Location: areas.php');
        exit;
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $inUse = $pdo->prepare('SELECT id FROM parking_records WHERE parking_area_id = ? AND exit_time IS NULL LIMIT 1');
        $inUse->execute([$id]);
        if ($inUse->fetch()) {
            flash('Area parkir tidak dapat dihapus karena masih ada kendaraan yang tercatat parkir di area ini.', 'error');
        } else {
            $del = $pdo->prepare('DELETE FROM parking_areas WHERE id = ?');
            $del->execute([$id]);
            if ($del->rowCount() > 0) {
                $service->logActivity((int)$_SESSION['user_id'], 'delete_area', 'Menghapus area parkir #' . $id, 'parking_areas', $id);
                flash('Area parkir berhasil dihapus.');
            }
        }
        header('Location: areas.php');
        exit;
    }
}

$areas = $pdo->query(
    'SELECT pa.*,
            (SELECT COUNT(*) FROM parking_records pr WHERE pr.parking_area_id = pa.id AND pr.exit_time IS NULL) AS occupied
     FROM parking_areas pa
     ORDER BY pa.is_active DESC, pa.area_name ASC'
)->fetchAll();

page_header('Area Parkir Kampus', 'areas');
?>
<div class="page-intro">
  <div>
    <h2>Manajemen blok &amp; kapasitas parkir</h2>
    <p>Kelola area/zona parkir di lingkungan kampus agar petugas dapat memantau keterisian slot secara real-time.</p>
  </div>
  <div class="date-chip">◫ Zona Parkir</div>
</div>

<section class="grid-main">
  <div class="card">
    <h3 class="card-title"><span class="title-icon">＋</span> Tambah area parkir</h3>
    <form method="post" autocomplete="off">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <div class="field">
        <label for="area_name">Nama area *</label>
        <input id="area_name" name="area_name" maxlength="100" required placeholder="Contoh: Parkir Motor Gedung A">
      </div>
      <div class="field">
        <label for="area_code">Kode area * (2–20 huruf/angka)</label>
        <input id="area_code" name="area_code" maxlength="20" required placeholder="Contoh: MTR-A">
      </div>
      <div class="field">
        <label for="allowed_vehicle_type">Jenis kendaraan diizinkan *</label>
        <select id="allowed_vehicle_type" name="allowed_vehicle_type" required>
          <option value="Semua">Semua</option>
          <option value="Motor">Motor</option>
          <option value="Mobil">Mobil</option>
          <option value="Lainnya">Lainnya</option>
        </select>
      </div>
      <div class="field">
        <label for="capacity">Kapasitas slot (opsional)</label>
        <input id="capacity" type="number" name="capacity" min="0" max="10000" placeholder="Contoh: 150">
      </div>
      <div class="field">
        <label for="location_description">Deskripsi lokasi</label>
        <input id="location_description" name="location_description" maxlength="255" placeholder="Contoh: Samping Fakultas Ilmu Komputer">
      </div>
      <button class="btn btn-primary full" type="submit">＋ Simpan area parkir</button>
    </form>
  </div>

  <div class="card">
    <h3 class="card-title"><span class="title-icon">◫</span> Daftar area parkir</h3>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Kode</th>
            <th>Nama Area &amp; Lokasi</th>
            <th>Jenis</th>
            <th>Keterisian</th>
            <th>Status</th>
            <th>Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$areas): ?>
            <tr><td colspan="6" class="empty">Belum ada area parkir terdaftar. Tambahkan blok parkir di formulir sebelah kiri.</td></tr>
          <?php else: foreach ($areas as $a): ?>
            <?php
              $cap = (int)($a['capacity'] ?? 0);
              $occ = (int)($a['occupied'] ?? 0);
            ?>
            <tr>
              <td class="plate"><?= e($a['area_code']) ?></td>
              <td>
                <b><?= e($a['area_name']) ?></b>
                <?php if (!empty($a['location_description'])): ?>
                  <br><span class="muted"><?= e($a['location_description']) ?></span>
                <?php endif; ?>
              </td>
              <td><span class="badge-role"><?= e($a['allowed_vehicle_type']) ?></span></td>
              <td><?= $cap > 0 ? ($occ . ' / ' . $cap . ' slot') : ($occ . ' terparkir') ?></td>
              <td><?= (int)$a['is_active'] === 1 ? '<span class="pill pill-inside">Aktif</span>' : '<span class="pill pill-out">Nonaktif</span>' ?></td>
              <td>
                <div class="actions">
                  <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="toggle">
                    <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                    <button class="btn <?= (int)$a['is_active'] === 1 ? 'btn-light' : 'btn-success' ?>" type="submit"><?= (int)$a['is_active'] === 1 ? 'Nonaktifkan' : 'Aktifkan' ?></button>
                  </form>
                  <form method="post" onsubmit="return confirm('Hapus area parkir ini?')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                    <button class="btn btn-danger" type="submit">Hapus</button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</section>
<?php page_footer(); ?>
