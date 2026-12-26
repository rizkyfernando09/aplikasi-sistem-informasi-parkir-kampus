-- =====================================================================
--  MyTender — Skema Database MySQL 8 (Sinkronisasi Produksi: 54 Tabel, 106 FK)
--  Sistem Informasi E-Tender dan Pemesanan Jasa Kontraktor Bangunan
--  dengan Mekanisme Pembayaran Bertahap Berbasis Web
-- ---------------------------------------------------------------------
--  Konvensi:
--   * Engine InnoDB, charset utf8mb4 / utf8mb4_unicode_ci
--   * PK  : BIGINT UNSIGNED AUTO_INCREMENT (kecuali tabel wilayah & Laravel)
--   * Uang: DECIMAL(15,2) dalam Rupiah (maks. 9.999.999.999.999,99)
--   * Persentase: DECIMAL(5,2) (0.00 - 100.00)
--   * Koordinat: DECIMAL(10,7) (presisi ~1 cm, cukup untuk Leaflet/OSM)
--   * created_at/updated_at mengikuti konvensi Laravel; deleted_at = SoftDeletes
--   * Tabel transaksi keuangan TIDAK memakai soft delete & FK = RESTRICT
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE DATABASE IF NOT EXISTS mytender
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE mytender;

-- =====================================================================
-- A. AUTENTIKASI & DATA MASTER
-- =====================================================================

