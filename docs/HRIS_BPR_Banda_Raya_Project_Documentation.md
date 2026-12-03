# HRIS BPR Banda Raya – Project Documentation (v2.0)

**Date:** Dec 03, 2026 · **Author / Technical Lead:** Yazid Alrafi (@Zalraf)  
**Client:** PT Bank Perekonomian Rakyat (BPR) Banda Raya  

---

## 1. Document Overview

Dokumen ini adalah catatan hidup (*living specification*) resmi sistem **Lara-HRIS PT BPR Banda Raya** yang merangkum analisis kebutuhan, perancangan sistem, arsitektur basis data, keamanan, hingga panduan penggunaan untuk keperluan manajemen bank dan penyusunan **Skripsi / Tugas Akhir**.

### Document Control

| Item | Value |
| :--- | :--- |
| **Project name** | Lara-HRIS — Core HRIS & Employee Self-Service (ESS) PT BPR Banda Raya |
| **Client** | PT BPR Banda Raya (Jl. Duyung, Komp. Marina Centre No. 8–9, Batam) |
| **Author / Technical Lead** | Yazid Alrafi |
| **Version** | 2.0 (Production LAN Release & Skripsi Final Documentation) |
| **Last Updated** | 2026-12-03 |

### Change Log

| Date | Version | Change | By |
| :--- | :--- | :--- | :--- |
| **2026-10-12** | 1.0 | Rilis dokumentasi awal (Dual-panel, cuti kuota, presensi, SP, mutasi, IMAP). | Yazid Alrafi |
| **2026-11-28** | 1.5 | Migrasi desain **Clean Bento SaaS**, server **Caddy + PHP-CGI**, cache latar belakang 10 menit (`hris-cache`), fitur **Restore Backup ZIP**, dan ekspor native `.xlsx` (`BprExcelExport`). | Yazid Alrafi |
| **2026-11-28** | 1.8 | **Perombakan Masif:** Penghapusan modul *Reimbursement*, penghapusan pemblokiran kuota cuti & geofencing GPS, perombakan alur cuti menjadi **Bagian/Divisi → TTD Leader Divisi → TTD Direksi → ACC**, serta perubahan Payroll ke **Import Excel HR**. | Yazid Alrafi |
| **2026-11-30** | 1.9 | **Slip Gaji Resmi PT. BPR BANDARAYA** dengan kategori dinamis (`Repeater` + Switch ON/OFF), cetak setengah A4 tanpa URL header/footer, klasifikasi warna/kategori Jenis Cuti, custom themed dropdown, dan penambahan role **`it_maintenance`** (*Least Privilege*). | Yazid Alrafi |
| **2026-12-03** | 2.0 | Pembaruan dependensi keamanan (`Laravel 12.75.0`, `Filament 5.12.4`, `Symfony 7.4.25`) dan sinkronisasi penuh seluruh dokumentasi `.md`. | Yazid Alrafi |

---

## 2. Analisis Kebutuhan & Perbandingan Sebelum vs Sesudah

### 2.1 Masalah Operasional Sebelum Sistem
1. **Pengajuan Cuti Manual:** Menggunakan form kertas dan WhatsApp, rawan terselip, dan sulit melacak posisi tanda tangan (apakah masih di Leader Divisi atau sudah di Direksi).
2. **Distribusi Slip Gaji Manual:** HR sudah menghitung gaji di Excel dengan formula kompleks internal bank, namun pendistribusian slip ke masing-masing pegawai di kantor pusat & cabang masih manual.
3. **Pemisahan Hak Akses IT:** Akun admin tunggal berisiko menimbulkan kebocoran data gaji dan SDM saat dilakukan pemeliharaan teknis rutin.
4. **Performa & Akses LAN:** `php artisan serve` bawaan bersifat single-thread dan lambat jika diakses bersamaan oleh banyak pegawai di jaringan lokal.

### 2.2 Peran Pengguna (8 Role RBAC)

| Role | Deskripsi & Tanggung Jawab |
| :--- | :--- |
| `super_admin` | Admin utama (*break-glass*) untuk pemulihan darurat, **Backup & Restore Database ZIP**, serta otorisasi penuh. |
| `it_maintenance` | IT Pemeliharaan sistem (`it.ops@bprbandaraya.com`): manajemen akun (kecuali `super_admin`), log sistem, audit login, cabang, dan perangkat fingerprint. **Diblokir 403** dari seluruh data HR, Gaji, Cuti, SP, dan Backup. |
| `hr_admin` | Bagian SDM/HRD: pengelolaan data pegawai, jenis cuti, presensi, dispensasi, input/import & distribusi slip gaji, mutasi karir, SP, dan rekrutmen. |
| `division_leader` | Pimpinan divisi/bagian (`operasional`, `kredit_support`, `bisnis`, `cabang`) untuk memberikan **TTD Leader Divisi** atau menolak pengajuan cuti. |
| `branch_manager` | Pemimpin Cabang (*scoped* cabang) untuk monitoring staf cabang dan persetujuan tahap 1 cabang. |
| `direksi` | Dewan Direksi untuk tinjauan eksekutif (*read-only*) dan **TTD Direksi / ACC Final** pengajuan cuti. |
| `compliance` | Petugas Kepatuhan untuk mengelola katalog regulasi/SOP dan pengumuman internal. |
| `employee` | Pegawai aktif mengakses Portal ESS (`/portal`) untuk absen, ajukan cuti/lembur, dan cetak slip gaji pribadi. |

