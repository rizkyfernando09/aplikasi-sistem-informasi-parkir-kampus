-- Migrasi idempoten untuk MySQL 8+ (multi-role & QR Pass kendaraan)
USE parkir_kampus;

-- 1. Pastikan 4 role tersedia
INSERT IGNORE INTO roles (id, role_name, role_label, description) VALUES
(1, 'admin', 'Administrator', 'Mengelola pengguna, konfigurasi, data, dan laporan'),
(2, 'petugas', 'Petugas Parkir', 'Mencatat kendaraan masuk/keluar, scan QR, dan melihat laporan'),
(3, 'mahasiswa', 'Mahasiswa', 'Mengelola kendaraan pribadi dan mengunduh QR Pass akses parkir'),
(4, 'dosen', 'Dosen', 'Mengelola kendaraan pribadi dan mengunduh QR Pass akses parkir');

-- 2. Perluas ENUM role pada tabel users
ALTER TABLE users
  MODIFY COLUMN role ENUM('admin','petugas','mahasiswa','dosen') NOT NULL DEFAULT 'petugas';

-- 3. Tambahkan kolom identity_number & department pada users bila belum ada
SET @col_identity = (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'identity_number'
);
SET @sql_identity = IF(
  @col_identity = 0,
  'ALTER TABLE users ADD COLUMN identity_number VARCHAR(30) DEFAULT NULL AFTER username',
  'SELECT 1'
);
PREPARE stmt_identity FROM @sql_identity;
EXECUTE stmt_identity;
DEALLOCATE PREPARE stmt_identity;

SET @col_dept = (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'department'
);
SET @sql_dept = IF(
  @col_dept = 0,
  'ALTER TABLE users ADD COLUMN department VARCHAR(100) DEFAULT NULL AFTER identity_number',
  'SELECT 1'
);
PREPARE stmt_dept FROM @sql_dept;
EXECUTE stmt_dept;
DEALLOCATE PREPARE stmt_dept;

SET @idx_identity = (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND INDEX_NAME = 'uq_users_identity'
);
SET @sql_idx_identity = IF(
  @idx_identity = 0,
  'ALTER TABLE users ADD UNIQUE KEY uq_users_identity (identity_number)',
  'SELECT 1'
);
PREPARE stmt_idx_identity FROM @sql_idx_identity;
EXECUTE stmt_idx_identity;
DEALLOCATE PREPARE stmt_idx_identity;

SET @col_address = (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'address'
);
SET @sql_address = IF(
  @col_address = 0,
  'ALTER TABLE users ADD COLUMN address TEXT DEFAULT NULL AFTER phone',
  'SELECT 1'
);
PREPARE stmt_address FROM @sql_address;
EXECUTE stmt_address;
DEALLOCATE PREPARE stmt_address;

SET @col_faculty = (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'faculty'
);
SET @sql_faculty = IF(
  @col_faculty = 0,
  'ALTER TABLE users ADD COLUMN faculty VARCHAR(100) DEFAULT NULL AFTER identity_number',
  'SELECT 1'
);
PREPARE stmt_faculty FROM @sql_faculty;
EXECUTE stmt_faculty;
DEALLOCATE PREPARE stmt_faculty;

SET @col_study = (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'study_program'
);
SET @sql_study = IF(
  @col_study = 0,
  'ALTER TABLE users ADD COLUMN study_program VARCHAR(120) DEFAULT NULL AFTER faculty',
  'SELECT 1'
);
PREPARE stmt_study FROM @sql_study;
EXECUTE stmt_study;
DEALLOCATE PREPARE stmt_study;

-- 4. Tambahkan kolom pass_token pada vehicles bila belum ada
SET @col_pass = (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'vehicles' AND COLUMN_NAME = 'pass_token'
);
SET @sql_pass = IF(
  @col_pass = 0,
  'ALTER TABLE vehicles ADD COLUMN pass_token CHAR(64) DEFAULT NULL AFTER owner_user_id',
  'SELECT 1'
);
PREPARE stmt_pass FROM @sql_pass;
EXECUTE stmt_pass;
DEALLOCATE PREPARE stmt_pass;

SET @idx_pass = (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'vehicles' AND INDEX_NAME = 'uq_vehicles_pass_token'
);
SET @sql_idx_pass = IF(
  @idx_pass = 0,
  'ALTER TABLE vehicles ADD UNIQUE KEY uq_vehicles_pass_token (pass_token)',
  'SELECT 1'
);
PREPARE stmt_idx_pass FROM @sql_idx_pass;
EXECUTE stmt_idx_pass;
DEALLOCATE PREPARE stmt_idx_pass;

