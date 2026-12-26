<?php
require __DIR__ . '/config.php';
require_admin();

$catalog = CampusCatalog::faculties();
$roleIds = [
    'admin' => 1,
    'petugas' => 2,
    'mahasiswa' => 3,
    'dosen' => 4,
];
$service = new ParkingService($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $name = trim((string)($_POST['full_name'] ?? ''));
        $username = trim((string)($_POST['username'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $phone = trim((string)($_POST['phone'] ?? ''));
        $address = trim((string)($_POST['address'] ?? ''));
        $identityNumber = trim((string)($_POST['identity_number'] ?? ''));
        $facultyInput = trim((string)($_POST['faculty'] ?? ''));
        $studyProgramInput = trim((string)($_POST['study_program'] ?? ''));
        $unitInput = trim((string)($_POST['unit_work'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $role = (string)($_POST['role'] ?? 'petugas');

        if ($name === '' || !preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username) || strlen($password) < 8 || !isset($roleIds[$role])) {
            flash('Isi nama, username 3–50 karakter, kata sandi minimal 8 karakter, dan peran yang valid.', 'error');
        } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('Format alamat email tidak valid.', 'error');
        } elseif ($phone !== '' && !preg_match('/^[0-9+\-\s()]{9,20}$/', $phone)) {
            flash('Format nomor HP tidak valid (9–20 karakter angka).', 'error');
        } else {
            try {
                $faculty = null;
                $studyProgram = null;
                $department = $unitInput !== '' ? mb_substr($unitInput, 0, 100) : null;

                if (in_array($role, ['mahasiswa', 'dosen'], true)) {
                    $academic = CampusCatalog::validate($facultyInput, $studyProgramInput);
                    $faculty = $academic['faculty'];
                    $studyProgram = $academic['study_program'];
                    $department = mb_substr($studyProgram . ' · ' . $faculty, 0, 100);
                }

                $stmt = $pdo->prepare(
                    'INSERT INTO users (role_id, full_name, username, identity_number, faculty, study_program, department, phone, address, email, password_hash, role)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([
                    $roleIds[$role],
                    $name,
                    $username,
                    $identityNumber !== '' ? $identityNumber : null,
                    $faculty,
                    $studyProgram,
                    $department,
                    $phone !== '' ? $phone : null,
                    $address !== '' ? $address : null,
                    $email !== '' ? $email : null,
                    password_hash($password, PASSWORD_DEFAULT),
                    $role,
                ]);
                $newUserId = (int)$pdo->lastInsertId();
                $service->logActivity((int)$_SESSION['user_id'], 'create_user', 'Membuat akun baru ' . $username . ' (' . $role . ')', 'users', $newUserId);
                flash('Pengguna baru berhasil dibuat.');
            } catch (InvalidArgumentException $ex) {
                flash($ex->getMessage(), 'error');
            } catch (PDOException $ex) {
                flash('Username, email, atau NIM/NIDN sudah digunakan. Silakan periksa kembali.', 'error');
            }
        }
        header('Location: users.php');
        exit;
    }

    if ($action === 'toggle') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id === (int)$_SESSION['user_id']) {
            flash('Akun yang sedang digunakan tidak dapat dinonaktifkan sendiri.', 'error');
        } else {
            $stmt = $pdo->prepare('UPDATE users SET is_active = IF(is_active = 1, 0, 1) WHERE id = ?');
            $stmt->execute([$id]);
            if ($stmt->rowCount() > 0) {
                $service->logActivity((int)$_SESSION['user_id'], 'toggle_user', 'Mengubah status aktif akun #' . $id, 'users', $id);
                flash('Status akun berhasil diperbarui.');
            } else {
                flash('Akun tidak ditemukan.', 'error');
            }
        }
        header('Location: users.php');
        exit;
    }

    if ($action === 'reset_password') {
        $id = (int)($_POST['id'] ?? 0);
        $newPassword = (string)($_POST['new_password'] ?? '');
        if ($id <= 0) {
            flash('ID akun tidak valid.', 'error');
        } elseif (strlen($newPassword) < 8) {
            flash('Kata sandi baru minimal 8 karakter.', 'error');
        } else {
            $stmt = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
            $stmt->execute([password_hash($newPassword, PASSWORD_DEFAULT), $id]);
            if ($stmt->rowCount() > 0) {
                $service->logActivity((int)$_SESSION['user_id'], 'reset_user_password', 'Mereset kata sandi akun #' . $id, 'users', $id);
                flash('Kata sandi akun berhasil direset.');
            } else {
                flash('Akun tidak ditemukan.', 'error');
            }
        }
        header('Location: users.php');
        exit;
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) {
            flash('ID akun tidak valid.', 'error');
        } elseif ($id === (int)$_SESSION['user_id']) {
            flash('Akun yang sedang digunakan tidak dapat dihapus.', 'error');
        } else {
            $activeParked = $pdo->prepare(
                'SELECT pr.id FROM parking_records pr
                 JOIN vehicles v ON pr.vehicle_id = v.id
                 WHERE v.owner_user_id = ? AND pr.exit_time IS NULL
                 LIMIT 1'
            );
            $activeParked->execute([$id]);
            if ($activeParked->fetch()) {
                flash('Akun tidak dapat dihapus karena kendaraannya masih tercatat berada di dalam kampus. Catat keluar terlebih dahulu.', 'error');
            } else {
                $stnkFilesToDelete = [];
                $pdo->beginTransaction();
                try {
                    $uRowStmt = $pdo->prepare('SELECT username FROM users WHERE id = ? LIMIT 1');
                    $uRowStmt->execute([$id]);
                    $uRow = $uRowStmt->fetch();
                    if (!$uRow) {
                        $pdo->rollBack();
                        flash('Akun tidak ditemukan.', 'error');
                        header('Location: users.php');
                        exit;
                    }

                    $vehStmt = $pdo->prepare('SELECT stnk_file FROM vehicles WHERE owner_user_id = ?');
                    $vehStmt->execute([$id]);
                    foreach ($vehStmt->fetchAll() as $vr) {
                        if (!empty($vr['stnk_file'])) {
                            $stnkFilesToDelete[] = (string)$vr['stnk_file'];
                        }
                    }

                    $pdo->prepare('DELETE FROM vehicles WHERE owner_user_id = ?')->execute([$id]);
                    $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
                    $service->logActivity((int)$_SESSION['user_id'], 'delete_user', 'Menghapus akun ' . $uRow['username'] . ' beserta kendaraan terdaftarnya', 'users', $id);
                    $pdo->commit();

                    foreach ($stnkFilesToDelete as $filePath) {
                        StnkUploadHelper::deleteStoredFile($filePath, __DIR__);
                    }
                    flash('Akun beserta kendaraan dan dokumen STNK terkait berhasil dihapus.');
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    flash('Gagal menghapus akun.', 'error');
                }
            }
        }
        header('Location: users.php');
        exit;
    }
}

