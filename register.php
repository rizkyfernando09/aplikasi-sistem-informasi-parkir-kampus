<?php
require __DIR__ . '/config.php';

if (!empty($_SESSION['user_id'])) {
    header('Location: ' . (current_account()->isStaff() ? 'index.php' : 'member.php'));
    exit;
}

$catalog = CampusCatalog::faculties();
$error = '';
$old = [
    'role' => 'mahasiswa',
    'full_name' => '',
    'email' => '',
    'identity_number' => '',
    'faculty' => '',
    'study_program' => '',
    'phone' => '',
    'address' => '',
    'plate_number' => '',
    'vehicle_type' => '',
    'brand' => '',
    'model' => '',
    'color' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    foreach ($old as $k => $v) {
        $old[$k] = trim((string)($_POST[$k] ?? $v));
    }

    $storedStnk = null;
    try {
        $storedStnk = StnkUploadHelper::storeStnkPdf($_FILES['stnk_pdf'] ?? [], __DIR__);
        $service = new ParkingService($pdo);
        $created = $service->registerMemberWithVehicle([
            'role' => $old['role'],
            'full_name' => $old['full_name'],
            'email' => $old['email'],
            'identity_number' => $old['identity_number'],
            'faculty' => $old['faculty'],
            'study_program' => $old['study_program'],
            'phone' => $old['phone'],
            'address' => $old['address'],
            'password' => (string)($_POST['password'] ?? ''),
            'password_confirm' => (string)($_POST['password_confirm'] ?? ''),
            'plate_number' => $old['plate_number'],
            'vehicle_type' => $old['vehicle_type'],
            'brand' => $old['brand'],
            'model' => $old['model'],
            'color' => $old['color'],
            'stnk_file' => $storedStnk,
        ]);

        session_regenerate_id(true);
        $_SESSION['user_id'] = (int)$created['user_id'];
        $_SESSION['full_name'] = $created['full_name'];
        $_SESSION['username'] = $created['username'];
        $_SESSION['identity_number'] = $created['identity_number'];
        $_SESSION['faculty'] = $created['faculty'];
        $_SESSION['study_program'] = $created['study_program'];
        $_SESSION['department'] = $created['department'];
        $_SESSION['role'] = $created['role'];
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

        flash('Pendaftaran berhasil! Bukti STNK kendaraan (' . $created['plate_number'] . ') telah diunggah dan menunggu persetujuan admin sebelum QR Pass dapat digunakan.');
        header('Location: member.php');
        exit;
    } catch (InvalidArgumentException | DomainException $e) {
        StnkUploadHelper::deleteStoredFile($storedStnk, __DIR__);
        $error = $e->getMessage();
    } catch (Throwable $e) {
        StnkUploadHelper::deleteStoredFile($storedStnk, __DIR__);
        $error = 'Terjadi kesalahan saat menyimpan pendaftaran. Silakan periksa kembali isian Anda.';
    }
}
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Daftar Sivitas | Parkir Kampus UBP</title>
  <link rel="stylesheet" href="pages/style.css">
