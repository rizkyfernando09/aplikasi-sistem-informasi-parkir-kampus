# MyTender — Spesifikasi Arsitektur Frontend & UI/UX Design System

Dokumen teknis pendamping repositori untuk modul antarmuka pengguna **MyTender** (*Sistem Informasi E-Tender dan Pemesanan Jasa Kontraktor Bangunan dengan Mekanisme Pembayaran Bertahap Berbasis Web*).

## 1. Stack Frontend Terpilih
- **Framework View:** Laravel 13 Blade Components (`resources/views/components/{ui,domain}`)
- **CSS Engine:** Tailwind CSS v4 (`@tailwindcss/vite`) dengan `@theme` tokens biru dongker (*Architectural Navy*) serta dukungan penuh **Clean-Light Mode & Dark Mode** (`.dark`)
- **Interaktivitas Klien:** Alpine.js v3 (`resources/js/modules/*`)
- **Peta & Wilayah:** Leaflet.js + OpenStreetMap (`latitude` & `longitude` proyek) + endpoint cache API Wilayah Indonesia (Emsifa)
- **Payment Popup:** Midtrans `snap.js` Sandbox (`window.snap.pay`)
- **Dokumen Resmi:** DomPDF A4 ber-kop resmi MyTender (`spk.blade.php`, `receipt.blade.php`, `bast.blade.php`)

## 2. Token Warna Utama (`@theme`)
- **Navy Brand:** `navy-950` (`#061224`), `navy-900` (`#0B1F3A`), `navy-800` (`#123159`), `navy-700` (`#1B4579`), `navy-500` (`#3B76BE`), `navy-50` (`#F2F6FC`)
- **Accent Konstruksi:** `amber-500` (`#F59E0B`)
- **Status Dana Termin (Escrow Tracker):**
  - `locked` -> Slate (`#64748B`) — *Terkunci*
  - `awaiting_payment` -> Amber (`#D97706`) — *Menunggu Pembayaran*
  - `funded` / `under_review` / `approved` -> Navy (`#1B4579` / `#3B76BE`) — *Dana Ditahan Sistem (Escrow)*
  - `disbursed` -> Emerald (`#059669`) — *Dicairkan ke Kontraktor*
  - `disputed` / `overdue` / `cancelled` -> Rose (`#E11D48`) — *Sengketa / Dibatalkan*

## 3. Modul Halaman per Role
1. **Publik:** Landing Page, Kalkulator Estimasi Biaya (`m2`, lantai, kelas material), Bursa Open Tender + Peta Sebaran, Detail Tender + Aanwijzing Online, Katalog & Profil Kontraktor Terverifikasi.
2. **Klien:** Dashboard Proyek & Escrow, Wizard Buat Proyek/Tender (Leaflet + Wilayah Emsifa), Matriks Komparasi Bidding & RAB Side-by-Side, Direct Booking & Site Visit Scheduler, Pembayaran Tagihan Midtrans.
3. **Kontraktor:** Dashboard Vendor, Upload & Pantau Verifikasi Legalitas (NIB, SIUJK, SBU, K3), Kelola Portofolio & Katalog Jasa, Form Submit Penawaran & RAB, Kelola Survei Direct Booking, Pantau Pencairan Termin & Retensi.
4. **Admin:** Dashboard Operasional, Split-Screen Verifikasi Legalitas Kontraktor, Meja Pencairan Escrow & Retensi, Pusat Resolusi Sengketa 3 Pihak, Master Tarif Kalkulator & Skema Termin, Monitor Log Email Blast / WA Fonnte / Webhook Midtrans / Audit Trail.
5. **Unified Project Room (`/projects/{code}`):** 6 Tab terpadu — (1) Milestone Gate Stepper & SPK, (2) Log Progres Lapangan, (3) Invoice Midtrans & Buku Kas Escrow, (4) Addendum Dua Arah, (5) Project Vault, (6) Chat Proyek & Tiket Sengketa.