-- 4b. Tambahkan kolom bukti STNK & status approval admin pada vehicles
SET @col_stnk = (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'vehicles' AND COLUMN_NAME = 'stnk_file'
);
SET @sql_stnk = IF(
  @col_stnk = 0,
  'ALTER TABLE vehicles ADD COLUMN stnk_file VARCHAR(255) DEFAULT NULL AFTER notes',
  'SELECT 1'
);
PREPARE stmt_stnk FROM @sql_stnk;
EXECUTE stmt_stnk;
DEALLOCATE PREPARE stmt_stnk;

SET @col_approval = (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'vehicles' AND COLUMN_NAME = 'approval_status'
);
SET @sql_approval = IF(
  @col_approval = 0,
  "ALTER TABLE vehicles ADD COLUMN approval_status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending' AFTER stnk_file",
  'SELECT 1'
);
PREPARE stmt_approval FROM @sql_approval;
EXECUTE stmt_approval;
DEALLOCATE PREPARE stmt_approval;

SET @col_app_by = (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'vehicles' AND COLUMN_NAME = 'approved_by'
);
SET @sql_app_by = IF(
  @col_app_by = 0,
  'ALTER TABLE vehicles ADD COLUMN approved_by INT UNSIGNED DEFAULT NULL AFTER approval_status',
  'SELECT 1'
);
PREPARE stmt_app_by FROM @sql_app_by;
EXECUTE stmt_app_by;
DEALLOCATE PREPARE stmt_app_by;

SET @col_app_at = (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'vehicles' AND COLUMN_NAME = 'approved_at'
);
SET @sql_app_at = IF(
  @col_app_at = 0,
  'ALTER TABLE vehicles ADD COLUMN approved_at DATETIME DEFAULT NULL AFTER approved_by',
  'SELECT 1'
);
PREPARE stmt_app_at FROM @sql_app_at;
EXECUTE stmt_app_at;
DEALLOCATE PREPARE stmt_app_at;

SET @col_rej_reason = (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'vehicles' AND COLUMN_NAME = 'rejection_reason'
);
SET @sql_rej_reason = IF(
  @col_rej_reason = 0,
  'ALTER TABLE vehicles ADD COLUMN rejection_reason VARCHAR(255) DEFAULT NULL AFTER approved_at',
  'SELECT 1'
);
PREPARE stmt_rej_reason FROM @sql_rej_reason;
EXECUTE stmt_rej_reason;
DEALLOCATE PREPARE stmt_rej_reason;

SET @idx_approval = (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'vehicles' AND INDEX_NAME = 'idx_vehicles_approval'
);
SET @sql_idx_approval = IF(
  @idx_approval = 0,
  'ALTER TABLE vehicles ADD KEY idx_vehicles_approval (approval_status)',
  'SELECT 1'
);
PREPARE stmt_idx_approval FROM @sql_idx_approval;
EXECUTE stmt_idx_approval;
DEALLOCATE PREPARE stmt_idx_approval;

SET @fk_app_by = (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'vehicles' AND CONSTRAINT_NAME = 'fk_vehicles_approved_by'
);
SET @sql_fk_app_by = IF(
  @fk_app_by = 0,
  'ALTER TABLE vehicles ADD CONSTRAINT fk_vehicles_approved_by FOREIGN KEY (approved_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL',
  'SELECT 1'
);
PREPARE stmt_fk_app_by FROM @sql_fk_app_by;
EXECUTE stmt_fk_app_by;
DEALLOCATE PREPARE stmt_fk_app_by;

-- 5. Sinkronkan role_id untuk seluruh akun
UPDATE users SET role_id = CASE role
  WHEN 'admin' THEN 1
  WHEN 'petugas' THEN 2
  WHEN 'mahasiswa' THEN 3
  WHEN 'dosen' THEN 4
  ELSE 2
END;

-- 6. Pastikan composite index (vehicle_id, exit_time) pada parking_records tersedia
SET @idx_rec_veh_exit = (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'parking_records' AND INDEX_NAME = 'idx_record_vehicle_exit'
);
SET @sql_idx_rec_veh_exit = IF(
  @idx_rec_veh_exit = 0,
  'ALTER TABLE parking_records ADD KEY idx_record_vehicle_exit (vehicle_id, exit_time)',
  'SELECT 1'
);
PREPARE stmt_idx_rec_veh_exit FROM @sql_idx_rec_veh_exit;
EXECUTE stmt_idx_rec_veh_exit;
DEALLOCATE PREPARE stmt_idx_rec_veh_exit;

-- 7. Pastikan pengaturan cooldown scan tersedia
INSERT IGNORE INTO settings (setting_key, setting_value, description) VALUES
('scan_cooldown_seconds', '20', 'Jeda anti-pindai ganda QR Pass (detik)');