---

## 3. Arsitektur & Alur Sistem

### 3.1 Alur Persetujuan Cuti Baru (Flowchart)

```mermaid
flowchart TD
    Start([Karyawan Mengajukan Cuti]) --> Div{Deteksi Bagian / Divisi}
    Div -->|OPS01 / FIN01 / HRGA01| D1[Div. Operasional]
    Div -->|Admin Kredit / Legal| D2[Div. Kredit Support]
    Div -->|Bisnis / AO / Marketing| D3[Manager Bisnis]
    Div -->|Kantor Cabang| D4[Bagian Cabang]
    D1 & D2 & D3 & D4 --> Action{Keputusan Leader Divisi}
    Action -->|Tolak + Alasan| Reject([Status: Rejected])
    Action -->|TTD Leader Divisi| Leader[Status: Approved_Leader]
    Leader --> Dir{Keputusan Direksi}
    Dir -->|Tolak + Alasan| Reject
    Dir -->|TTD Direksi / ACC| ACC([Status: Approved_Direksi - Kembali ke Karyawan])
```

### 3.2 Alur Penggajian (Excel HR → Distribusi Slip Gaji)

```mermaid
flowchart LR
    HR[Ibu HR Hitung Gaji di Excel] --> Choice{Metode Input ke HRIS}
    Choice -->|Massal| Excel[Import Template .xlsx 17 Komponen]
    Choice -->|Satuan| Form[Form Dinamis Repeater + Switch ON/OFF]
    Excel --> Save[(Simpan ke Tabel payrolls)]
    Form --> Save
    Save --> Draft[Status: Draft]
    Draft -->|Rilis Massal / Satuan| Paid[Status: Paid]
    Paid --> Portal[Tampil di Portal Pegawai & Cetak PDF Setengah A4]
```

### 3.3 Arsitektur Server LAN & Background Cache

```mermaid
graph LR
    LAN[Browser Pegawai via IP LAN / localhost:8000] --> Caddy[Caddy Web Server :8000]
    Caddy -->|Static Assets + zstd/gzip| Static[CSS / JS / Images]
    Caddy -->|FastCGI :9000| CGI[PHP-CGI 4 Workers]
    CGI --> App[Laravel 12 + Filament 5 + SQLite WAL]
    App -->|Baca Metrik Cepat| Cache[(storage/app/hris-cache/dashboard_metrics.json)]
    Sched[schedule:work Tiap 10 Menit] -->|hris:warm-cache| Cache
    App -->|Event saved/deleted| Invalidate[Auto-Invalidate Cache]
```

---

## 4. Desain Basis Data (SQLite WAL — 32 Tabel)

Tabel inti aplikasi dalam arsitektur database SQLite (`PRAGMA journal_mode = WAL`):
- **Identitas & Struktur:** `users` (termasuk `role`, `division_scope`, `branch_id`), `employees` (biodata lengkap, NIP, NIK, BPJS, PTKP, rekening), `branches`, `departments`, `positions`.
- **Kehadiran & Cuti:** `attendances`, `attendance_dispensations`, `fingerprint_devices`, `leave_types` (`category`, `badge_color`, `deducts_annual_quota`), `leave_requests` (`division_category`, `approved_leader_by`, `leader_signed_at`, `leader_signature_name`, `direksi_signed_at`, `direksi_signature_name`, `acc_at`), `employee_leave_balances`, `overtimes`.
- **Penggajian & Lifecycle:** `payrolls` (`earnings_items` JSON, `deduction_items` JSON, `bank_account_display`, `ptkp_status_used`, `net_salary`, `status`), `career_movements`, `warning_letters`, `job_applicants`, `employee_families`, `employee_trainings`, `employee_performance_appraisals`.
- **Komunikasi, Keamanan & Sistem:** `announcements`, `compliance_policies`, `login_logs`, `notifications`, `sessions`, `cache`, `jobs`, `migrations`.

---

## 5. Keamanan, Error Handling & Pengujian

- **Kode Error Terstruktur (`App\Support\HrisErrorCode`):** `DB001`–`DB005`, `AUTH001`–`AUTH005`, `SEC001`, `VAL001`, `HR001`–`HR004`, `SYS403`–`SYS500`.
- **Anti-Kebocoran & Keamanan:** Honeypot login (`website_hp`), rate limiter 5x/menit, blokir login pegawai `Resigned`/`Terminated`, penyamaran path server (`••••••••`), `SecurityHeaders` (`X-Frame-Options: SAMEORIGIN`, `nosniff`, `CORP: same-origin`), serta isolasi role `it_maintenance`.
- **Verifikasi Pengujian:** Rangkaian test fitur inti (`ItMaintenanceAccessTest`, `PayrollExcelAndDivisionLeaveTest`, `FilamentTabsAndOriginTest`, `BackupTest`, `AuthenticationTest`, `AttendanceGroupingTest`, `AttendanceBranchIsolationTest`, `CompliancePolicyTest`, `AnnouncementTest`) lulus **30 passed (190 assertions)**, dan `composer audit` bersih tanpa kerentanan (*No security vulnerability advisories found*).
