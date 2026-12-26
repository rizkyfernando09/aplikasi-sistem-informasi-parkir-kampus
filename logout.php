<?php
require __DIR__ . '/config.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . (!empty($_SESSION['user_id']) ? (current_account()->isStaff() ? 'index.php' : 'member.php') : 'login.php'));
    exit;
}
verify_csrf();
if (!empty($_SESSION['user_id'])) {
    try {
        (new ParkingService($pdo))->logActivity((int)$_SESSION['user_id'], 'logout', 'Pengguna keluar dari sistem', 'users', (int)$_SESSION['user_id']);
    } catch (Throwable $e) {
        // abaikan
    }
}
force_logout_session();
header('Location: login.php');
exit;