$q = trim((string)($_GET['q'] ?? ''));
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 25;

$roleCountsRows = $pdo->query('SELECT role, COUNT(*) AS cnt FROM users GROUP BY role')->fetchAll();
$roleCounts = ['admin' => 0, 'petugas' => 0, 'mahasiswa' => 0, 'dosen' => 0];
$totalUsersAll = 0;
foreach ($roleCountsRows as $rc) {
    $roleCounts[(string)$rc['role']] = (int)$rc['cnt'];
    $totalUsersAll += (int)$rc['cnt'];
}

$whereSql = '';
$params = [];
if ($q !== '') {
    $whereSql = 'WHERE full_name LIKE ? OR username LIKE ? OR email LIKE ? OR identity_number LIKE ?';
    array_push($params, "%$q%", "%$q%", "%$q%", "%$q%");
}

$cntStmt = $pdo->prepare("SELECT COUNT(*) FROM users $whereSql");
$cntStmt->execute($params);
$filteredTotal = (int)$cntStmt->fetchColumn();
$totalPages = max(1, (int)ceil($filteredTotal / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;

$usersStmt = $pdo->prepare(
    "SELECT id, full_name, username, email, phone, identity_number, faculty, study_program, department, role, is_active, created_at
     FROM users
     $whereSql
     ORDER BY created_at DESC, id DESC
     LIMIT {$perPage} OFFSET {$offset}"
);
$usersStmt->execute($params);
$users = $usersStmt->fetchAll();

page_header('Kelola Pengguna', 'users');
?>
<div class="page-intro">
  <div>
    <h2>Akun sivitas &amp; petugas parkir</h2>
    <p>Admin dapat menambah akun Administrator, Petugas Parkir, Mahasiswa, maupun Dosen, mereset kata sandi, serta mengelola status aktif akun.</p>
  </div>
  <div class="date-chip">♙ Administrasi pengguna</div>
</div>

<section class="two-col">
  <div class="card">
    <h3 class="card-title"><span class="title-icon">＋</span> Tambah pengguna</h3>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <div class="field">
        <label for="user_role">Peran</label>
        <select id="user_role" name="role">
          <option value="mahasiswa">Mahasiswa</option>
          <option value="dosen">Dosen</option>
          <option value="petugas">Petugas Parkir</option>
          <option value="admin">Administrator</option>
        </select>
      </div>
      <div class="field">
        <label for="u_full_name">Nama lengkap *</label>
        <input id="u_full_name" name="full_name" maxlength="100" required placeholder="Nama lengkap pengguna">
      </div>
      <div class="two-col">
        <div class="field">
          <label for="u_username">Username * (3–50 karakter)</label>
          <input id="u_username" name="username" required pattern="[A-Za-z0-9._-]{3,50}" placeholder="contoh: mhs02 / petugas02">
        </div>
        <div class="field">
          <label for="u_email">Email kampus</label>
          <input id="u_email" type="email" name="email" maxlength="100" placeholder="nama@ubpkarawang.ac.id">
        </div>
      </div>
      <div class="two-col">
        <div class="field">
          <label for="u_identity">NIM / NIDN / ID Pegawai</label>
          <input id="u_identity" name="identity_number" maxlength="30" placeholder="Opsional (contoh: 23416255201002)">
        </div>
        <div class="field">
          <label for="u_phone">No. HP / WhatsApp</label>
          <input id="u_phone" name="phone" maxlength="20" placeholder="Opsional (contoh: 08123456789)">
        </div>
      </div>
      <div id="academic-fields">
        <div class="field">
          <label for="user_faculty">Fakultas *</label>
          <select id="user_faculty" name="faculty" required>
            <option value="">Pilih Fakultas</option>
            <?php foreach (array_keys($catalog) as $facName): ?>
              <option value="<?= e($facName) ?>"><?= e($facName) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="user_prodi">Program Studi *</label>
          <select id="user_prodi" name="study_program" required disabled>
            <option value="">Pilih fakultas terlebih dahulu</option>
          </select>
        </div>
      </div>
      <div class="field" id="unit-field" style="display:none">
        <label for="user_unit">Unit Kerja (Admin / Petugas)</label>
        <input id="user_unit" name="unit_work" maxlength="100" placeholder="Contoh: Pos Gerbang Utama">
      </div>
      <div class="field">
        <label for="u_address">Alamat</label>
        <input id="u_address" name="address" maxlength="255" placeholder="Opsional">
      </div>
      <div class="field">
        <label for="u_password">Kata sandi * (minimal 8 karakter)</label>
        <input id="u_password" type="password" name="password" minlength="8" required placeholder="Buat kata sandi">
      </div>
      <button class="btn btn-primary full" type="submit">Buat akun pengguna</button>
    </form>
  </div>

  <div class="card">
    <h3 class="card-title"><span class="title-icon">♙</span> Ringkasan hak akses per peran</h3>
    <div class="summary-list">
      <div class="summary-row"><span>Total akun terdaftar</span><b><?= $totalUsersAll ?></b></div>
      <div class="summary-row"><span>Administrator</span><b><?= $roleCounts['admin'] ?></b></div>
      <div class="summary-row"><span>Petugas Parkir</span><b><?= $roleCounts['petugas'] ?></b></div>
      <div class="summary-row"><span>Mahasiswa</span><b><?= $roleCounts['mahasiswa'] ?></b></div>
      <div class="summary-row"><span>Dosen</span><b><?= $roleCounts['dosen'] ?></b></div>
    </div>
    <p class="table-note">
      <b>Administrator:</b> kelola akun, approval STNK, area parkir, pengaturan, log aktivitas, laporan, dan scan QR.<br>
      <b>Petugas Parkir:</b> scan QR masuk/keluar otomatis, catat parkir tamu, dan lihat laporan.<br>
      <b>Mahasiswa &amp; Dosen:</b> daftarkan kendaraan pribadi, unduh Kartu QR Pass identik, dan pantau riwayat parkir sendiri.
    </p>
  </div>
</section>

<div class="card" style="margin-top:16px">
  <h3 class="card-title"><span class="title-icon">▤</span> Daftar pengguna</h3>
  <form class="filters" method="get">
    <input name="q" value="<?= e($q) ?>" placeholder="Cari nama, username, email, atau NIM/NIDN">
    <button class="btn btn-primary" type="submit">Cari</button>
    <a class="btn btn-light" href="users.php">Reset</a>
  </form>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Nama &amp; Email</th>
          <th>Username</th>
          <th>NIM / NIDN</th>
          <th>Fakultas / Program Studi / Unit</th>
          <th>Peran</th>
          <th>Status</th>
          <th>Dibuat</th>
          <th>Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$users): ?>
          <tr><td colspan="8" class="empty">Tidak ada akun pengguna yang cocok.</td></tr>
        <?php else: foreach ($users as $u): ?>
          <?php
            $roleLabel = UserAccountFactory::create((int)$u['id'], (string)$u['full_name'], (string)$u['role'])->getLabel();
            $orgPrimary = $u['study_program'] ?: ($u['department'] ?: '—');
            $orgSecondary = $u['faculty'] ?: '';
          ?>
          <tr>
            <td>
              <b><?= e($u['full_name']) ?></b><?= (int)$u['id'] === (int)$_SESSION['user_id'] ? ' (Anda)' : '' ?>
              <?php if (!empty($u['email'])): ?>
                <br><span class="muted"><?= e($u['email']) ?></span>
              <?php endif; ?>
            </td>
            <td><?= e($u['username']) ?></td>
            <td><?= e($u['identity_number'] ?: '—') ?></td>
            <td>
              <?= e($orgPrimary) ?>
              <?php if ($orgSecondary !== ''): ?>
                <br><span class="muted"><?= e($orgSecondary) ?></span>
              <?php endif; ?>
            </td>
            <td><span class="badge-role"><?= e($roleLabel) ?></span></td>
            <td><?= $u['is_active'] ? '<span class="pill pill-inside">Aktif</span>' : '<span class="pill pill-out">Nonaktif</span>' ?></td>
            <td><?= e(date('d/m/Y', strtotime($u['created_at']))) ?></td>
            <td>
              <div class="actions">
                <?php if ((int)$u['id'] !== (int)$_SESSION['user_id']): ?>
                  <button
                    type="button"
                    class="btn btn-light open-reset-pwd"
                    data-user-id="<?= (int)$u['id'] ?>"
                    data-user-name="<?= e($u['full_name']) ?>"
                  >Reset Sandi</button>
                  <form method="post" onsubmit="return confirm('Ubah status akun ini?')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="toggle">
                    <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                    <button class="btn <?= $u['is_active'] ? 'btn-danger' : 'btn-success' ?>" type="submit"><?= $u['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?></button>
                  </form>
                  <form method="post" onsubmit="return confirm('Hapus akun ini secara permanen beserta kendaraan & STNK miliknya?')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                    <button class="btn btn-danger" type="submit">Hapus</button>
                  </form>
                <?php else: ?>
                  <span class="muted">Akun aktif</span>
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
      <span class="muted">Halaman <?= $page ?> dari <?= $totalPages ?> (<?= $filteredTotal ?> akun)</span>
      <div class="actions">
        <?php if ($page > 1): ?>
          <a class="btn btn-light" href="?<?= e(http_build_query(['q' => $q, 'page' => $page - 1])) ?>">← Sebelumnya</a>
        <?php endif; ?>
        <?php if ($page < $totalPages): ?>
          <a class="btn btn-light" href="?<?= e(http_build_query(['q' => $q, 'page' => $page + 1])) ?>">Berikutnya →</a>
        <?php endif; ?>
      </div>
    </div>
  <?php endif; ?>
</div>

<div class="modal-backdrop" id="resetPwdModal" hidden>
  <div class="modal-card" role="dialog" aria-modal="true" aria-labelledby="resetPwdTitle">
    <h3 id="resetPwdTitle" class="card-title">Reset Kata Sandi Pengguna</h3>
    <p class="table-note" style="margin:0 0 12px">Akun: <b id="resetPwdName">—</b></p>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="reset_password">
      <input type="hidden" name="id" id="resetPwdId" value="">
      <div class="field">
        <label for="resetPwdInput">Kata sandi baru * (minimal 8 karakter)</label>
        <input id="resetPwdInput" type="password" name="new_password" minlength="8" required placeholder="Masukkan kata sandi baru">
      </div>
      <div class="actions" style="justify-content:flex-end">
        <button type="button" class="btn btn-light" id="cancelResetPwd">Batal</button>
        <button type="submit" class="btn btn-primary">Simpan Sandi Baru</button>
      </div>
    </form>
  </div>
</div>

<script>
(function () {
  const catalog = <?= json_encode($catalog, JSON_UNESCAPED_UNICODE) ?>;
  const roleSelect = document.getElementById('user_role');
  const academicFields = document.getElementById('academic-fields');
  const unitField = document.getElementById('unit-field');
  const facultySelect = document.getElementById('user_faculty');
  const prodiSelect = document.getElementById('user_prodi');

  function syncProdi() {
    const fac = facultySelect.value;
    prodiSelect.innerHTML = '';
    if (!fac || !catalog[fac]) {
      const opt = document.createElement('option');
      opt.value = '';
      opt.textContent = 'Pilih fakultas terlebih dahulu';
      prodiSelect.appendChild(opt);
      prodiSelect.disabled = true;
      return;
    }
    const placeholder = document.createElement('option');
    placeholder.value = '';
    placeholder.textContent = 'Pilih Program Studi';
    prodiSelect.appendChild(placeholder);
    catalog[fac].forEach(function (prodi) {
      const opt = document.createElement('option');
      opt.value = prodi;
      opt.textContent = prodi;
      prodiSelect.appendChild(opt);
    });
    prodiSelect.disabled = false;
  }

  function syncRoleFields() {
    const isAcademic = roleSelect.value === 'mahasiswa' || roleSelect.value === 'dosen';
    academicFields.style.display = isAcademic ? 'block' : 'none';
    unitField.style.display = isAcademic ? 'none' : 'block';
    facultySelect.required = isAcademic;
    prodiSelect.required = isAcademic;
    if (!isAcademic) {
      facultySelect.value = '';
      syncProdi();
    }
  }

  facultySelect.addEventListener('change', syncProdi);
  roleSelect.addEventListener('change', syncRoleFields);
  syncProdi();
  syncRoleFields();

  const modal = document.getElementById('resetPwdModal');
  const idInput = document.getElementById('resetPwdId');
  const nameLabel = document.getElementById('resetPwdName');
  const pwdInput = document.getElementById('resetPwdInput');

  document.querySelectorAll('.open-reset-pwd').forEach(function (btn) {
    btn.addEventListener('click', function () {
      idInput.value = btn.dataset.userId || '';
      nameLabel.textContent = btn.dataset.userName || '—';
      pwdInput.value = '';
      modal.hidden = false;
      pwdInput.focus();
    });
  });

  document.getElementById('cancelResetPwd').addEventListener('click', function () {
    modal.hidden = true;
  });
  modal.addEventListener('click', function (e) {
    if (e.target === modal) modal.hidden = true;
  });
})();
</script>
<?php page_footer(); ?>
