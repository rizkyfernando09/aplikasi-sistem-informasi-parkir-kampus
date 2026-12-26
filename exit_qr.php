<?php
require __DIR__ . '/config.php';
require_staff();

header('Content-Type: application/json; charset=utf-8');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Metode tidak diizinkan.'], JSON_UNESCAPED_UNICODE);
    exit;
}

verify_csrf();

$pass = $_POST['pass'] ?? '';
$token = $_POST['token'] ?? '';
$areaId = (int)($_POST['parking_area_id'] ?? 0);
$gateMode = (string)($_POST['gate_mode'] ?? 'auto');
if (!in_array($gateMode, ['auto', 'entry', 'exit'], true)) {
    $gateMode = 'auto';
}
$staffId = (int)$_SESSION['user_id'];
$cooldown = max(0, (int)get_setting($pdo, 'scan_cooldown_seconds', '20'));
$service = new ParkingService($pdo);

if (is_string($pass) && $pass !== '') {
    if (!preg_match('/^[a-f0-9]{64}$/', $pass)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => 'Token QR Pass tidak valid.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    try {
        $result = $service->processPassScan($pass, $staffId, $cooldown, $areaId > 0 ? $areaId : null, $gateMode);
        echo json_encode([
            'ok' => true,
            'mode' => 'pass',
            'action' => $result['action'],
            'message' => $result['message'],
            'vehicle' => $result['vehicle'],
        ], JSON_UNESCAPED_UNICODE);
    } catch (DomainException | InvalidArgumentException $e) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'message' => 'Terjadi kesalahan sistem saat memproses QR Pass.'], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/', $token)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Token QR tidak valid.'], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($gateMode === 'entry') {
    http_response_code(422);
    echo json_encode(['ok' => false, 'message' => 'Mode Pos Masuk aktif. QR Sesi Tamu hanya berlaku untuk pencatatan keluar (ubah mode ke Pos Keluar atau Otomatis).'], JSON_UNESCAPED_UNICODE);
    exit;
}

$stmt = $pdo->prepare('SELECT id, plate_number, vehicle_type, owner_name, purpose, entry_time, exit_time FROM parking_records WHERE qr_token = ? LIMIT 1');
$stmt->execute([$token]);
$r = $stmt->fetch();

if (!$r) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'message' => 'QR tidak ditemukan.'], JSON_UNESCAPED_UNICODE);
    exit;
}
if ($r['exit_time'] !== null) {
    http_response_code(409);
    echo json_encode(['ok' => false, 'message' => 'Kendaraan ini sudah dicatat keluar; QR sudah tidak berlaku.'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!$service->registerExit((int)$r['id'], $staffId)) {
    http_response_code(409);
    echo json_encode(['ok' => false, 'message' => 'Sesi sudah diproses oleh petugas lain.'], JSON_UNESCAPED_UNICODE);
    exit;
}

echo json_encode([
    'ok' => true,
    'mode' => 'session',
    'action' => 'exit',
    'message' => 'QR valid. Informasi kendaraan ditampilkan dan kendaraan berhasil dicatat keluar.',
    'vehicle' => [
        'Status Akses' => 'KELUAR (QR Sesi)',
        'Nomor polisi' => $r['plate_number'],
        'Jenis kendaraan' => $r['vehicle_type'],
        'Nama pengendara' => $r['owner_name'],
        'Keperluan' => $r['purpose'] ?: '—',
        'Waktu masuk' => $r['entry_time'],
        'Waktu keluar' => date('Y-m-d H:i:s'),
    ],
], JSON_UNESCAPED_UNICODE);
