<?php
require __DIR__ . '/config.php';
require_staff();

$activeAreas = [];
try {
    $activeAreas = $pdo->query('SELECT id, area_name, area_code, allowed_vehicle_type FROM parking_areas WHERE is_active = 1 ORDER BY area_name ASC')->fetchAll();
} catch (Throwable $e) {
    $activeAreas = [];
}

page_header('Pos Scan QR Parkir', 'scan');
?>
<div class="page-intro">
  <div>
    <h2>Pindai QR Pass &amp; QR Sesi</h2>
    <p>Pilih Mode Pos Gerbang (Masuk, Keluar, atau Otomatis), lalu arahkan kamera ke Kartu QR Mahasiswa/Dosen atau QR sesi tamu.</p>
  </div>
</div>

<div class="card" style="max-width:760px;margin:0 auto">
  <div class="gate-mode-wrap">
    <span class="gate-mode-label">Mode Pos Gerbang Aktif</span>
    <div class="gate-mode-group" role="radiogroup" aria-label="Pilih mode pos gerbang">
      <button type="button" class="gate-mode-btn" data-gate-mode="entry">
        ↘ Pos Masuk Saja
        <small>Hanya mencatat kendaraan masuk</small>
      </button>
      <button type="button" class="gate-mode-btn" data-gate-mode="exit">
        ↗ Pos Keluar Saja
        <small>Hanya mencatat kendaraan keluar</small>
      </button>
      <button type="button" class="gate-mode-btn" data-gate-mode="auto">
        ⇄ Otomatis (1 Gerbang)
        <small>Masuk &amp; keluar bergantian</small>
      </button>
    </div>
  </div>

  <div id="gateBanner" class="gate-banner mode-auto">
    <span id="gateBannerText">Mode aktif: Otomatis (Masuk &amp; Keluar)</span>
  </div>

  <?php if ($activeAreas): ?>
    <div class="field" id="areaFieldWrap">
      <label for="scan-area">Area / Blok Parkir (opsional, untuk pencatatan masuk)</label>
      <select id="scan-area">
        <option value="">Umum / Tanpa blok spesifik</option>
        <?php foreach ($activeAreas as $ar): ?>
          <option value="<?= (int)$ar['id'] ?>"><?= e($ar['area_name']) ?> (<?= e($ar['allowed_vehicle_type']) ?>)</option>
        <?php endforeach; ?>
      </select>
    </div>
  <?php endif; ?>

  <div class="scan-controls">
    <label class="checkbox-inline">
      <input type="checkbox" id="auto-resume" checked>
      <span>Lanjut scan otomatis setelah 3 detik</span>
    </label>
    <label class="checkbox-inline">
      <input type="checkbox" id="sound-toggle" checked>
      <span>Bunyi beep notifikasi</span>
    </label>
  </div>

  <div id="reader" style="width:100%;max-width:520px;margin:0 auto"></div>
  <div id="reader-file" style="display:none"></div>

  <div class="field" style="margin-top:16px">
    <label for="qr-file-input">Atau unggah gambar Kartu QR (PNG/JPG) untuk uji scan langsung</label>
    <input id="qr-file-input" type="file" accept="image/png,image/jpeg,image/webp">
  </div>

  <div id="scan-result" class="table-note" role="status" style="margin-top:16px">Izinkan akses kamera atau unggah gambar Kartu QR.</div>
  <div id="vehicle-info" class="summary-list" style="margin-top:12px"></div>
  <div class="actions" style="margin-top:14px;flex-wrap:wrap">
    <button id="restart" class="btn btn-primary" type="button" style="display:none">Scan kendaraan berikutnya</button>
    <a class="btn btn-light" href="index.php"><?= current_account()->canManageUsers() ? 'Kembali ke dashboard' : 'Buka Pos Parkir Manual' ?></a>
  </div>
  <p class="table-note">Kamera membutuhkan HTTPS atau localhost. Mode Pos Gerbang tersimpan otomatis di browser perangkat ini.</p>
</div>