</head>
<body class="login-body">
  <section class="login-visual">
    <div class="login-brand">
      <img src="pages/logo-ubp.jpg" alt="Logo UBP">
      <div>
        <b>Parkir Kampus UBP</b>
        <small>Universitas Buana Perjuangan Karawang</small>
      </div>
    </div>
    <div class="login-message">
      <div class="eyebrow">PENDAFTARAN AKSES PARKIR KAMPUS</div>
      <h1>Daftar sekali, akses parkir dengan QR Pass identik.</h1>
      <p>Mahasiswa wajib menggunakan email kampus berformat <b>@mhs.ubpkarawang.ac.id</b> dan Dosen menggunakan email <b>@ubpkarawang.ac.id</b>. Setelah mendaftar, unggahan STNK PDF Anda akan diverifikasi terlebih dahulu oleh admin sebelum QR Pass aktif dan dapat diunduh.</p>
    </div>
    <footer>© <?= date('Y') ?> Universitas Buana Perjuangan Karawang</footer>
  </section>

  <section class="login-panel">
    <div class="login-box" style="width:min(520px,100%)">
      <div class="login-logo-small">
        <img src="pages/logo-ubp.jpg" alt="Logo UBP">
        <b>Parkir Kampus UBP</b>
      </div>
      <div class="eyebrow">REGISTRASI MAHASISWA &amp; DOSEN</div>
      <h2>Buat Akun Parkir</h2>
      <p>Lengkapi identitas kampus, alamat, dan data kendaraan Anda untuk menerbitkan QR Pass parkir.</p>

      <?php if ($error): ?>
        <div class="alert error"><?= e($error) ?></div>
      <?php endif; ?>

      <form method="post" enctype="multipart/form-data" autocomplete="on">
        <?= csrf_field() ?>

        <div class="two-col">
          <div class="field">
            <label for="role">Daftar sebagai *</label>
            <select id="role" name="role" required style="padding:13px;border-radius:10px;background:#fff;">
              <option value="mahasiswa" <?= $old['role'] === 'mahasiswa' ? 'selected' : '' ?>>Mahasiswa</option>
              <option value="dosen" <?= $old['role'] === 'dosen' ? 'selected' : '' ?>>Dosen</option>
            </select>
          </div>
          <div class="field">
            <label for="identity_number" id="identity_label"><?= $old['role'] === 'dosen' ? 'NIDN *' : 'NIM *' ?></label>
            <input id="identity_number" name="identity_number" value="<?= e($old['identity_number']) ?>" maxlength="30" required placeholder="<?= $old['role'] === 'dosen' ? 'Contoh: 0412058801' : 'Contoh: 23416255201001' ?>">
          </div>
        </div>

        <div class="field">
          <label for="full_name">Nama lengkap *</label>
          <input id="full_name" name="full_name" value="<?= e($old['full_name']) ?>" maxlength="100" required placeholder="Sesuai KTM / identitas kampus">
        </div>

        <div class="field">
          <label for="email" id="email_label">Email kampus *</label>
          <input id="email" type="email" name="email" value="<?= e($old['email']) ?>" maxlength="100" required placeholder="<?= $old['role'] === 'dosen' ? 'nama@ubpkarawang.ac.id' : 'nama@mhs.ubpkarawang.ac.id' ?>">
          <small id="email_hint" class="muted" style="display:block;margin-top:5px;">
            <?= $old['role'] === 'dosen'
              ? 'Wajib menggunakan email resmi dosen berakhiran @ubpkarawang.ac.id'
              : 'Wajib menggunakan email resmi mahasiswa berakhiran @mhs.ubpkarawang.ac.id' ?>
          </small>
        </div>

        <div class="two-col">
          <div class="field">
            <label for="faculty">Fakultas *</label>
            <select id="faculty" name="faculty" required style="padding:13px;border-radius:10px;background:#fff;">
              <option value="">Pilih Fakultas</option>
              <?php foreach (array_keys($catalog) as $facName): ?>
                <option value="<?= e($facName) ?>" <?= $old['faculty'] === $facName ? 'selected' : '' ?>><?= e($facName) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field">
            <label for="study_program">Program Studi *</label>
            <select id="study_program" name="study_program" required disabled style="padding:13px;border-radius:10px;background:#fff;">
              <option value="">Pilih fakultas terlebih dahulu</option>
            </select>
          </div>
        </div>

        <div class="field">
          <label for="phone">No. HP / WhatsApp *</label>
          <input id="phone" name="phone" value="<?= e($old['phone']) ?>" maxlength="20" required placeholder="Contoh: 081234567890">
        </div>

        <div class="field">
          <label for="address">Alamat lengkap *</label>
          <textarea id="address" name="address" rows="2" required placeholder="Jalan, RT/RW, Desa/Kelurahan, Kecamatan, Kabupaten/Kota"><?= e($old['address']) ?></textarea>
        </div>

        <div class="two-col">
          <div class="field">
            <label for="password">Kata sandi * (min. 8 karakter)</label>
            <div class="password-wrap">
              <input id="password" type="password" name="password" minlength="8" required autocomplete="new-password" placeholder="Buat kata sandi">
              <button type="button" class="password-toggle" data-toggle-password="password" aria-label="Tampilkan kata sandi" aria-pressed="false">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2.5 12s3.5-5.5 9.5-5.5 9.5 5.5 9.5 5.5-3.5 5.5-9.5 5.5S2.5 12 2.5 12Z"/><circle cx="12" cy="12" r="2.5"/></svg>
              </button>
            </div>
          </div>
          <div class="field">
            <label for="password_confirm">Konfirmasi kata sandi *</label>
            <div class="password-wrap">
              <input id="password_confirm" type="password" name="password_confirm" minlength="8" required autocomplete="new-password" placeholder="Ulangi kata sandi">
              <button type="button" class="password-toggle" data-toggle-password="password_confirm" aria-label="Tampilkan konfirmasi kata sandi" aria-pressed="false">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2.5 12s3.5-5.5 9.5-5.5 9.5 5.5 9.5 5.5-3.5 5.5-9.5 5.5S2.5 12 2.5 12Z"/><circle cx="12" cy="12" r="2.5"/></svg>
              </button>
            </div>
          </div>
        </div>

        <div class="section-banner">
          <b>Data Kendaraan (untuk QR Pass Identik)</b>
        </div>

        <div class="two-col">
          <div class="field">
            <label for="plate_number">Nomor polisi *</label>
            <input id="plate_number" name="plate_number" value="<?= e($old['plate_number']) ?>" maxlength="15" required placeholder="Contoh: T 4321 UBP">
          </div>
          <div class="field">
            <label for="vehicle_type">Jenis kendaraan *</label>
            <select id="vehicle_type" name="vehicle_type" required style="padding:13px;border-radius:10px;background:#fff;">
              <option value="">Pilih jenis</option>
              <option value="Motor" <?= $old['vehicle_type'] === 'Motor' ? 'selected' : '' ?>>Motor</option>
              <option value="Mobil" <?= $old['vehicle_type'] === 'Mobil' ? 'selected' : '' ?>>Mobil</option>
              <option value="Lainnya" <?= $old['vehicle_type'] === 'Lainnya' ? 'selected' : '' ?>>Lainnya</option>
            </select>
          </div>
        </div>

        <div class="two-col">
          <div class="field">
            <label for="brand">Merk kendaraan *</label>
            <input id="brand" name="brand" value="<?= e($old['brand']) ?>" maxlength="60" required placeholder="Contoh: Honda, Toyota">
          </div>
          <div class="field">
            <label for="color">Warna kendaraan *</label>
            <input id="color" name="color" value="<?= e($old['color']) ?>" maxlength="40" required placeholder="Contoh: Hitam, Putih">
          </div>
        </div>

        <div class="field">
          <label for="model">Tipe / Model kendaraan</label>
          <input id="model" name="model" value="<?= e($old['model']) ?>" maxlength="60" placeholder="Opsional (contoh: Vario 160, Avanza)">
        </div>

        <div class="field">
          <label for="stnk_pdf">Bukti Kepemilikan STNK (PDF) *</label>
          <input id="stnk_pdf" type="file" name="stnk_pdf" accept="application/pdf,.pdf" required>
          <small class="muted" style="display:block;margin-top:5px;">Upload scan STNK dalam format PDF (maks. 5 MB). QR Pass aktif setelah disetujui admin.</small>
        </div>

        <button class="btn btn-primary full btn-lg" type="submit">
          Daftar &amp; Ajukan Verifikasi →
        </button>
      </form>

      <div class="auth-switch">
        Sudah memiliki akun? <a href="login.php">Masuk ke portal →</a>
      </div>
    </div>
  </section>

  <script src="pages/app.js"></script>
  <script>
    (function () {
      const catalog = <?= json_encode($catalog, JSON_UNESCAPED_UNICODE) ?>;
      const oldStudyProgram = <?= json_encode($old['study_program'], JSON_UNESCAPED_UNICODE) ?>;

      const roleSelect = document.getElementById('role');
      const identityLabel = document.getElementById('identity_label');
      const identityInput = document.getElementById('identity_number');
      const emailInput = document.getElementById('email');
      const emailHint = document.getElementById('email_hint');

      const facultySelect = document.getElementById('faculty');
      const prodiSelect = document.getElementById('study_program');

      function syncRoleHints() {
        const isDosen = roleSelect.value === 'dosen';
        identityLabel.textContent = isDosen ? 'NIDN *' : 'NIM *';
        identityInput.placeholder = isDosen ? 'Contoh: 0412058801' : 'Contoh: 23416255201001';
        emailInput.placeholder = isDosen ? 'nama@ubpkarawang.ac.id' : 'nama@mhs.ubpkarawang.ac.id';
        emailHint.textContent = isDosen
          ? 'Wajib menggunakan email resmi dosen berakhiran @ubpkarawang.ac.id'
          : 'Wajib menggunakan email resmi mahasiswa berakhiran @mhs.ubpkarawang.ac.id';
      }

      function syncStudyPrograms(selectedProdi) {
        const selectedFaculty = facultySelect.value;
        prodiSelect.innerHTML = '';

        if (!selectedFaculty || !catalog[selectedFaculty]) {
          const opt = document.createElement('option');
          opt.value = '';
          opt.textContent = 'Pilih fakultas terlebih dahulu';
          prodiSelect.appendChild(opt);
          prodiSelect.disabled = true;
          prodiSelect.style.background = '#f1f5f9';
          return;
        }

        const placeholder = document.createElement('option');
        placeholder.value = '';
        placeholder.textContent = 'Pilih Program Studi';
        prodiSelect.appendChild(placeholder);

        catalog[selectedFaculty].forEach(function (prodi) {
          const opt = document.createElement('option');
          opt.value = prodi;
          opt.textContent = prodi;
          if (selectedProdi && selectedProdi === prodi) {
            opt.selected = true;
          }
          prodiSelect.appendChild(opt);
        });

        prodiSelect.disabled = false;
        prodiSelect.style.background = '#fff';
      }

      roleSelect.addEventListener('change', syncRoleHints);
      facultySelect.addEventListener('change', function () {
        syncStudyPrograms('');
      });

      syncRoleHints();
      syncStudyPrograms(oldStudyProgram);
    })();
  </script>
</body>
</html>