CREATE TABLE users (
  id                       BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name                     VARCHAR(150)    NOT NULL,
  email                    VARCHAR(191)    NOT NULL,
  google_id                VARCHAR(191)    NULL COMMENT 'ID akun Google OAuth SSO',
  phone                    VARCHAR(20)     NULL COMMENT 'No. WhatsApp format 62xxxxxxxx (Fonnte)',
  password                 VARCHAR(255)    NOT NULL,
  role                     ENUM('client','contractor','admin') NOT NULL,
  avatar_path              VARCHAR(255)    NULL,
  is_active                TINYINT(1)      NOT NULL DEFAULT 1,
  banned_at                TIMESTAMP       NULL COMMENT 'Waktu akun dibanned Admin',
  banned_by                BIGINT UNSIGNED NULL COMMENT 'Admin yang melakukan ban',
  ban_reason               TEXT            NULL COMMENT 'Alasan pemblokiran akun',
  wa_notification_enabled  TINYINT(1)      NOT NULL DEFAULT 1,
  email_notification_enabled TINYINT(1)    NOT NULL DEFAULT 1,
  email_verified_at        TIMESTAMP       NULL,
  last_login_at            TIMESTAMP       NULL,
  remember_token           VARCHAR(100)    NULL,
  created_at               TIMESTAMP       NULL,
  updated_at               TIMESTAMP       NULL,
  deleted_at               TIMESTAMP       NULL,
  PRIMARY KEY (id),
  UNIQUE KEY users_email_unique (email),
  UNIQUE KEY users_google_id_unique (google_id),
  UNIQUE KEY users_phone_unique (phone),
  KEY users_role_active_idx (role, is_active),
  KEY users_banned_at_idx (banned_at),
  FOREIGN KEY (banned_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pelacakan perangkat & sesi login aktif pengguna
CREATE TABLE user_login_devices (
  id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id             BIGINT UNSIGNED NOT NULL,
  session_id          VARCHAR(100)    NULL,
  session_token       VARCHAR(64)     NULL,
  device_fingerprint  VARCHAR(64)     NOT NULL,
  device_type         VARCHAR(20)     NOT NULL DEFAULT 'desktop',
  device_name         VARCHAR(120)    NOT NULL,
  os_name             VARCHAR(60)     NULL,
  os_version          VARCHAR(40)     NULL,
  browser_name        VARCHAR(60)     NULL,
  browser_version     VARCHAR(40)     NULL,
  ip_address          VARCHAR(45)     NULL,
  viewport_size       VARCHAR(30)     NULL,
  orientation         VARCHAR(20)     NULL,
  is_trusted          TINYINT(1)      NOT NULL DEFAULT 1,
  logged_in_at        TIMESTAMP       NULL,
  last_active_at      TIMESTAMP       NULL,
  logged_out_at       TIMESTAMP       NULL,
  created_at          TIMESTAMP       NULL,
  updated_at          TIMESTAMP       NULL,
  PRIMARY KEY (id),
  KEY user_login_devices_session_id_index (session_id),
  KEY user_login_devices_session_token_index (session_token),
  KEY user_login_devices_device_fingerprint_index (device_fingerprint),
  KEY user_devices_active_idx (user_id, logged_out_at, last_active_at),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cache data wilayah dari API Emsifa (https://emsifa.github.io/api-wilayah-indonesia)
CREATE TABLE provinces (
  id    CHAR(2)      NOT NULL COMMENT 'Kode BPS provinsi, mis. 32',
  name  VARCHAR(100) NOT NULL,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE regencies (
  id           CHAR(4)      NOT NULL COMMENT 'Kode kab/kota, mis. 3273',
  province_id  CHAR(2)      NOT NULL,
  name         VARCHAR(100) NOT NULL,
  PRIMARY KEY (id),
  KEY regencies_province_idx (province_id),
  FOREIGN KEY (province_id) REFERENCES provinces(id) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE districts (
  id          CHAR(7)      NOT NULL COMMENT 'Kode kecamatan, mis. 3273010',
  regency_id  CHAR(4)      NOT NULL,
  name        VARCHAR(100) NOT NULL,
  PRIMARY KEY (id),
  KEY districts_regency_idx (regency_id),
  FOREIGN KEY (regency_id) REFERENCES regencies(id) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE specializations (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name         VARCHAR(100)    NOT NULL COMMENT 'Rumah Tinggal, Renovasi, Gedung Komersial, Interior, MEP, Jalan & Drainase, dll.',
  slug         VARCHAR(120)    NOT NULL,
  icon         VARCHAR(60)     NULL,
  description  TEXT            NULL,
  is_active    TINYINT(1)      NOT NULL DEFAULT 1,
  created_at   TIMESTAMP       NULL,
  updated_at   TIMESTAMP       NULL,
  PRIMARY KEY (id),
  UNIQUE KEY specializations_slug_unique (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE settings (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `key`        VARCHAR(100)    NOT NULL COMMENT 'mis. retention_percent, retention_days, platform_fee_percent, invoice_due_days',
  value        TEXT            NULL,
  type         ENUM('string','integer','decimal','boolean','json') NOT NULL DEFAULT 'string',
  description  VARCHAR(255)    NULL,
  created_at   TIMESTAMP       NULL,
  updated_at   TIMESTAMP       NULL,
  PRIMARY KEY (id),
  UNIQUE KEY settings_key_unique (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- B. PROFIL KLIEN & KREDIBILITAS KONTRAKTOR
-- =====================================================================

CREATE TABLE client_profiles (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id       BIGINT UNSIGNED NOT NULL,
  client_type   ENUM('individual','company') NOT NULL DEFAULT 'individual',
  company_name  VARCHAR(150)    NULL,
  address       TEXT            NULL,
  province_id   CHAR(2)         NULL,
  regency_id    CHAR(4)         NULL,
  district_id   CHAR(7)         NULL,
  postal_code   VARCHAR(10)     NULL,
  created_at    TIMESTAMP       NULL,
  updated_at    TIMESTAMP       NULL,
  PRIMARY KEY (id),
  UNIQUE KEY client_profiles_user_unique (user_id),
  FOREIGN KEY (user_id)     REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (province_id) REFERENCES provinces(id),
  FOREIGN KEY (regency_id)  REFERENCES regencies(id),
  FOREIGN KEY (district_id) REFERENCES districts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE contractor_profiles (
  id                        BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id                   BIGINT UNSIGNED NOT NULL,
  company_name              VARCHAR(150)    NOT NULL,
  slug                      VARCHAR(170)    NOT NULL,
  business_entity           ENUM('PT','CV','UD','Koperasi','Perorangan') NOT NULL,
  npwp                      VARCHAR(25)     NULL,
  nib                       VARCHAR(20)     NULL COMMENT 'Nomor Induk Berusaha (OSS RBA)',
  business_qualification    ENUM('kecil','menengah','besar') NULL COMMENT 'Kualifikasi SBU',
  description               TEXT            NULL,
  established_year          SMALLINT UNSIGNED NULL,
  employee_count            INT UNSIGNED    NULL,
  address                   TEXT            NULL,
  province_id               CHAR(2)         NULL,
  regency_id                CHAR(4)         NULL,
  district_id               CHAR(7)         NULL,
  latitude                  DECIMAL(10,7)   NULL,
  longitude                 DECIMAL(10,7)   NULL,
  logo_path                 VARCHAR(255)    NULL,
  website                   VARCHAR(191)    NULL,
  bank_name                 VARCHAR(60)     NULL COMMENT 'Rekening tujuan pencairan termin',
  bank_account_number       VARCHAR(30)     NULL,
  bank_account_holder       VARCHAR(150)    NULL,
  bank_updated_at           TIMESTAMP       NULL COMMENT 'Audit waktu perubahan rekening bank',
  legal_updated_at          TIMESTAMP       NULL COMMENT 'Audit waktu perubahan data legalitas',
  verification_status       ENUM('unverified','pending','verified','rejected','suspended') NOT NULL DEFAULT 'unverified',
  verification_submitted_at TIMESTAMP       NULL,
  verified_at               TIMESTAMP       NULL,
  verified_by               BIGINT UNSIGNED NULL,
  rejection_reason          TEXT            NULL,
  rating_avg                DECIMAL(3,2)    NOT NULL DEFAULT 0.00,
  rating_count              INT UNSIGNED    NOT NULL DEFAULT 0,
  completed_projects_count  INT UNSIGNED    NOT NULL DEFAULT 0,
  created_at                TIMESTAMP       NULL,
  updated_at                TIMESTAMP       NULL,
  deleted_at                TIMESTAMP       NULL,
  PRIMARY KEY (id),
  UNIQUE KEY contractor_profiles_user_unique (user_id),
  UNIQUE KEY contractor_profiles_slug_unique (slug),
  KEY contractor_profiles_verification_idx (verification_status),
  KEY contractor_profiles_region_idx (province_id, regency_id),
  KEY contractor_profiles_rating_idx (rating_avg),
  FOREIGN KEY (user_id)     REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (verified_by) REFERENCES users(id) ON DELETE SET NULL,
  FOREIGN KEY (province_id) REFERENCES provinces(id),
  FOREIGN KEY (regency_id)  REFERENCES regencies(id),
  FOREIGN KEY (district_id) REFERENCES districts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE contractor_documents (
  id                     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  contractor_profile_id  BIGINT UNSIGNED NOT NULL,
  type                   ENUM('nib','siujk','sbu','npwp','akta_pendirian','ktp_direktur','sertifikat_k3','other') NOT NULL,
  document_number        VARCHAR(100)    NULL,
  file_path              VARCHAR(255)    NOT NULL,
  original_name          VARCHAR(255)    NULL,
  issued_at              DATE            NULL,
  expires_at             DATE            NULL,
  status                 ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  reviewed_by            BIGINT UNSIGNED NULL,
  reviewed_at            TIMESTAMP       NULL,
  review_notes           TEXT            NULL,
  created_at             TIMESTAMP       NULL,
  updated_at             TIMESTAMP       NULL,
  PRIMARY KEY (id),
  KEY contractor_documents_profile_type_idx (contractor_profile_id, type),
  KEY contractor_documents_status_idx (status),
  KEY contractor_documents_expiry_idx (expires_at),
  FOREIGN KEY (contractor_profile_id) REFERENCES contractor_profiles(id) ON DELETE CASCADE,
  FOREIGN KEY (reviewed_by)           REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE contractor_specializations (
  contractor_profile_id  BIGINT UNSIGNED NOT NULL,
  specialization_id      BIGINT UNSIGNED NOT NULL,
  years_experience       TINYINT UNSIGNED NULL,
  PRIMARY KEY (contractor_profile_id, specialization_id),
  KEY contractor_specializations_spec_idx (specialization_id),
  FOREIGN KEY (contractor_profile_id) REFERENCES contractor_profiles(id) ON DELETE CASCADE,
  FOREIGN KEY (specialization_id)     REFERENCES specializations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Wilayah operasi kontraktor (dasar targeting email blast tender baru)
CREATE TABLE contractor_service_areas (
  contractor_profile_id  BIGINT UNSIGNED NOT NULL,
  regency_id             CHAR(4)         NOT NULL,
  PRIMARY KEY (contractor_profile_id, regency_id),
  KEY contractor_service_areas_regency_idx (regency_id),
  FOREIGN KEY (contractor_profile_id) REFERENCES contractor_profiles(id) ON DELETE CASCADE,
  FOREIGN KEY (regency_id)            REFERENCES regencies(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE portfolios (
  id                     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  contractor_profile_id  BIGINT UNSIGNED NOT NULL,
  specialization_id      BIGINT UNSIGNED NULL,
  title                  VARCHAR(150)    NOT NULL,
  description            TEXT            NULL,
  location               VARCHAR(150)    NULL,
  year                   SMALLINT UNSIGNED NULL,
  project_value          DECIMAL(15,2)   NULL,
  cover_path             VARCHAR(255)    NULL,
  created_at             TIMESTAMP       NULL,
  updated_at             TIMESTAMP       NULL,
  PRIMARY KEY (id),
  KEY portfolios_profile_idx (contractor_profile_id),
  FOREIGN KEY (contractor_profile_id) REFERENCES contractor_profiles(id) ON DELETE CASCADE,
  FOREIGN KEY (specialization_id)     REFERENCES specializations(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE portfolio_images (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  portfolio_id  BIGINT UNSIGNED NOT NULL,
  path          VARCHAR(255)    NOT NULL,
  caption       VARCHAR(191)    NULL,
  sort_order    SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  created_at    TIMESTAMP       NULL,
  updated_at    TIMESTAMP       NULL,
  PRIMARY KEY (id),
  KEY portfolio_images_portfolio_idx (portfolio_id, sort_order),
  FOREIGN KEY (portfolio_id) REFERENCES portfolios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Katalog jasa (dasar Direct Booking dari profil kontraktor)
CREATE TABLE service_catalogs (
  id                       BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  contractor_profile_id    BIGINT UNSIGNED NOT NULL,
  specialization_id        BIGINT UNSIGNED NULL,
  name                     VARCHAR(150)    NOT NULL COMMENT 'mis. Bangun Rumah Tipe 45, Renovasi Dapur',
  description              TEXT            NULL,
  unit                     ENUM('m2','m3','unit','titik','paket') NOT NULL DEFAULT 'm2',
  price_min                DECIMAL(15,2)   NOT NULL,
  price_max                DECIMAL(15,2)   NULL,
  estimated_duration_days  SMALLINT UNSIGNED NULL,
  is_active                TINYINT(1)      NOT NULL DEFAULT 1,
  created_at               TIMESTAMP       NULL,
  updated_at               TIMESTAMP       NULL,
  deleted_at               TIMESTAMP       NULL,
  PRIMARY KEY (id),
  KEY service_catalogs_profile_active_idx (contractor_profile_id, is_active),
  KEY service_catalogs_spec_idx (specialization_id),
  FOREIGN KEY (contractor_profile_id) REFERENCES contractor_profiles(id) ON DELETE CASCADE,
  FOREIGN KEY (specialization_id)     REFERENCES specializations(id) ON DELETE SET NULL,
  CONSTRAINT chk_service_price CHECK (price_max IS NULL OR price_max >= price_min)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- C. PENGADAAN: KALKULATOR, PROYEK, E-TENDER, DIRECT BOOKING
-- =====================================================================

-- Tarif acuan kalkulator estimasi biaya (Rp/m2) per kelas material & wilayah
CREATE TABLE cost_rates (
  id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  specialization_id  BIGINT UNSIGNED NULL,
  province_id        CHAR(2)         NULL COMMENT 'NULL = tarif nasional (default)',
  material_class     ENUM('standard','medium','luxury') NOT NULL,
  price_per_m2       DECIMAL(15,2)   NOT NULL,
  floor_multiplier   DECIMAL(4,2)    NOT NULL DEFAULT 1.10 COMMENT 'Faktor pengali per lantai tambahan',
  effective_from     DATE            NOT NULL,
  is_active          TINYINT(1)      NOT NULL DEFAULT 1,
  created_at         TIMESTAMP       NULL,
  updated_at         TIMESTAMP       NULL,
  PRIMARY KEY (id),
  KEY cost_rates_lookup_idx (specialization_id, material_class, province_id, is_active),
  FOREIGN KEY (specialization_id) REFERENCES specializations(id) ON DELETE CASCADE,
  FOREIGN KEY (province_id)       REFERENCES provinces(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Riwayat simulasi kalkulator (snapshot tarif saat dihitung)
CREATE TABLE cost_estimations (
  id                   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id              BIGINT UNSIGNED NULL COMMENT 'NULL = pengunjung (guest)',
  specialization_id    BIGINT UNSIGNED NULL,
  province_id          CHAR(2)         NULL,
  building_area_m2     DECIMAL(10,2)   NOT NULL,
  floors               TINYINT UNSIGNED NOT NULL DEFAULT 1,
  material_class       ENUM('standard','medium','luxury') NOT NULL,
  rate_per_m2          DECIMAL(15,2)   NOT NULL,
  floor_factor         DECIMAL(5,2)    NOT NULL DEFAULT 1.00,
  contingency_percent  DECIMAL(5,2)    NOT NULL DEFAULT 10.00,
  estimated_total      DECIMAL(15,2)   NOT NULL,
  breakdown            JSON            NULL COMMENT 'Rincian per kategori pekerjaan (persiapan, struktur, arsitektur, MEP, finishing)',
  created_at           TIMESTAMP       NULL,
  updated_at           TIMESTAMP       NULL,
  PRIMARY KEY (id),
  KEY cost_estimations_user_idx (user_id),
  FOREIGN KEY (user_id)           REFERENCES users(id) ON DELETE SET NULL,
  FOREIGN KEY (specialization_id) REFERENCES specializations(id) ON DELETE SET NULL,
  FOREIGN KEY (province_id)       REFERENCES provinces(id),
  CONSTRAINT chk_estimation_area CHECK (building_area_m2 > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Kebutuhan proyek klien (wadah siklus hidup: pengadaan -> kontrak -> serah terima)
CREATE TABLE projects (
  id                       BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  code                     VARCHAR(30)     NOT NULL COMMENT 'PRJ-2026-000123',
  client_id                BIGINT UNSIGNED NOT NULL,
  specialization_id        BIGINT UNSIGNED NULL,
  cost_estimation_id       BIGINT UNSIGNED NULL,
  procurement_method       ENUM('open_tender','direct_booking') NOT NULL,
  title                    VARCHAR(200)    NOT NULL,
  slug                     VARCHAR(220)    NOT NULL,
  description              TEXT            NOT NULL,
  building_type            ENUM('rumah_tinggal','ruko','gedung_kantor','gudang','fasilitas_umum','infrastruktur','interior','lainnya') NOT NULL DEFAULT 'rumah_tinggal',
  work_type                ENUM('new_build','renovation','extension','repair') NOT NULL DEFAULT 'new_build',
  land_area_m2             DECIMAL(10,2)   NULL,
  building_area_m2         DECIMAL(10,2)   NULL,
  floors                   TINYINT UNSIGNED NULL,
  material_class           ENUM('standard','medium','luxury') NULL,
  budget_ceiling           DECIMAL(15,2)   NOT NULL COMMENT 'Pagu anggaran (HPS klien)',
  expected_start_date      DATE            NULL,
  expected_duration_days   SMALLINT UNSIGNED NULL,
  address                  TEXT            NOT NULL,
  province_id              CHAR(2)         NOT NULL,
  regency_id               CHAR(4)         NOT NULL,
  district_id              CHAR(7)         NULL,
  latitude                 DECIMAL(10,7)   NULL,
  longitude                DECIMAL(10,7)   NULL,
  status                   ENUM('draft','procurement','contracted','ongoing','handover','retention','closed','cancelled') NOT NULL DEFAULT 'draft',
  cancelled_at             TIMESTAMP       NULL,
  cancel_reason            TEXT            NULL,
  created_at               TIMESTAMP       NULL,
  updated_at               TIMESTAMP       NULL,
  deleted_at               TIMESTAMP       NULL,
  PRIMARY KEY (id),
  UNIQUE KEY projects_code_unique (code),
  UNIQUE KEY projects_slug_unique (slug),
  KEY projects_client_status_idx (client_id, status),
  KEY projects_method_status_idx (procurement_method, status),
  KEY projects_region_idx (province_id, regency_id),
  KEY projects_spec_idx (specialization_id),
  KEY projects_geo_idx (latitude, longitude),
  FOREIGN KEY (client_id)          REFERENCES users(id),
  FOREIGN KEY (specialization_id)  REFERENCES specializations(id) ON DELETE SET NULL,
  FOREIGN KEY (cost_estimation_id) REFERENCES cost_estimations(id) ON DELETE SET NULL,
  FOREIGN KEY (province_id)        REFERENCES provinces(id),
  FOREIGN KEY (regency_id)         REFERENCES regencies(id),
  FOREIGN KEY (district_id)        REFERENCES districts(id),
  CONSTRAINT chk_project_budget CHECK (budget_ceiling > 0),
  CONSTRAINT chk_project_lat CHECK (latitude IS NULL OR latitude BETWEEN -11.5 AND 6.5),
  CONSTRAINT chk_project_lng CHECK (longitude IS NULL OR longitude BETWEEN 94.5 AND 141.5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tenders (
  id                     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tender_number          VARCHAR(40)     NOT NULL COMMENT 'TND/MYT/2026/XI/0012',
  project_id             BIGINT UNSIGNED NOT NULL,
  status                 ENUM('draft','published','evaluation','awarded','failed','cancelled') NOT NULL DEFAULT 'draft',
  requirements           TEXT            NULL COMMENT 'Syarat peserta: kualifikasi SBU, pengalaman, dll.',
  min_contractor_rating  DECIMAL(3,2)    NULL,
  published_at           TIMESTAMP       NULL,
  aanwijzing_deadline    DATETIME        NULL COMMENT 'Batas tanya jawab teknis',
  bid_deadline           DATETIME        NULL COMMENT 'Batas pemasukan penawaran (countdown)',
  evaluation_deadline    DATETIME        NULL COMMENT 'Batas klien menetapkan pemenang',
  awarded_bid_id         BIGINT UNSIGNED NULL,
  awarded_at             TIMESTAMP       NULL,
  closed_at              TIMESTAMP       NULL,
  cancel_reason          TEXT            NULL,
  bids_count             INT UNSIGNED    NOT NULL DEFAULT 0,
  questions_count        INT UNSIGNED    NOT NULL DEFAULT 0,
  view_count             INT UNSIGNED    NOT NULL DEFAULT 0,
  created_at             TIMESTAMP       NULL,
  updated_at             TIMESTAMP       NULL,
  PRIMARY KEY (id),
  UNIQUE KEY tenders_number_unique (tender_number),
  UNIQUE KEY tenders_project_unique (project_id),
  UNIQUE KEY tenders_awarded_bid_unique (awarded_bid_id),
  KEY tenders_status_deadline_idx (status, bid_deadline),
  KEY tenders_published_idx (published_at),
  FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
  CONSTRAINT chk_tender_deadlines CHECK (
    aanwijzing_deadline IS NULL OR bid_deadline IS NULL OR aanwijzing_deadline <= bid_deadline
  )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Aanwijzing online (tanya jawab teknis publik)
CREATE TABLE tender_questions (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tender_id     BIGINT UNSIGNED NOT NULL,
  asked_by      BIGINT UNSIGNED NOT NULL,
  question      TEXT            NOT NULL,
  answer        TEXT            NULL,
  answered_by   BIGINT UNSIGNED NULL,
  answered_at   TIMESTAMP       NULL,
  is_published  TINYINT(1)      NOT NULL DEFAULT 1,
  created_at    TIMESTAMP       NULL,
  updated_at    TIMESTAMP       NULL,
  PRIMARY KEY (id),
  KEY tender_questions_tender_idx (tender_id, created_at),
  FOREIGN KEY (tender_id)   REFERENCES tenders(id) ON DELETE CASCADE,
  FOREIGN KEY (asked_by)    REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (answered_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE bids (
  id                     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  bid_number             VARCHAR(40)     NOT NULL COMMENT 'BID-2026-000231',
  tender_id              BIGINT UNSIGNED NOT NULL,
  contractor_profile_id  BIGINT UNSIGNED NOT NULL,
  offered_price          DECIMAL(15,2)   NOT NULL,
  duration_days          SMALLINT UNSIGNED NOT NULL,
  proposed_start_date    DATE            NULL,
  warranty_days          SMALLINT UNSIGNED NOT NULL DEFAULT 30,
  technical_proposal     TEXT            NULL COMMENT 'Metode kerja, tenaga ahli, peralatan',
  notes                  TEXT            NULL,
  status                 ENUM('draft','submitted','withdrawn','shortlisted','won','lost','disqualified') NOT NULL DEFAULT 'draft',
  submitted_at           TIMESTAMP       NULL,
  withdrawn_at           TIMESTAMP       NULL,
  evaluation_notes       TEXT            NULL,
  evaluated_at           TIMESTAMP       NULL,
  created_at             TIMESTAMP       NULL,
  updated_at             TIMESTAMP       NULL,
  PRIMARY KEY (id),
  UNIQUE KEY bids_number_unique (bid_number),
  UNIQUE KEY bids_tender_contractor_unique (tender_id, contractor_profile_id),
  KEY bids_tender_status_price_idx (tender_id, status, offered_price),
  KEY bids_contractor_status_idx (contractor_profile_id, status),
  FOREIGN KEY (tender_id)             REFERENCES tenders(id) ON DELETE CASCADE,
  FOREIGN KEY (contractor_profile_id) REFERENCES contractor_profiles(id),
  CONSTRAINT chk_bid_price CHECK (offered_price > 0),
  CONSTRAINT chk_bid_duration CHECK (duration_days > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Rincian RAB terstruktur (untuk komparasi side-by-side per kategori pekerjaan)
CREATE TABLE bid_items (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  bid_id         BIGINT UNSIGNED NOT NULL,
  sort_order     SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  work_category  ENUM('preparation','structure','architecture','mep','finishing','other') NOT NULL,
  description    VARCHAR(255)    NOT NULL,
  volume         DECIMAL(12,2)   NOT NULL,
  unit           VARCHAR(20)     NOT NULL,
  unit_price     DECIMAL(15,2)   NOT NULL,
  subtotal       DECIMAL(15,2)   NOT NULL,
  created_at     TIMESTAMP       NULL,
  updated_at     TIMESTAMP       NULL,
  PRIMARY KEY (id),
  KEY bid_items_bid_category_idx (bid_id, work_category),
  FOREIGN KEY (bid_id) REFERENCES bids(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE tenders
  ADD CONSTRAINT tenders_awarded_bid_fk
  FOREIGN KEY (awarded_bid_id) REFERENCES bids(id) ON DELETE SET NULL;

-- Direct Booking dari profil kontraktor
CREATE TABLE bookings (
  id                     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  booking_number         VARCHAR(40)     NOT NULL COMMENT 'BKG-2026-000087',
  project_id             BIGINT UNSIGNED NOT NULL,
  contractor_profile_id  BIGINT UNSIGNED NOT NULL,
  service_catalog_id     BIGINT UNSIGNED NULL,
  status                 ENUM('requested','survey_scheduled','surveyed','quoted','accepted','declined','cancelled','expired') NOT NULL DEFAULT 'requested',
  client_message         TEXT            NULL,
  quoted_price           DECIMAL(15,2)   NULL,
  quoted_duration_days   SMALLINT UNSIGNED NULL,
  quotation_notes        TEXT            NULL,
  quoted_at              TIMESTAMP       NULL,
  responded_at           TIMESTAMP       NULL,
  expires_at             TIMESTAMP       NULL COMMENT 'Kedaluwarsa bila kontraktor tidak merespons (mis. 3x24 jam)',
  cancel_reason          TEXT            NULL,
  created_at             TIMESTAMP       NULL,
  updated_at             TIMESTAMP       NULL,
  PRIMARY KEY (id),
  UNIQUE KEY bookings_number_unique (booking_number),
  UNIQUE KEY bookings_project_unique (project_id),
  KEY bookings_contractor_status_idx (contractor_profile_id, status),
  KEY bookings_status_expiry_idx (status, expires_at),
  FOREIGN KEY (project_id)            REFERENCES projects(id) ON DELETE CASCADE,
  FOREIGN KEY (contractor_profile_id) REFERENCES contractor_profiles(id),
  FOREIGN KEY (service_catalog_id)    REFERENCES service_catalogs(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Site Visit Scheduler (survei lokasi)
CREATE TABLE site_visits (
  id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  booking_id        BIGINT UNSIGNED NOT NULL,
  proposed_by       BIGINT UNSIGNED NOT NULL,
  scheduled_at      DATETIME        NOT NULL,
  duration_minutes  SMALLINT UNSIGNED NOT NULL DEFAULT 60,
  status            ENUM('proposed','confirmed','rescheduled','completed','cancelled','no_show') NOT NULL DEFAULT 'proposed',
  location_notes    TEXT            NULL,
  result_notes      TEXT            NULL,
  measured_area_m2  DECIMAL(10,2)   NULL,
  confirmed_at      TIMESTAMP       NULL,
  completed_at      TIMESTAMP       NULL,
  created_at        TIMESTAMP       NULL,
  updated_at        TIMESTAMP       NULL,
  PRIMARY KEY (id),
  KEY site_visits_booking_status_idx (booking_id, status),
  KEY site_visits_schedule_idx (scheduled_at),
  FOREIGN KEY (booking_id)  REFERENCES bookings(id) ON DELETE CASCADE,
  FOREIGN KEY (proposed_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- D. KONTRAK DIGITAL, TERMIN, PROGRES, ADDENDUM, SERAH TERIMA
-- =====================================================================

-- Template skema termin (mis. "Standar 3 Termin": 30% / 40% / 30%)
CREATE TABLE payment_schemes (
  id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name               VARCHAR(100)    NOT NULL,
  description        TEXT            NULL,
  retention_percent  DECIMAL(5,2)    NOT NULL DEFAULT 5.00,
  retention_days     SMALLINT UNSIGNED NOT NULL DEFAULT 30,
  is_default         TINYINT(1)      NOT NULL DEFAULT 0,
  is_active          TINYINT(1)      NOT NULL DEFAULT 1,
  created_at         TIMESTAMP       NULL,
  updated_at         TIMESTAMP       NULL,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payment_scheme_items (
  id                       BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  payment_scheme_id        BIGINT UNSIGNED NOT NULL,
  sequence                 TINYINT UNSIGNED NOT NULL,
  name                     VARCHAR(100)    NOT NULL COMMENT 'Termin 1 - Uang Muka',
  type                     ENUM('down_payment','progress','handover') NOT NULL,
  percentage               DECIMAL(5,2)    NOT NULL COMMENT 'Porsi nilai kontrak',
  progress_target_percent  DECIMAL(5,2)    NOT NULL COMMENT 'Syarat progres fisik kumulatif',
  PRIMARY KEY (id),
  UNIQUE KEY payment_scheme_items_seq_unique (payment_scheme_id, sequence),
  FOREIGN KEY (payment_scheme_id) REFERENCES payment_schemes(id) ON DELETE CASCADE,
  CONSTRAINT chk_scheme_item_pct CHECK (percentage > 0 AND percentage <= 100),
  CONSTRAINT chk_scheme_item_target CHECK (progress_target_percent BETWEEN 0 AND 100)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Surat Perjanjian Kerja (SPK) — mengunci nilai, durasi & skema termin
CREATE TABLE contracts (
  id                      BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  contract_number         VARCHAR(50)     NOT NULL COMMENT '012/SPK/MYT/XI/2026',
  project_id              BIGINT UNSIGNED NOT NULL,
  client_id               BIGINT UNSIGNED NOT NULL,
  contractor_profile_id   BIGINT UNSIGNED NOT NULL,
  source                  ENUM('tender','booking') NOT NULL,
  bid_id                  BIGINT UNSIGNED NULL,
  booking_id              BIGINT UNSIGNED NULL,
  payment_scheme_id       BIGINT UNSIGNED NULL,
  original_value          DECIMAL(15,2)   NOT NULL COMMENT 'Nilai kontrak awal (terkunci)',
  current_value           DECIMAL(15,2)   NOT NULL COMMENT 'Nilai setelah addendum',
  original_duration_days  SMALLINT UNSIGNED NOT NULL,
  current_duration_days   SMALLINT UNSIGNED NOT NULL,
  start_date              DATE            NULL,
  end_date                DATE            NULL,
  retention_percent       DECIMAL(5,2)    NOT NULL DEFAULT 5.00,
  retention_days          SMALLINT UNSIGNED NOT NULL DEFAULT 30,
  platform_fee_percent    DECIMAL(5,2)    NOT NULL DEFAULT 0.00,
  terms_and_conditions    LONGTEXT        NULL,
  overall_progress        DECIMAL(5,2)    NOT NULL DEFAULT 0.00 COMMENT 'Progres fisik kumulatif terakhir yang disetujui',
  status                  ENUM('draft','pending_signature','active','suspended','handover','retention','completed','terminated') NOT NULL DEFAULT 'draft',
  client_signed_at        TIMESTAMP       NULL,
  contractor_signed_at    TIMESTAMP       NULL,
  activated_at            TIMESTAMP       NULL,
  completed_at            TIMESTAMP       NULL,
  terminated_at           TIMESTAMP       NULL,
  termination_reason      TEXT            NULL,
  created_at              TIMESTAMP       NULL,
  updated_at              TIMESTAMP       NULL,
  PRIMARY KEY (id),
  UNIQUE KEY contracts_number_unique (contract_number),
  UNIQUE KEY contracts_project_unique (project_id),
  UNIQUE KEY contracts_bid_unique (bid_id),
  UNIQUE KEY contracts_booking_unique (booking_id),
  KEY contracts_status_idx (status),
  KEY contracts_client_status_idx (client_id, status),
  KEY contracts_contractor_status_idx (contractor_profile_id, status),
  KEY contracts_end_date_idx (end_date),
  FOREIGN KEY (project_id)            REFERENCES projects(id),
  FOREIGN KEY (client_id)             REFERENCES users(id),
  FOREIGN KEY (contractor_profile_id) REFERENCES contractor_profiles(id),
  FOREIGN KEY (bid_id)                REFERENCES bids(id),
  FOREIGN KEY (booking_id)            REFERENCES bookings(id),
  FOREIGN KEY (payment_scheme_id)     REFERENCES payment_schemes(id),
  CONSTRAINT chk_contract_value CHECK (original_value > 0 AND current_value > 0),
  CONSTRAINT chk_contract_progress CHECK (overall_progress BETWEEN 0 AND 100),
  CONSTRAINT chk_contract_retention CHECK (retention_percent BETWEEN 0 AND 10)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Termin pembayaran (Milestone Gate)
CREATE TABLE milestones (
  id                       BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  contract_id              BIGINT UNSIGNED NOT NULL,
  sequence                 TINYINT UNSIGNED NOT NULL,
  name                     VARCHAR(100)    NOT NULL,
  type                     ENUM('down_payment','progress','handover') NOT NULL,
  percentage               DECIMAL(5,2)    NOT NULL,
  amount                   DECIMAL(15,2)   NOT NULL,
  progress_target_percent  DECIMAL(5,2)    NOT NULL,
  due_date                 DATE            NULL COMMENT 'Jatuh tempo pembayaran invoice termin',
  status                   ENUM('locked','awaiting_payment','funded','under_review','approved','disbursed','disputed','cancelled') NOT NULL DEFAULT 'locked',
  invoiced_at              TIMESTAMP       NULL,
  funded_at                TIMESTAMP       NULL,
  submitted_at             TIMESTAMP       NULL,
  approved_at              TIMESTAMP       NULL,
  approved_by              BIGINT UNSIGNED NULL,
  disbursed_at             TIMESTAMP       NULL,
  revision_count           TINYINT UNSIGNED NOT NULL DEFAULT 0,
  created_at               TIMESTAMP       NULL,
  updated_at               TIMESTAMP       NULL,
  PRIMARY KEY (id),
  UNIQUE KEY milestones_contract_seq_unique (contract_id, sequence),
  KEY milestones_status_due_idx (status, due_date),
  FOREIGN KEY (contract_id) REFERENCES contracts(id),
  FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT chk_milestone_pct CHECK (percentage > 0 AND percentage <= 100),
  CONSTRAINT chk_milestone_target CHECK (progress_target_percent BETWEEN 0 AND 100),
  CONSTRAINT chk_milestone_amount CHECK (amount > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Log progres lapangan (foto disimpan di tabel documents, category = progress_photo)
CREATE TABLE progress_reports (
  id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  contract_id         BIGINT UNSIGNED NOT NULL,
  milestone_id        BIGINT UNSIGNED NULL COMMENT 'Termin yang sedang dikerjakan',
  reported_by         BIGINT UNSIGNED NOT NULL,
  report_date         DATE            NOT NULL,
  progress_percent    DECIMAL(5,2)    NOT NULL COMMENT 'Progres fisik kumulatif',
  previous_percent    DECIMAL(5,2)    NOT NULL DEFAULT 0.00,
  title               VARCHAR(150)    NOT NULL,
  description         TEXT            NOT NULL,
  workers_count       SMALLINT UNSIGNED NULL,
  weather             ENUM('sunny','cloudy','rainy','storm') NULL,
  issues              TEXT            NULL COMMENT 'Kendala lapangan',
  is_milestone_claim  TINYINT(1)      NOT NULL DEFAULT 0 COMMENT '1 = klaim target termin tercapai',
  status              ENUM('submitted','approved','revision_requested','rejected') NOT NULL DEFAULT 'submitted',
  reviewed_by         BIGINT UNSIGNED NULL,
  reviewed_at         TIMESTAMP       NULL,
  review_notes        TEXT            NULL,
  created_at          TIMESTAMP       NULL,
  updated_at          TIMESTAMP       NULL,
  PRIMARY KEY (id),
  KEY progress_reports_contract_date_idx (contract_id, report_date),
  KEY progress_reports_milestone_status_idx (milestone_id, status),
  FOREIGN KEY (contract_id)  REFERENCES contracts(id),
  FOREIGN KEY (milestone_id) REFERENCES milestones(id) ON DELETE SET NULL,
  FOREIGN KEY (reported_by)  REFERENCES users(id),
  FOREIGN KEY (reviewed_by)  REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT chk_progress_pct CHECK (progress_percent BETWEEN 0 AND 100 AND previous_percent BETWEEN 0 AND 100)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Addendum / Change Order (approval dua arah)
CREATE TABLE addenda (
  id                    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  addendum_number       VARCHAR(50)     NOT NULL COMMENT '01/ADD/012/SPK/MYT/XI/2026',
  contract_id           BIGINT UNSIGNED NOT NULL,
  requested_by          BIGINT UNSIGNED NOT NULL,
  requester_role        ENUM('client','contractor') NOT NULL,
  type                  ENUM('additional_work','reduced_work','time_extension','mixed') NOT NULL,
  title                 VARCHAR(150)    NOT NULL,
  reason                TEXT            NOT NULL,
  value_change          DECIMAL(15,2)   NOT NULL DEFAULT 0.00 COMMENT 'Positif = kerja tambah, negatif = kerja kurang',
  duration_change_days  INT             NOT NULL DEFAULT 0,
  value_before          DECIMAL(15,2)   NOT NULL,
  value_after           DECIMAL(15,2)   NOT NULL,
  duration_before       SMALLINT UNSIGNED NOT NULL,
  duration_after        SMALLINT UNSIGNED NOT NULL,
  status                ENUM('draft','pending_approval','approved','rejected','cancelled') NOT NULL DEFAULT 'draft',
  responded_by          BIGINT UNSIGNED NULL,
  responded_at          TIMESTAMP       NULL,
  response_notes        TEXT            NULL,
  applied_at            TIMESTAMP       NULL,
  created_at            TIMESTAMP       NULL,
  updated_at            TIMESTAMP       NULL,
  PRIMARY KEY (id),
  UNIQUE KEY addenda_number_unique (addendum_number),
  KEY addenda_contract_status_idx (contract_id, status),
  FOREIGN KEY (contract_id)  REFERENCES contracts(id),
  FOREIGN KEY (requested_by) REFERENCES users(id),
  FOREIGN KEY (responded_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT chk_addendum_value CHECK (value_after > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Berita Acara Serah Terima: PHO (BAST I) & FHO (BAST II, setelah masa retensi)
CREATE TABLE handovers (
  id                    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  bast_number           VARCHAR(50)     NOT NULL COMMENT '003/BAST-I/MYT/XI/2026',
  contract_id           BIGINT UNSIGNED NOT NULL,
  type                  ENUM('pho','fho') NOT NULL COMMENT 'pho = BAST I, fho = BAST II',
  inspection_date       DATE            NULL,
  defect_notes          TEXT            NULL,
  status                ENUM('draft','pending_signature','signed','rejected') NOT NULL DEFAULT 'draft',
  client_signed_at      TIMESTAMP       NULL,
  contractor_signed_at  TIMESTAMP       NULL,
  signed_at             TIMESTAMP       NULL,
  created_at            TIMESTAMP       NULL,
  updated_at            TIMESTAMP       NULL,
  PRIMARY KEY (id),
  UNIQUE KEY handovers_number_unique (bast_number),
  UNIQUE KEY handovers_contract_type_unique (contract_id, type),
  FOREIGN KEY (contract_id) REFERENCES contracts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Dana retensi / masa pemeliharaan (default 5% selama 30 hari)
CREATE TABLE retentions (
  id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  contract_id     BIGINT UNSIGNED NOT NULL,
  handover_id     BIGINT UNSIGNED NULL COMMENT 'BAST I (PHO) pemicu retensi',
  percent         DECIMAL(5,2)    NOT NULL,
  amount          DECIMAL(15,2)   NOT NULL,
  held_at         TIMESTAMP       NULL,
  release_due_at  TIMESTAMP       NULL,
  status          ENUM('held','claimed','released','forfeited') NOT NULL DEFAULT 'held',
  claim_notes     TEXT            NULL COMMENT 'Klaim cacat/kerusakan oleh klien',
  released_at     TIMESTAMP       NULL,
  released_by     BIGINT UNSIGNED NULL,
  created_at      TIMESTAMP       NULL,
  updated_at      TIMESTAMP       NULL,
  PRIMARY KEY (id),
  UNIQUE KEY retentions_contract_unique (contract_id),
  KEY retentions_status_due_idx (status, release_due_at),
  FOREIGN KEY (contract_id) REFERENCES contracts(id),
  FOREIGN KEY (handover_id) REFERENCES handovers(id) ON DELETE SET NULL,
  FOREIGN KEY (released_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE reviews (
  id                     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  contract_id            BIGINT UNSIGNED NOT NULL,
  client_id              BIGINT UNSIGNED NOT NULL,
  contractor_profile_id  BIGINT UNSIGNED NOT NULL,
  rating                 TINYINT UNSIGNED NOT NULL,
  quality_rating         TINYINT UNSIGNED NULL,
  timeliness_rating      TINYINT UNSIGNED NULL,
  communication_rating   TINYINT UNSIGNED NULL,
  comment                TEXT            NULL,
  created_at             TIMESTAMP       NULL,
  updated_at             TIMESTAMP       NULL,
  PRIMARY KEY (id),
  UNIQUE KEY reviews_contract_unique (contract_id),
  KEY reviews_contractor_idx (contractor_profile_id),
  FOREIGN KEY (contract_id)           REFERENCES contracts(id),
  FOREIGN KEY (client_id)             REFERENCES users(id),
  FOREIGN KEY (contractor_profile_id) REFERENCES contractor_profiles(id),
  CONSTRAINT chk_review_rating CHECK (rating BETWEEN 1 AND 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- E. KEUANGAN: INVOICE, MIDTRANS, ESCROW, PENCAIRAN, SENGKETA
-- =====================================================================

CREATE TABLE invoices (
  id                   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  invoice_number       VARCHAR(50)     NOT NULL COMMENT 'INV/MYT/2026/11/000045',
  contract_id          BIGINT UNSIGNED NOT NULL,
  milestone_id         BIGINT UNSIGNED NULL,
  addendum_id          BIGINT UNSIGNED NULL,
  type                 ENUM('milestone','addendum') NOT NULL DEFAULT 'milestone',
  amount               DECIMAL(15,2)   NOT NULL,
  admin_fee            DECIMAL(15,2)   NOT NULL DEFAULT 0.00,
  total_amount         DECIMAL(15,2)   NOT NULL,
  status               ENUM('unpaid','paid','overdue','cancelled','void') NOT NULL DEFAULT 'unpaid',
  issued_at            TIMESTAMP       NULL,
  due_date             DATE            NOT NULL,
  paid_at              TIMESTAMP       NULL,
  reminder_sent_at     TIMESTAMP       NULL COMMENT 'Pengingat H-3 (email + WA)',
  overdue_notified_at  TIMESTAMP       NULL,
  void_reason          VARCHAR(255)    NULL,
  created_at           TIMESTAMP       NULL,
  updated_at           TIMESTAMP       NULL,
  PRIMARY KEY (id),
  UNIQUE KEY invoices_number_unique (invoice_number),
  KEY invoices_status_due_idx (status, due_date),
  KEY invoices_contract_idx (contract_id),
  KEY invoices_milestone_status_idx (milestone_id, status),
  FOREIGN KEY (contract_id)  REFERENCES contracts(id),
  FOREIGN KEY (milestone_id) REFERENCES milestones(id),
  FOREIGN KEY (addendum_id)  REFERENCES addenda(id),
  CONSTRAINT chk_invoice_amount CHECK (amount > 0 AND total_amount >= amount)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Satu invoice dapat memiliki beberapa percobaan bayar (token Snap kedaluwarsa, ganti metode, dsb.)
CREATE TABLE payments (
  id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  invoice_id          BIGINT UNSIGNED NOT NULL,
  order_id            VARCHAR(50)     NOT NULL COMMENT 'Order ID Midtrans, mis. MYT-INV000045-1',
  gateway             ENUM('midtrans','manual') NOT NULL DEFAULT 'midtrans',
  snap_token          VARCHAR(255)    NULL,
  snap_redirect_url   VARCHAR(255)    NULL,
  gross_amount        DECIMAL(15,2)   NOT NULL,
  payment_type        VARCHAR(50)     NULL COMMENT 'bank_transfer, qris, gopay, credit_card, echannel',
  bank                VARCHAR(30)     NULL,
  va_number           VARCHAR(50)     NULL,
  transaction_id      VARCHAR(100)    NULL COMMENT 'transaction_id dari Midtrans',
  transaction_status  ENUM('pending','capture','settlement','deny','cancel','expire','failure','refund','partial_refund') NOT NULL DEFAULT 'pending',
  fraud_status        VARCHAR(20)     NULL,
  transaction_time    DATETIME        NULL,
  settlement_time     DATETIME        NULL,
  expiry_time         DATETIME        NULL,
  raw_notification    JSON            NULL,
  created_at          TIMESTAMP       NULL,
  updated_at          TIMESTAMP       NULL,
  PRIMARY KEY (id),
  UNIQUE KEY payments_order_unique (order_id),
  UNIQUE KEY payments_transaction_unique (transaction_id),
  KEY payments_invoice_status_idx (invoice_id, transaction_status),
  FOREIGN KEY (invoice_id) REFERENCES invoices(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Log mentah callback/webhook Midtrans (idempotensi & audit)
CREATE TABLE payment_webhook_logs (
  id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id            VARCHAR(100)    NULL,
  transaction_status  VARCHAR(30)     NULL,
  status_code         VARCHAR(5)      NULL,
  gross_amount        VARCHAR(30)     NULL,
  signature_key       VARCHAR(255)    NULL,
  is_signature_valid  TINYINT(1)      NOT NULL DEFAULT 0,
  payload             JSON            NOT NULL,
  ip_address          VARCHAR(45)     NULL,
  processing_result   ENUM('processed','ignored_duplicate','invalid_signature','not_found','error') NULL,
  error_message       TEXT            NULL,
  processed_at        TIMESTAMP       NULL,
  created_at          TIMESTAMP       NULL,
  PRIMARY KEY (id),
  KEY payment_webhook_logs_order_idx (order_id),
  KEY payment_webhook_logs_created_idx (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pencairan dana ke rekening kontraktor (dieksekusi Admin)
CREATE TABLE disbursements (
  id                     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  disbursement_number    VARCHAR(50)     NOT NULL COMMENT 'DSB/MYT/2026/11/000019',
  contract_id            BIGINT UNSIGNED NOT NULL,
  contractor_profile_id  BIGINT UNSIGNED NOT NULL,
  milestone_id           BIGINT UNSIGNED NULL,
  retention_id           BIGINT UNSIGNED NULL,
  addendum_id            BIGINT UNSIGNED NULL,
  dispute_id             BIGINT UNSIGNED NULL,
  type                   VARCHAR(30)     NOT NULL COMMENT 'milestone, retention, addendum, dispute_settlement',
  gross_amount           DECIMAL(15,2)   NOT NULL,
  retention_deducted     DECIMAL(15,2)   NOT NULL DEFAULT 0.00,
  platform_fee           DECIMAL(15,2)   NOT NULL DEFAULT 0.00,
  net_amount             DECIMAL(15,2)   NOT NULL,
  bank_name              VARCHAR(60)     NOT NULL COMMENT 'Snapshot rekening saat pencairan',
  bank_account_number    VARCHAR(30)     NOT NULL,
  bank_account_holder    VARCHAR(150)    NOT NULL,
  status                 ENUM('pending','processing','completed','failed') NOT NULL DEFAULT 'pending',
  processed_by           BIGINT UNSIGNED NULL,
  processed_at           TIMESTAMP       NULL,
  transfer_reference     VARCHAR(100)    NULL,
  transfer_proof_path    VARCHAR(255)    NULL,
  notes                  TEXT            NULL,
  created_at             TIMESTAMP       NULL,
  updated_at             TIMESTAMP       NULL,
  PRIMARY KEY (id),
  UNIQUE KEY disbursements_number_unique (disbursement_number),
  UNIQUE KEY disbursements_milestone_type_unique (milestone_id, type),
  UNIQUE KEY disbursements_retention_type_unique (retention_id, type),
  UNIQUE KEY disbursements_addendum_type_unique (addendum_id, type),
  UNIQUE KEY disbursements_dispute_type_unique (dispute_id, type),
  KEY disbursements_status_idx (status),
  KEY disbursements_contractor_idx (contractor_profile_id, status),
  KEY disbursements_contract_idx (contract_id),
  FOREIGN KEY (contract_id)           REFERENCES contracts(id),
  FOREIGN KEY (contractor_profile_id) REFERENCES contractor_profiles(id),
  FOREIGN KEY (milestone_id)          REFERENCES milestones(id),
  FOREIGN KEY (retention_id)          REFERENCES retentions(id),
  FOREIGN KEY (addendum_id)           REFERENCES addenda(id) ON DELETE SET NULL,
  FOREIGN KEY (dispute_id)            REFERENCES disputes(id) ON DELETE SET NULL,
  FOREIGN KEY (processed_by)          REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT chk_disbursement_net CHECK (net_amount = gross_amount - retention_deducted - platform_fee AND net_amount >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pusat Resolusi Sengketa
CREATE TABLE disputes (
  id                         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  ticket_number              VARCHAR(30)     NOT NULL COMMENT 'DSP-2026-0007',
  contract_id                BIGINT UNSIGNED NOT NULL,
  milestone_id               BIGINT UNSIGNED NULL,
  raised_by                  BIGINT UNSIGNED NOT NULL,
  category                   ENUM('progress_quality','payment','delay','addendum','retention_claim','other') NOT NULL,
  subject                    VARCHAR(191)    NOT NULL,
  description                TEXT            NOT NULL,
  priority                   ENUM('low','medium','high') NOT NULL DEFAULT 'medium',
  status                     ENUM('open','under_review','awaiting_response','resolved','closed') NOT NULL DEFAULT 'open',
  assigned_admin_id          BIGINT UNSIGNED NULL,
  resolution                 ENUM('release_to_contractor','refund_to_client','partial_split','rework_required','no_action') NULL,
  contractor_share_percent   DECIMAL(5,2)    NULL COMMENT 'Untuk resolusi partial_split',
  resolution_notes           TEXT            NULL,
  resolved_at                TIMESTAMP       NULL,
  closed_at                  TIMESTAMP       NULL,
  created_at                 TIMESTAMP       NULL,
  updated_at                 TIMESTAMP       NULL,
  PRIMARY KEY (id),
  UNIQUE KEY disputes_ticket_unique (ticket_number),
  KEY disputes_status_priority_idx (status, priority),
  KEY disputes_contract_idx (contract_id),
  KEY disputes_admin_idx (assigned_admin_id, status),
  FOREIGN KEY (contract_id)       REFERENCES contracts(id),
  FOREIGN KEY (milestone_id)      REFERENCES milestones(id),
  FOREIGN KEY (raised_by)         REFERENCES users(id),
  FOREIGN KEY (assigned_admin_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Buku besar escrow (append-only, tidak pernah di-UPDATE/DELETE)
CREATE TABLE escrow_transactions (
  id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  transaction_code  VARCHAR(40)     NOT NULL COMMENT 'ESC-20261124-000123',
  contract_id       BIGINT UNSIGNED NOT NULL,
  milestone_id      BIGINT UNSIGNED NULL,
  invoice_id        BIGINT UNSIGNED NULL,
  payment_id        BIGINT UNSIGNED NULL,
  disbursement_id   BIGINT UNSIGNED NULL,
  retention_id      BIGINT UNSIGNED NULL,
  dispute_id        BIGINT UNSIGNED NULL,
  type              ENUM('deposit','release','retention_hold','retention_release','refund','platform_fee','adjustment') NOT NULL,
  direction         ENUM('credit','debit') NOT NULL COMMENT 'credit = dana masuk escrow, debit = dana keluar',
  amount            DECIMAL(15,2)   NOT NULL,
  balance_after     DECIMAL(15,2)   NOT NULL COMMENT 'Saldo escrow kontrak setelah transaksi',
  description       VARCHAR(255)    NULL,
  created_by        BIGINT UNSIGNED NULL COMMENT 'NULL = sistem (webhook/scheduler)',
  created_at        TIMESTAMP       NULL,
  PRIMARY KEY (id),
  UNIQUE KEY escrow_transactions_code_unique (transaction_code),
  UNIQUE KEY escrow_tx_invoice_type_unique (invoice_id, type),
  UNIQUE KEY escrow_tx_disbursement_type_unique (disbursement_id, type),
  KEY escrow_transactions_contract_idx (contract_id, created_at),
  KEY escrow_transactions_type_idx (type),
  FOREIGN KEY (contract_id)     REFERENCES contracts(id),
  FOREIGN KEY (milestone_id)    REFERENCES milestones(id),
  FOREIGN KEY (invoice_id)      REFERENCES invoices(id),
  FOREIGN KEY (payment_id)      REFERENCES payments(id),
  FOREIGN KEY (disbursement_id) REFERENCES disbursements(id),
  FOREIGN KEY (retention_id)    REFERENCES retentions(id),
  FOREIGN KEY (dispute_id)      REFERENCES disputes(id),
  FOREIGN KEY (created_by)      REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT chk_escrow_amount CHECK (amount > 0 AND balance_after >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- F. PENDUKUNG: PROJECT VAULT, CHAT, NOTIFIKASI, BROADCAST, AUDIT
-- =====================================================================

-- Project Vault: seluruh dokumen proyek (polimorfik ke entitas sumber)
CREATE TABLE documents (
  id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_id         BIGINT UNSIGNED NULL,
  documentable_type  VARCHAR(100)    NOT NULL COMMENT 'App\\Models\\Bid, Contract, Invoice, ProgressReport, Addendum, Handover, ...',
  documentable_id    BIGINT UNSIGNED NOT NULL,
  category           ENUM('floor_plan','site_photo','reference','rab','quotation','spk','invoice','receipt','progress_photo','addendum','bast','dispute_evidence','other') NOT NULL,
  title              VARCHAR(191)    NOT NULL,
  disk               VARCHAR(30)     NOT NULL DEFAULT 'local',
  path               VARCHAR(255)    NOT NULL,
  original_name      VARCHAR(255)    NULL,
  mime_type          VARCHAR(100)    NULL,
  size_bytes         BIGINT UNSIGNED NULL,
  checksum_sha256    CHAR(64)        NULL,
  version            SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  is_final           TINYINT(1)      NOT NULL DEFAULT 0 COMMENT 'mis. RAB Final / SPK yang telah ditandatangani',
  is_system_generated TINYINT(1)     NOT NULL DEFAULT 0 COMMENT '1 = hasil DomPDF',
  visibility         ENUM('private','project_members','public') NOT NULL DEFAULT 'project_members',
  uploaded_by        BIGINT UNSIGNED NULL,
  created_at         TIMESTAMP       NULL,
  updated_at         TIMESTAMP       NULL,
  deleted_at         TIMESTAMP       NULL,
  PRIMARY KEY (id),
  KEY documents_project_category_idx (project_id, category),
  KEY documents_documentable_idx (documentable_type, documentable_id),
  FOREIGN KEY (project_id)  REFERENCES projects(id) ON DELETE CASCADE,
  FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Chat internal per proyek
CREATE TABLE project_messages (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_id   BIGINT UNSIGNED NOT NULL,
  sender_id    BIGINT UNSIGNED NOT NULL,
  body         TEXT            NULL,
  document_id  BIGINT UNSIGNED NULL COMMENT 'Lampiran opsional',
  read_at      TIMESTAMP       NULL,
  created_at   TIMESTAMP       NULL,
  updated_at   TIMESTAMP       NULL,
  PRIMARY KEY (id),
  KEY project_messages_project_created_idx (project_id, created_at),
  KEY project_messages_unread_idx (project_id, read_at),
  FOREIGN KEY (project_id)  REFERENCES projects(id) ON DELETE CASCADE,
  FOREIGN KEY (sender_id)   REFERENCES users(id),
  FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE dispute_messages (
  id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  dispute_id        BIGINT UNSIGNED NOT NULL,
  user_id           BIGINT UNSIGNED NOT NULL,
  message           TEXT            NOT NULL,
  document_id       BIGINT UNSIGNED NULL,
  is_internal_note  TINYINT(1)      NOT NULL DEFAULT 0 COMMENT 'Catatan internal admin (tidak terlihat pihak lain)',
  created_at        TIMESTAMP       NULL,
  updated_at        TIMESTAMP       NULL,
  PRIMARY KEY (id),
  KEY dispute_messages_dispute_idx (dispute_id, created_at),
  FOREIGN KEY (dispute_id)  REFERENCES disputes(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id)     REFERENCES users(id),
  FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Notifikasi in-app (struktur standar Laravel Database Notification)
CREATE TABLE notifications (
  id               CHAR(36)        NOT NULL,
  type             VARCHAR(255)    NOT NULL,
  notifiable_type  VARCHAR(255)    NOT NULL,
  notifiable_id    BIGINT UNSIGNED NOT NULL,
  data             TEXT            NOT NULL,
  read_at          TIMESTAMP       NULL,
  created_at       TIMESTAMP       NULL,
  updated_at       TIMESTAMP       NULL,
  PRIMARY KEY (id),
  KEY notifications_notifiable_idx (notifiable_type, notifiable_id, read_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Email blast tender baru ke kontraktor terverifikasi sesuai spesialisasi/wilayah
CREATE TABLE tender_broadcasts (
  id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tender_id         BIGINT UNSIGNED NOT NULL,
  channel           ENUM('email','whatsapp') NOT NULL DEFAULT 'email',
  target_criteria   JSON            NULL COMMENT '{"specialization_id":1,"regency_ids":["3273"]}',
  total_recipients  INT UNSIGNED    NOT NULL DEFAULT 0,
  sent_count        INT UNSIGNED    NOT NULL DEFAULT 0,
  failed_count      INT UNSIGNED    NOT NULL DEFAULT 0,
  status            ENUM('queued','processing','completed','failed') NOT NULL DEFAULT 'queued',
  job_batch_id      VARCHAR(255)    NULL COMMENT 'ID Laravel Bus::batch()',
  started_at        TIMESTAMP       NULL,
  finished_at       TIMESTAMP       NULL,
  created_at        TIMESTAMP       NULL,
  updated_at        TIMESTAMP       NULL,
  PRIMARY KEY (id),
  KEY tender_broadcasts_tender_idx (tender_id),
  FOREIGN KEY (tender_id) REFERENCES tenders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Log pengiriman kanal eksternal (Brevo/Resend email, Fonnte WhatsApp)
CREATE TABLE notification_logs (
  id                   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id              BIGINT UNSIGNED NULL,
  tender_broadcast_id  BIGINT UNSIGNED NULL,
  channel              ENUM('email','whatsapp') NOT NULL,
  provider             ENUM('brevo','resend','fonnte','log') NOT NULL,
  event                VARCHAR(100)    NOT NULL COMMENT 'tender.published, tender.awarded, progress.approved, invoice.due_reminder, ...',
  recipient            VARCHAR(191)    NOT NULL COMMENT 'Email atau nomor WA',
  subject              VARCHAR(255)    NULL,
  payload              JSON            NULL,
  status               ENUM('queued','sent','delivered','failed') NOT NULL DEFAULT 'queued',
  attempts             TINYINT UNSIGNED NOT NULL DEFAULT 0,
  provider_message_id  VARCHAR(191)    NULL,
  error_message        TEXT            NULL,
  related_type         VARCHAR(100)    NULL,
  related_id           BIGINT UNSIGNED NULL,
  sent_at              TIMESTAMP       NULL,
  created_at           TIMESTAMP       NULL,
  updated_at           TIMESTAMP       NULL,
  PRIMARY KEY (id),
  KEY notification_logs_status_channel_idx (status, channel),
  KEY notification_logs_event_idx (event),
  KEY notification_logs_related_idx (related_type, related_id),
  KEY notification_logs_user_idx (user_id),
  FOREIGN KEY (user_id)             REFERENCES users(id) ON DELETE SET NULL,
  FOREIGN KEY (tender_broadcast_id) REFERENCES tender_broadcasts(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Audit trail seluruh aksi penting & transisi status
CREATE TABLE audit_logs (
  id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id         BIGINT UNSIGNED NULL COMMENT 'NULL = sistem',
  user_role       VARCHAR(20)     NULL,
  event           VARCHAR(100)    NOT NULL COMMENT 'mis. milestone.approved, contract.signed, disbursement.completed',
  auditable_type  VARCHAR(100)    NOT NULL,
  auditable_id    BIGINT UNSIGNED NOT NULL,
  old_values      JSON            NULL,
  new_values      JSON            NULL,
  description     VARCHAR(255)    NULL,
  ip_address      VARCHAR(45)     NULL,
  user_agent      VARCHAR(255)    NULL,
  created_at      TIMESTAMP       NULL,
  PRIMARY KEY (id),
  KEY audit_logs_auditable_idx (auditable_type, auditable_id),
  KEY audit_logs_user_idx (user_id, created_at),
  KEY audit_logs_event_idx (event),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- G. TABEL BAWAAN FRAMEWORK LARAVEL (session, cache, queue)
-- =====================================================================

CREATE TABLE password_reset_tokens (
  email       VARCHAR(191) NOT NULL,
  token       VARCHAR(255) NOT NULL,
  created_at  TIMESTAMP    NULL,
  PRIMARY KEY (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE sessions (
  id             VARCHAR(255)    NOT NULL,
  user_id        BIGINT UNSIGNED NULL,
  ip_address     VARCHAR(45)     NULL,
  user_agent     TEXT            NULL,
  payload        LONGTEXT        NOT NULL,
  last_activity  INT             NOT NULL,
  PRIMARY KEY (id),
  KEY sessions_user_id_index (user_id),
  KEY sessions_last_activity_index (last_activity)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE cache (
  `key`       VARCHAR(255) NOT NULL,
  value       MEDIUMTEXT   NOT NULL,
  expiration  INT          NOT NULL,
  PRIMARY KEY (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE cache_locks (
  `key`       VARCHAR(255) NOT NULL,
  owner       VARCHAR(255) NOT NULL,
  expiration  INT          NOT NULL,
  PRIMARY KEY (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE jobs (
  id            BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
  queue         VARCHAR(255)     NOT NULL,
  payload       LONGTEXT         NOT NULL,
  attempts      TINYINT UNSIGNED NOT NULL,
  reserved_at   INT UNSIGNED     NULL,
  available_at  INT UNSIGNED     NOT NULL,
  created_at    INT UNSIGNED     NOT NULL,
  PRIMARY KEY (id),
  KEY jobs_queue_index (queue)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE job_batches (
  id              VARCHAR(255) NOT NULL,
  name            VARCHAR(255) NOT NULL,
  total_jobs      INT          NOT NULL,
  pending_jobs    INT          NOT NULL,
  failed_jobs     INT          NOT NULL,
  failed_job_ids  LONGTEXT     NOT NULL,
  options         MEDIUMTEXT   NULL,
  cancelled_at    INT          NULL,
  created_at      INT          NOT NULL,
  finished_at     INT          NULL,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE failed_jobs (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  uuid        VARCHAR(255)    NOT NULL,
  connection  TEXT            NOT NULL,
  queue       TEXT            NOT NULL,
  payload     LONGTEXT        NOT NULL,
  exception   LONGTEXT        NOT NULL,
  failed_at   TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY failed_jobs_uuid_unique (uuid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Laravel Sanctum Bearer Token untuk REST API v1
CREATE TABLE personal_access_tokens (
  id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tokenable_type  VARCHAR(255)    NOT NULL,
  tokenable_id    BIGINT UNSIGNED NOT NULL,
  name            TEXT            NOT NULL,
  token           VARCHAR(64)     NOT NULL,
  abilities       TEXT            NULL,
  last_used_at    TIMESTAMP       NULL,
  expires_at      TIMESTAMP       NULL,
  created_at      TIMESTAMP       NULL,
  updated_at      TIMESTAMP       NULL,
  PRIMARY KEY (id),
  UNIQUE KEY personal_access_tokens_token_unique (token),
  KEY personal_access_tokens_tokenable_type_tokenable_id_index (tokenable_type, tokenable_id),
  KEY personal_access_tokens_expires_at_index (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- =====================================================================
-- Data acuan awal (contoh) — seeder lengkap dibuat pada Fase 2
-- =====================================================================
INSERT INTO payment_schemes (id, name, description, retention_percent, retention_days, is_default, is_active, created_at, updated_at) VALUES
 (1, 'Standar 3 Termin', 'DP 30% saat SPK aktif, 40% saat progres 50%, 30% saat serah terima 100% (retensi 5% ditahan 30 hari)', 5.00, 30, 1, 1, NOW(), NOW()),
 (2, 'Renovasi 2 Termin', 'DP 50% saat SPK aktif, 50% saat serah terima 100% (retensi 5% ditahan 30 hari)', 5.00, 30, 0, 1, NOW(), NOW());

INSERT INTO payment_scheme_items (payment_scheme_id, sequence, name, type, percentage, progress_target_percent) VALUES
 (1, 1, 'Termin 1 - Uang Muka (DP)',      'down_payment', 30.00,   0.00),
 (1, 2, 'Termin 2 - Progres Fisik 50%',   'progress',     40.00,  50.00),
 (1, 3, 'Termin 3 - Serah Terima 100%',   'handover',     30.00, 100.00),
 (2, 1, 'Termin 1 - Uang Muka (DP)',      'down_payment', 50.00,   0.00),
 (2, 2, 'Termin 2 - Serah Terima 100%',   'handover',     50.00, 100.00);

INSERT INTO settings (`key`, value, type, description, created_at, updated_at) VALUES
 ('retention_percent',     '5',  'decimal', 'Persentase dana retensi default',               NOW(), NOW()),
 ('retention_days',        '30', 'integer', 'Lama masa pemeliharaan (hari)',                 NOW(), NOW()),
 ('invoice_due_days',      '7',  'integer', 'Jatuh tempo invoice termin sejak diterbitkan',  NOW(), NOW()),
 ('reminder_days_before',  '3',  'integer', 'Pengingat jatuh tempo (H-x) via email & WA',    NOW(), NOW()),
 ('platform_fee_percent',  '0',  'decimal', 'Biaya layanan platform dari nilai pencairan',   NOW(), NOW()),
 ('booking_response_hours','72', 'integer', 'Batas respons kontraktor atas Direct Booking',  NOW(), NOW());