<script src="pages/vendor/html5-qrcode.min.js"></script>
<script>
(function () {
  const result = document.getElementById('scan-result');
  const info = document.getElementById('vehicle-info');
  const restart = document.getElementById('restart');
  const fileInput = document.getElementById('qr-file-input');
  const areaSelect = document.getElementById('scan-area');
  const areaFieldWrap = document.getElementById('areaFieldWrap');
  const autoResumeToggle = document.getElementById('auto-resume');
  const soundToggle = document.getElementById('sound-toggle');
  const gateButtons = document.querySelectorAll('[data-gate-mode]');
  const gateBanner = document.getElementById('gateBanner');
  const gateBannerText = document.getElementById('gateBannerText');

  const modeLabels = {
    entry: 'Mode aktif: POS MASUK SAJA — Hanya menerima kendaraan masuk kampus.',
    exit: 'Mode aktif: POS KELUAR SAJA — Hanya memproses kendaraan keluar kampus.',
    auto: 'Mode aktif: OTOMATIS (1 GERBANG) — Otomatis catat masuk atau keluar.'
  };

  let currentGateMode = 'auto';
  try {
    const saved = localStorage.getItem('parkir_gate_mode');
    if (saved && ['entry', 'exit', 'auto'].includes(saved)) {
      currentGateMode = saved;
    }
  } catch (e) {}

  function applyGateMode(mode, notify) {
    currentGateMode = ['entry', 'exit', 'auto'].includes(mode) ? mode : 'auto';
    try {
      localStorage.setItem('parkir_gate_mode', currentGateMode);
    } catch (e) {}

    gateButtons.forEach((btn) => {
      const m = btn.getAttribute('data-gate-mode');
      btn.classList.remove('active-auto', 'active-entry', 'active-exit');
      if (m === currentGateMode) {
        btn.classList.add('active-' + currentGateMode);
        btn.setAttribute('aria-checked', 'true');
      } else {
        btn.setAttribute('aria-checked', 'false');
      }
    });

    gateBanner.className = 'gate-banner mode-' + currentGateMode;
    gateBannerText.textContent = modeLabels[currentGateMode];
    if (areaFieldWrap) {
      areaFieldWrap.style.display = currentGateMode === 'exit' ? 'none' : 'block';
    }
    if (notify && window.showToast) {
      const shortNames = { entry: 'Pos Masuk Saja', exit: 'Pos Keluar Saja', auto: 'Otomatis (1 Gerbang)' };
      window.showToast('Mode pos diubah ke: ' + shortNames[currentGateMode], 'info', 2500);
    }
  }

  gateButtons.forEach((btn) => {
    btn.addEventListener('click', () => {
      applyGateMode(btn.getAttribute('data-gate-mode'), true);
    });
  });
  applyGateMode(currentGateMode, false);

  let scanner = null;
  let busy = false;
  let resumeTimer = null;

  function playBeep(isSuccess) {
    if (!soundToggle || !soundToggle.checked) return;
    try {
      const AudioCtx = window.AudioContext || window.webkitAudioContext;
      if (!AudioCtx) return;
      const ctx = new AudioCtx();
      const osc = ctx.createOscillator();
      const gain = ctx.createGain();
      osc.type = isSuccess ? 'sine' : 'sawtooth';
      osc.frequency.value = isSuccess ? 880 : 260;
      gain.gain.value = 0.12;
      osc.connect(gain);
      gain.connect(ctx.destination);
      osc.start();
      setTimeout(() => {
        osc.stop();
        ctx.close();
      }, isSuccess ? 140 : 240);
    } catch (e) {}
  }

  function show(msg, cls) {
    result.className = 'alert ' + (cls || 'success');
    result.textContent = msg;
  }

  function renderVehicleInfo(vehicle) {
    info.innerHTML = '';
    if (!vehicle) return;
    Object.entries(vehicle).forEach(([label, value]) => {
      const row = document.createElement('div');
      row.className = 'summary-row';
      const l = document.createElement('span');
      l.textContent = label;
      const v = document.createElement('b');
      v.textContent = value;
      row.append(l, v);
      info.append(row);
    });
  }

  async function stopCameraSafely() {
    if (resumeTimer) {
      clearTimeout(resumeTimer);
      resumeTimer = null;
    }
    if (scanner) {
      try {
        if (scanner.isScanning) {
          await scanner.stop();
        }
        await scanner.clear();
      } catch (e) {}
      document.getElementById('reader').innerHTML = '';
      scanner = null;
    }
  }

  function scheduleResumeIfEnabled() {
    restart.style.display = 'inline-flex';
    if (autoResumeToggle && autoResumeToggle.checked) {
      if (resumeTimer) clearTimeout(resumeTimer);
      resumeTimer = setTimeout(() => {
        startCamera();
      }, 3000);
    }
  }

  async function handleScan(decoded) {
    if (busy) return;
    busy = true;
    await stopCameraSafely();
    try {
      let pass = null;
      let token = null;
      const trimmed = String(decoded || '').trim();

      if (/^UBP:P:[a-f0-9]{64}$/i.test(trimmed)) {
        pass = trimmed.slice(6).toLowerCase();
      } else if (/^UBP:S:[a-f0-9]{64}$/i.test(trimmed)) {
        token = trimmed.slice(6).toLowerCase();
      } else {
        let url;
        try {
          url = new URL(trimmed);
        } catch (e) {
          throw new Error('QR tidak berisi kode parkir kampus yang valid.');
        }
        pass = url.searchParams.get('pass');
        token = url.searchParams.get('token');
      }

      const params = new URLSearchParams({
        csrf_token: <?= json_encode($_SESSION['csrf_token']) ?>,
        gate_mode: currentGateMode
      });

      if (areaSelect && areaSelect.value && currentGateMode !== 'exit') {
        params.set('parking_area_id', areaSelect.value);
      }

      if (pass && /^[a-f0-9]{64}$/.test(pass)) {
        params.set('pass', pass);
      } else if (token && /^[a-f0-9]{64}$/.test(token)) {
        params.set('token', token);
      } else {
        throw new Error('Token QR tidak valid atau tidak dikenali.');
      }

      const resp = await fetch('exit_qr.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded',
          'Accept': 'application/json',
          'X-Requested-With': 'XMLHttpRequest'
        },
        body: params
      });

      let data = null;
      try {
        data = await resp.json();
      } catch (parseErr) {
        throw new Error('Respons server tidak valid (HTTP ' + resp.status + '). Muat ulang halaman.');
      }

      if (!resp.ok || !data || !data.ok) {
        throw new Error((data && data.message) || 'Gagal memproses QR.');
      }

      playBeep(true);
      show(data.message, 'success');
      if (window.showToast) {
        window.showToast(data.action === 'entry' ? 'Kendaraan berhasil dicatat MASUK.' : 'Kendaraan berhasil dicatat KELUAR.', 'success', 3200);
      }
      renderVehicleInfo(data.vehicle);
      scheduleResumeIfEnabled();
    } catch (err) {
      playBeep(false);
      info.innerHTML = '';
      show(err.message || 'QR gagal diproses.', 'error');
      if (window.showToast) {
        window.showToast(err.message || 'QR gagal diproses.', 'error', 4000);
      }
      scheduleResumeIfEnabled();
    }
  }

  function startCamera() {
    if (resumeTimer) {
      clearTimeout(resumeTimer);
      resumeTimer = null;
    }
    busy = false;
    restart.style.display = 'none';
    if (!window.Html5Qrcode) {
      show('Pustaka pemindai QR gagal dimuat.', 'error');
      return;
    }
    scanner = new Html5Qrcode('reader', {
      experimentalFeatures: { useBarCodeDetectorIfSupported: true }
    });
    scanner.start(
      { facingMode: 'environment' },
      {
        fps: 20,
        qrbox: function (viewfinderWidth, viewfinderHeight) {
          const minEdge = Math.min(viewfinderWidth, viewfinderHeight);
          const boxSize = Math.max(200, Math.min(340, Math.floor(minEdge * 0.82)));
          return { width: boxSize, height: boxSize };
        },
        aspectRatio: 1.0,
        disableFlip: false
      },
      handleScan,
      () => {}
    ).catch((e) => {
      show('Kamera tidak aktif (' + e + '). Anda tetap dapat mengunggah gambar Kartu QR di atas.', 'error');
    });
  }

  fileInput.addEventListener('change', async (e) => {
    const file = e.target.files && e.target.files[0];
    if (!file) return;
    if (!window.Html5Qrcode) {
      show('Pustaka pemindai QR belum siap.', 'error');
      return;
    }
    await stopCameraSafely();
    busy = false;
    try {
      const fileScanner = new Html5Qrcode('reader-file');
      const decodedText = await fileScanner.scanFile(file, false);
      await fileScanner.clear();
      await handleScan(decodedText);
    } catch (err) {
      playBeep(false);
      info.innerHTML = '';
      const msg = 'QR pada gambar tidak terbaca. Pastikan gambar Kartu QR jelas dan tidak terpotong.';
      show(msg, 'error');
      if (window.showToast) window.showToast(msg, 'error', 3800);
      restart.style.display = 'inline-flex';
    } finally {
      fileInput.value = '';
    }
  });

  restart.addEventListener('click', async () => {
    restart.disabled = true;
    try {
      await stopCameraSafely();
      info.innerHTML = '';
      startCamera();
    } catch (err) {
      show('Gagal memulai scan berikutnya: ' + err.message, 'error');
    } finally {
      restart.disabled = false;
    }
  });

  startCamera();
})();
</script>
<?php page_footer(); ?>
