<?php
require __DIR__ . '/config.php';
require_login();

$vehicleId = (int)($_GET['vehicle_id'] ?? 0);
if ($vehicleId <= 0) {
    http_response_code(400);
    exit('ID kendaraan tidak valid.');
}

$stmt = $pdo->prepare('SELECT id, owner_user_id, plate_number, stnk_file FROM vehicles WHERE id = ? LIMIT 1');
$stmt->execute([$vehicleId]);
$vehicle = $stmt->fetch();

if (!$vehicle) {
    http_response_code(404);
    exit('Data kendaraan tidak ditemukan.');
}

$account = current_account();
$isOwner = (int)$vehicle['owner_user_id'] === (int)$_SESSION['user_id'];
if (!$account->canManageUsers() && !$isOwner) {
    http_response_code(403);
    exit('Akses ditolak. Anda tidak berhak melihat bukti STNK kendaraan ini.');
}

$relPath = (string)($vehicle['stnk_file'] ?? '');
if ($relPath === '') {
    http_response_code(404);
    exit('Bukti STNK belum diunggah untuk kendaraan ini.');
}

$stnkDir = realpath(__DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'stnk');
$target = realpath(__DIR__ . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relPath));

if ($stnkDir === false || $target === false || strpos($target, $stnkDir . DIRECTORY_SEPARATOR) !== 0 || !is_file($target)) {
    http_response_code(404);
    exit('File PDF STNK tidak ditemukan di server.');
}

$safePlate = preg_replace('/[^A-Za-z0-9_-]+/', '-', (string)$vehicle['plate_number']) ?: 'kendaraan';
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="stnk-' . strtolower($safePlate) . '.pdf"');
header('Content-Length: ' . filesize($target));
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
readfile($target);
exit;
