-- =========================================================
-- DATABASE SISTEM INFORMASI PARKIR KAMPUS UBP KARAWANG
-- Versi khusus cPanel / Shared Hosting (tanpa CREATE DATABASE / USE)
-- Cara pakai: Pilih database yang sudah dibuat di cPanel -> tab Import -> pilih file ini.
-- =========================================================

SET NAMES utf8mb4;

-- 1. ROLES: daftar aktor/hak akses
CREATE TABLE IF NOT EXISTS roles (
  id TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
  role_name VARCHAR(30) NOT NULL,
  role_label VARCHAR(50) NOT NULL,
  description VARCHAR(255) DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_roles_name (role_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO roles (id, role_name, role_label, description) VALUES
(1, 'admin', 'Administrator', 'Mengelola pengguna, konfigurasi, data, dan laporan'),
(2, 'petugas', 'Petugas Parkir', 'Mencatat kendaraan masuk dan keluar serta melihat laporan'),
(3, 'mahasiswa', 'Mahasiswa', 'Mengelola kendaraan pribadi dan mengunduh QR Pass akses parkir'),
(4, 'dosen', 'Dosen', 'Mengelola kendaraan pribadi dan mengunduh QR Pass akses parkir');

-- 2. USERS: akun administrator, petugas, mahasiswa, dan dosen
CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  role_id TINYINT UNSIGNED DEFAULT NULL,
  full_name VARCHAR(100) NOT NULL,
  username VARCHAR(50) NOT NULL,
  identity_number VARCHAR(30) DEFAULT NULL,
  faculty VARCHAR(100) DEFAULT NULL,
  study_program VARCHAR(120) DEFAULT NULL,
  department VARCHAR(100) DEFAULT NULL,
  password_hash VARCHAR(255) NOT NULL,
  -- Kolom role 
  role ENUM('admin','petugas','mahasiswa','dosen') NOT NULL DEFAULT 'petugas',
  phone VARCHAR(20) DEFAULT NULL,
  address TEXT DEFAULT NULL,
  email VARCHAR(100) DEFAULT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  last_login_at DATETIME DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_username (username),
  UNIQUE KEY uq_users_identity (identity_number),
  UNIQUE KEY uq_users_email (email),
  KEY idx_users_role_id (role_id),
  CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles(id)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Isi role_id untuk akun lama/baru.
UPDATE users SET role_id = CASE role
  WHEN 'admin' THEN 1
  WHEN 'petugas' THEN 2
  WHEN 'mahasiswa' THEN 3
  WHEN 'dosen' THEN 4
  ELSE 2
END
WHERE role_id IS NULL;

-- Akun bawaan (abaikan jika username atau email sudah ada)
INSERT IGNORE INTO users (role_id, full_name, username, email, password_hash, role, is_active) VALUES
(1, 'Administrator Parkir', 'admin1', 'admin.parkir@ubpkarawang.ac.id', '$2y$10$dTQg1Yo9xU.QnR6UNZMVfuqZTZvRXfE1/HqOz1q7ko6PwtfvX7kUC', 'admin', 1),
(2, 'Petugas Parkir', 'petugas1', 'petugas.parkir@ubpkarawang.ac.id', '$2y$10$mFH9GFFWydExRJ3Olg6Lr.buQfsno4K54DvQsWrfzxmRN2R2eUwta', 'petugas', 1),
(4, 'Dosen UBP Karawang', 'dosen1', 'dosen.parkir@ubpkarawang.ac.id', '$2y$10$jCub5t4ULdAsXU1rUx4fDOoUAL/vtffOj/3Q2KQuaF8oHRHqg6qRO', 'dosen', 1),
(3, 'Surya Buana', 'if25.suryabuana', 'if25.suryabuana@mhs.ubpkarawang.ac.id', '$2y$10$9KUUGHZV9ampPr4f4GaPE.nJ6NDtFREFCJ4o5rdcY/OymIgwn6sFy', 'mahasiswa', 1);

-- 3. VEHICLES: master data kendaraan yang pernah terdaftar
CREATE TABLE IF NOT EXISTS vehicles (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  plate_number VARCHAR(15) NOT NULL,
  vehicle_type ENUM('Motor','Mobil','Lainnya') NOT NULL,
  owner_name VARCHAR(100) NOT NULL,
  owner_user_id INT UNSIGNED DEFAULT NULL,
  pass_token CHAR(64) DEFAULT NULL,
  color VARCHAR(40) DEFAULT NULL,
  brand VARCHAR(60) DEFAULT NULL,
  model VARCHAR(60) DEFAULT NULL,
  notes VARCHAR(255) DEFAULT NULL,
  stnk_file VARCHAR(255) DEFAULT NULL,
  approval_status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  approved_by INT UNSIGNED DEFAULT NULL,
  approved_at DATETIME DEFAULT NULL,
  rejection_reason VARCHAR(255) DEFAULT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_vehicles_plate (plate_number),
  UNIQUE KEY uq_vehicles_pass_token (pass_token),
  KEY idx_vehicles_owner (owner_user_id),
  KEY idx_vehicles_approval (approval_status),
  CONSTRAINT fk_vehicles_owner FOREIGN KEY (owner_user_id) REFERENCES users(id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_vehicles_approved_by FOREIGN KEY (approved_by) REFERENCES users(id)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. PARKING_AREAS: lokasi/blok parkir kampus
CREATE TABLE IF NOT EXISTS parking_areas (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  area_name VARCHAR(100) NOT NULL,
  area_code VARCHAR(20) NOT NULL,
  location_description VARCHAR(255) DEFAULT NULL,
  capacity INT UNSIGNED DEFAULT NULL,
  allowed_vehicle_type ENUM('Semua','Motor','Mobil','Lainnya') NOT NULL DEFAULT 'Semua',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_parking_area_code (area_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. PARKING_RECORDS: transaksi/sesi kendaraan masuk dan keluar.
CREATE TABLE IF NOT EXISTS parking_records (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  vehicle_id INT UNSIGNED DEFAULT NULL,
  parking_area_id INT UNSIGNED DEFAULT NULL,
  plate_number VARCHAR(15) NOT NULL,
  vehicle_type ENUM('Motor','Mobil','Lainnya') NOT NULL,
  owner_name VARCHAR(100) NOT NULL,
  purpose VARCHAR(150) DEFAULT NULL,
  entry_time DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  exit_time DATETIME DEFAULT NULL,
  qr_token CHAR(64) DEFAULT NULL,
  recorded_by INT UNSIGNED DEFAULT NULL,
  exit_recorded_by INT UNSIGNED DEFAULT NULL,
  notes VARCHAR(255) DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_plate_status (plate_number, exit_time),
  KEY idx_entry_time (entry_time),
  KEY idx_exit_time (exit_time),
  KEY idx_record_vehicle (vehicle_id),
  KEY idx_record_vehicle_exit (vehicle_id, exit_time),
  KEY idx_record_area (parking_area_id),
  KEY idx_recorded_by (recorded_by),
  KEY idx_exit_recorded_by (exit_recorded_by),
  UNIQUE KEY uq_parking_qr_token (qr_token),
  CONSTRAINT fk_parking_vehicle FOREIGN KEY (vehicle_id) REFERENCES vehicles(id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_parking_area FOREIGN KEY (parking_area_id) REFERENCES parking_areas(id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_parking_user FOREIGN KEY (recorded_by) REFERENCES users(id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_parking_exit_user FOREIGN KEY (exit_recorded_by) REFERENCES users(id)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. QR_CODES: riwayat token QR untuk sesi parkir
CREATE TABLE IF NOT EXISTS qr_codes (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  parking_record_id INT UNSIGNED NOT NULL,
  token CHAR(64) NOT NULL,
  generated_by INT UNSIGNED DEFAULT NULL,
  generated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expired_at DATETIME DEFAULT NULL,
  status ENUM('aktif','kedaluwarsa','dinonaktifkan') NOT NULL DEFAULT 'aktif',
  PRIMARY KEY (id),
  UNIQUE KEY uq_qr_token (token),
  KEY idx_qr_record (parking_record_id),
  KEY idx_qr_generated_by (generated_by),
  CONSTRAINT fk_qr_record FOREIGN KEY (parking_record_id) REFERENCES parking_records(id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_qr_user FOREIGN KEY (generated_by) REFERENCES users(id)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. ACTIVITY_LOGS: jejak aktivitas pengguna untuk audit
CREATE TABLE IF NOT EXISTS activity_logs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED DEFAULT NULL,
  action VARCHAR(80) NOT NULL,
  description TEXT DEFAULT NULL,
  entity_type VARCHAR(60) DEFAULT NULL,
  entity_id BIGINT UNSIGNED DEFAULT NULL,
  ip_address VARCHAR(45) DEFAULT NULL,
  user_agent VARCHAR(255) DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_activity_user (user_id),
  KEY idx_activity_action (action),
  KEY idx_activity_created (created_at),
  KEY idx_activity_entity (entity_type, entity_id),
  CONSTRAINT fk_activity_user FOREIGN KEY (user_id) REFERENCES users(id)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. SETTINGS: konfigurasi umum sistem
CREATE TABLE IF NOT EXISTS settings (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  setting_key VARCHAR(100) NOT NULL,
  setting_value TEXT DEFAULT NULL,
  description VARCHAR(255) DEFAULT NULL,
  updated_by INT UNSIGNED DEFAULT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_settings_key (setting_key),
  KEY idx_settings_user (updated_by),
  CONSTRAINT fk_settings_user FOREIGN KEY (updated_by) REFERENCES users(id)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO settings (setting_key, setting_value, description) VALUES
('campus_name', 'Universitas Buana Perjuangan Karawang', 'Nama institusi'),
('system_name', 'Sistem Informasi Parkir Kampus', 'Nama aplikasi'),
('qr_session_enabled', '1', 'Mengaktifkan QR sesi parkir'),
('scan_cooldown_seconds', '20', 'Jeda anti-pindai ganda QR Pass (detik)'),
('default_timezone', 'Asia/Jakarta', 'Zona waktu sistem');
