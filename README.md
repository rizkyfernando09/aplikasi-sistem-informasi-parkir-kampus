# Sistem Informasi Parkir Kampus UBP Karawang

Aplikasi berbasis web untuk membantu pengelolaan parkir di lingkungan **Universitas Buana Perjuangan Karawang (UBP)**. Sistem ini digunakan untuk mencatat kendaraan masuk dan keluar, mengelola data kendaraan dan pengguna, memantau area parkir, serta melihat riwayat dan laporan aktivitas parkir.


## Website Live (Hosting)

Aplikasi dapat diakses secara online melalui tautan berikut:

**[Buka Sistem Informasi Parkir Kampus UBP Karawang](https://parkirkampusubp.my.id/login.php?next=index.php)**

Gunakan akun dummy pada bagian [Akun Dummy untuk Pengujian](#akun-dummy-untuk-pengujian) untuk mencoba aplikasi sesuai hak akses masing-masing role.

## Fitur Utama

- **Dashboard parkir** untuk melihat ringkasan aktivitas kendaraan.
- **Pencatatan kendaraan masuk dan keluar** oleh admin atau petugas.
- **Pemindaian QR Code** untuk membantu proses validasi sesi parkir.
- **QR Pass kendaraan** bagi mahasiswa dan dosen.
- **Manajemen data pengguna** berdasarkan peran.
- **Manajemen data kendaraan**, termasuk informasi dan dokumen STNK.
- **Persetujuan kendaraan** yang didaftarkan pengguna.
- **Pengelolaan area parkir** dan kapasitasnya.
- **Riwayat dan laporan parkir**.
- **Log aktivitas** untuk membantu pemantauan aktivitas sistem.

## Teknologi

- PHP
- MySQL / MariaDB
- HTML, CSS, dan JavaScript
- Bootstrap tidak diwajibkan; tampilan menggunakan stylesheet aplikasi.
- Library QR Code yang tersedia pada folder `pages/vendor/`

## Struktur Proyek

```text
aplikasi_sistem_informasi_parkir_kampus/
├── classes/                 # Class dan logika domain aplikasi
├── pages/                   # CSS, JavaScript, logo, dan library QR
│   └── vendor/
├── uploads/
│   └── stnk/                # Berkas STNK yang diunggah
├── Doc/                     # Dokumentasi, diagram, dan laporan
├── config.php               # Konfigurasi dan koneksi aplikasi
├── database.sql             # Struktur database utama
├── login.php                # Halaman login
├── register.php             # Pendaftaran pengguna
├── index.php                # Dashboard dan pencatatan parkir
├── scan_qr.php              # Halaman pemindaian QR
├── member.php               # Halaman pengguna mahasiswa/dosen
├── users.php                # Manajemen pengguna
├── vehicles.php             # (Jika tersedia pada versi pengembangan)
├── reports.php              # Laporan parkir
└── .env.example             # Contoh konfigurasi lingkungan
```

> Catatan: daftar di atas menggambarkan direktori dan file utama. Beberapa halaman lain seperti `approvals.php`, `areas.php`, `settings.php`, dan `activity_logs.php` juga tersedia di proyek.

## Persyaratan

- PHP 8.0 atau lebih baru (disarankan menggunakan versi PHP yang masih didukung).
- MySQL atau MariaDB.
- Apache atau web server yang mendukung PHP.
- Browser modern.
- Ekstensi PHP `PDO` dan driver `pdo_mysql`.

## Instalasi

### 1. Siapkan proyek

Unduh atau clone repository, kemudian letakkan folder proyek di direktori web server. Jika menggunakan XAMPP, letakkan di:

```text
C:\xampp\htdocs\aplikasi_sistem_informasi_parkir_kampus
```

### 2. Buat database

1. Jalankan Apache dan MySQL melalui XAMPP.
2. Buka phpMyAdmin di `http://localhost/phpmyadmin`.
3. Pilih menu **Import**.
4. Import file `database.sql` dari folder proyek.
5. Pastikan database `parkir_kampus` berhasil dibuat.

File SQL membuat database dan tabel utama berikut:

- `roles`
- `users`
- `vehicles`
- `parking_areas`
- `parking_records`
- `qr_codes`
- `activity_logs`
- `settings`

### 3. Atur koneksi database

Salin file `.env.example` menjadi `.env`, lalu sesuaikan konfigurasi dengan MySQL lokal:

```env
APP_ENV=local
APP_TIMEZONE=Asia/Jakarta
APP_SECURE_COOKIE=0

DB_HOST=localhost
DB_PORT=3306
DB_NAME=parkir_kampus
DB_USER=root
DB_PASS=
```

Sesuaikan `DB_USER` dan `DB_PASS` dengan konfigurasi MySQL milik masing-masing. Jika MySQL menggunakan password, isi `DB_PASS` dengan password tersebut.

### 4. Jalankan aplikasi

Pastikan Apache dan MySQL aktif, kemudian buka:

```text
http://localhost/aplikasi_sistem_informasi_parkir_kampus/
```

Jika halaman belum langsung menampilkan login, buka:

```text
http://localhost/aplikasi_sistem_informasi_parkir_kampus/login.php
```

## Akun Dummy untuk Pengujian

Akun berikut disediakan sebagai **akun uji/demo** untuk mencoba hak akses setiap peran.

| No. | Role | Username | Email | Password |
|---:|---|---|---|---|
| 1 | Admin | `admin1` | `admin.parkir@ubpkarawang.ac.id` | `UBPparkir2026!` |
| 2 | Petugas | `petugas1` | `petugas.parkir@ubpkarawang.ac.id` | `UBPpetugas2026!` |
| 3 | Dosen | `dosen1` | `dosen.parkir@ubpkarawang.ac.id` | `UBPdosen2026!` |
| 4 | Mahasiswa | `if25.suryabuana@mhs.ubpkarawang.ac.id` | `if25.suryabuana@mhs.ubpkarawang.ac.id` | `UBPmahasiswa2026!` |

**Catatan login:**
- Login menggunakan **username atau email** dan kata sandi.
- Untuk akun mahasiswa pada daftar ini, username menggunakan alamat email kampus.
- Akun harus sudah tersedia dan aktif di tabel `users` pada database. File `database.sql` menyiapkan struktur tabel dan peran, tetapi tidak otomatis memasukkan keempat akun dummy di atas.
- Jika akun belum ada, buat akun melalui fitur pendaftaran atau masukkan data akun melalui mekanisme administrasi aplikasi. Password harus disimpan dalam bentuk hash yang sesuai dengan `password_hash()` PHP, bukan teks biasa.

## Hak Akses Berdasarkan Role

| Role | Hak akses utama |
|---|---|
| **Admin** | Mengelola data pengguna, pengaturan, data parkir, area parkir, persetujuan, laporan, dan aktivitas sistem. |
| **Petugas** | Mencatat kendaraan masuk/keluar dan melakukan pemindaian QR sesuai hak akses petugas. |
| **Dosen** | Mengelola informasi kendaraan pribadi dan menggunakan QR Pass untuk akses parkir. |
| **Mahasiswa** | Mengelola informasi kendaraan pribadi dan menggunakan QR Pass untuk akses parkir. |

Hak akses aktual mengikuti pemeriksaan role yang diterapkan di dalam aplikasi.

## Keamanan

- Jangan menggunakan akun dummy untuk lingkungan produksi.
- Jangan menyimpan password dalam bentuk teks biasa di database.
- Jangan mengunggah file `.env` ke repository publik.
- Ganti seluruh password demo sebelum aplikasi digunakan secara nyata.
- Batasi akses repository dan database sesuai kebutuhan.
- Pastikan folder upload dan konfigurasi server diamankan sebelum deployment.

> **Peringatan:** kredensial pada bagian akun dummy ditampilkan untuk kebutuhan demonstrasi. Jika repository GitHub bersifat publik, siapa pun dapat melihat dan mencoba kredensial tersebut. Gunakan hanya data uji, jangan gunakan password yang sama dengan akun pribadi atau akun produksi, dan hapus/ganti kredensial demo sebelum aplikasi dipublikasikan untuk penggunaan nyata.

## Dokumentasi

Dokumentasi pendukung, diagram, laporan, dan naskah presentasi tersedia di dalam folder `Doc/`.

## Pengembang

Proyek ini dibuat untuk kebutuhan pembelajaran dan pengembangan **Sistem Informasi Parkir Kampus Universitas Buana Perjuangan Karawang**.
