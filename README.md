<div align="center">
  <img src="public/images/logo-horizontal-clean.png" alt="PT BPR Banda Raya" width="440">
  <br><br>
  <h1>Lara-HRIS — Core HRIS &amp; Employee Self-Service (ESS)</h1>
  <p><strong>Sistem Informasi Manajemen Sumber Daya Manusia Terpadu PT Bank Perekonomian Rakyat Banda Raya</strong></p>

  [![Laravel 12](https://img.shields.io/badge/Laravel-12.75-FF2D20?style=for-the-badge&logo=laravel&logoColor=white)](https://laravel.com)
  [![Filament v5](https://img.shields.io/badge/Filament-v5.12-FDAE4B?style=for-the-badge&logo=filament&logoColor=black)](https://filamentphp.com)
  [![PHP 8.3](https://img.shields.io/badge/PHP-8.3+-777BB4?style=for-the-badge&logo=php&logoColor=white)](https://php.net)
  [![Design](https://img.shields.io/badge/UI-Clean_Bento_SaaS-0E6838?style=for-the-badge)](public/css/bento-theme.css)
  [![Server](https://img.shields.io/badge/Server-Caddy_+_PHP--CGI-00ADD8?style=for-the-badge)](Caddyfile)
</div>

---

## 📌 Ringkasan Sistem

**Lara-HRIS** adalah platform *Human Resource Information System* (HRIS) internal **PT BPR Banda Raya** yang mengelola siklus hidup kepegawaian (*employee lifecycle*) dalam arsitektur **Dual-Panel**:

- **Backoffice HR, Pimpinan & IT (`/admin`):** Manajemen data induk pegawai, jaringan kantor cabang, persetujuan cuti berjenjang divisi → Direksi, lembur, distribusi slip gaji (*payroll* berbasis input Excel & komponen dinamis), mutasi karir, surat peringatan, rekrutmen IMAP, kebijakan kepatuhan, pencadangan ZIP (*backup/restore*), audit login, serta pemantauan log sistem IT.
- **Employee Self-Service Portal (`/portal`):** Presensi harian, riwayat kehadiran, pengajuan cuti (tanpa pemblokiran kuota), lembur, akses & cetak slip gaji pribadi (ukuran setengah A4 resmi PT. BPR BANDARAYA), katalog kebijakan kepatuhan, dan pembaruan profil mandiri.

Antarmuka mengadopsi sistem desain **Clean Bento SaaS** terpusat di [bento-theme.css](public/css/bento-theme.css) dengan dukungan penuh **Light Mode (Warm Sage-Mint)** & **Dark Mode**, serta seluruh dropdown Filament distandarisasi menggunakan *custom themed dropdown*.

---

## 🏛️ Arsitektur Dual-Panel & RBAC (8 Peran)

```mermaid
graph TD
    User([Pengguna]) --> Login[Login Terpadu /login]
    Login --> StatusCheck{Status Pegawai Aktif?}
    StatusCheck -->|Resigned / Terminated| Blocked[Ditolak AUTH002]
    StatusCheck -->|Aktif| RoleCheck{Pemeriksaan Peran}

    RoleCheck -->|super_admin| AdminFull[Panel /admin — Admin Utama & Backup/Restore]
    RoleCheck -->|it_maintenance| AdminIT[Panel /admin — IT Pemeliharaan Tanpa Data HR/Gaji/Backup]
    RoleCheck -->|hr_admin| AdminHR[Panel /admin — HR Officer, Payroll & Master Data]
    RoleCheck -->|division_leader| AdminDiv[Panel /admin — TTD Cuti Leader Divisi]
    RoleCheck -->|branch_manager| AdminBranch[Panel /admin — Scoped Cabang Penempatan]
    RoleCheck -->|direksi| AdminExec[Panel /admin — TTD/ACC Cuti Final & Read-Only Eksekutif]
    RoleCheck -->|compliance| AdminComp[Panel /admin — Kebijakan & Kepatuhan]
    RoleCheck -->|employee| PortalESS[Portal ESS /portal — Layanan Mandiri Pegawai]
```

| Peran (`role`) | Panel | Cakupan Akses Utama |
| :--- | :---: | :--- |
| **`super_admin`** | `/admin` | Akun utama (*break-glass*) dengan akses penuh seluruh modul, Backup & Restore ZIP (`/admin/backup-data`), serta manajemen seluruh akun. |
| **`it_maintenance`** | `/admin` | Khusus pemeliharaan teknis (*Least Privilege*): Manajemen Akun (kecuali `super_admin`), Log Sistem, Audit Log Login, Kantor Cabang, Mesin Fingerprint. **Diblokir 403** dari Payroll, Pegawai, Cuti, SP, dan Backup. |
| **`hr_admin`** | `/admin` | Tata kelola data pegawai, jenis cuti, absensi & dispensasi, import/input & distribusi slip gaji, mutasi karir, SP, rekrutmen IMAP, dan pusat impor Excel/CSV. |
| **`division_leader`** | `/admin` | Leader Divisi (`Div. Operasional`, `Div. Kredit Support`, `Manager Bisnis`, `Bagian Cabang`) untuk menandatangani (*TTD Leader*) atau menolak pengajuan cuti divisinya. |
| **`branch_manager`** | `/admin` | Pemimpin Cabang (*scoped* cabang penempatan) untuk monitoring staf cabang dan TTD tahap 1 cuti/lembur cabang. |
| **`direksi`** | `/admin` | Tinjauan eksekutif (*read-only*) data kepegawaian dan TTD/ACC final pengajuan cuti pegawai. |
| **`compliance`** | `/admin` | Pengelolaan katalog **Kebijakan & Kepatuhan (`/admin/compliance-policies`)** dan pengumuman internal. |
| **`employee`** | `/portal` | Presensi mandiri, pengajuan cuti/lembur, cetak slip gaji berstatus `Paid`/`Approved`, katalog kepatuhan, dan profil mandiri. |

---

## 🔄 Modul & Alur Kerja Utama

### 1. Pengajuan & Persetujuan Cuti Berjenjang Divisi → Direksi
- **Bebas Hambatan Kuota:** Form pengajuan cuti tidak memblokir durasi hari atau sisa kuota; sisa kuota hanya tampil sebagai catatan informasi.
- **Pembeda Jenis Cuti:** Master **Daftar Jenis Cuti** (`/admin/leave-types`) mendukung **Kategori** (`Cuti Reguler`, `Cuti Khusus`, `Cuti Ibadah`, `Cuti Sakit`, `Cuti Lainnya`), **Warna Label**, **Gender**, dan **Switch Potong Saldo**.

```mermaid
flowchart TD
    A([Karyawan Ajukan Cuti]) --> B{Bagian / Divisi}
    B --> B1[Div. Operasional]
    B --> B2[Div. Kredit Support]
    B --> B3[Manager Bisnis]
    B --> B4[Bagian Cabang]
    B1 & B2 & B3 & B4 --> C{Keputusan Leader}
    C -->|Tolak| D([Ditolak / Rejected])
    C -->|TTD Leader Divisi| E[Approved_Leader]
    E --> F[TTD Direksi / ACC]
    F --> G([Approved_Direksi - Kembali ke Karyawan])
```

### 2. Penggajian (*Payroll*) Input Excel & Komponen Dinamis
- **Tanpa Hitung Ulang Rumus Pajak/BPJS di Sistem:** Perhitungan gaji dilakukan HR di Excel lalu diinput ke HRIS via:
  1. **Template & Import Excel (`/admin/payrolls`):** Unduh template `.xlsx` 17 komponen resmi PT. BPR BANDARAYA (`Gaji Pokok`, `Tunjangan Perumahan`, `Makan`, `Transport`, `Jabatan`, `Komunikasi`, `Istri`, `Anak`, `Lembur`, `Rapel`, `Tunj PPh psl 21`, `JHT 2%`, `JP 1%`, `BPJS Kes`, `Pinjaman`, `Bunga Pinjaman`, `PPh psl 21`), lalu unggah untuk disimpan langsung tanpa diubah sistem.
  2. **Form Kategori Dinamis (`Repeater` + Switch ON/OFF):** HR dapat mengaktifkan/mematikan atau menambah/menghapus kategori per pegawai.
- **Slip Gaji Resmi Setengah A4:** Layout cetak PDF di `payroll-slip-detail.blade.php` menggunakan kop **PT. BPR BANDARAYA**, dipadatkan untuk **setengah lembar A4** tanpa header/footer URL browser.

### 3. Presensi, Fingerprint & Dispensasi
- **Presensi Mandiri & Impor Biometrik:** Dukungan impor log mesin fingerprint (`.xls`/`.xlsx`/`.csv`) dan ekspor matriks bulanan `.xlsx` via `App\Support\BprExcelExport`.
- **Geofencing GPS:** Pembatasan radius GPS dinonaktifkan secara default (`GEOFENCING_ENABLED=false`) di `GeofencingService`.
- **Dispensasi Kehadiran:** Sinkronisasi otomatis status `Excused` ke presensi harian.

### 4. Siklus Karir, Kepatuhan, Backup ZIP & Optimasi Performa
- **Mutasi, SP, Rekrutmen IMAP & Kepatuhan:** Manajemen mutasi karir, SP1–SP3, penarikan lamaran email cPanel IMAP, dan katalog kebijakan kepatuhan.
- **Backup & Restore ZIP (`/admin/backup-data`):** Khusus `super_admin`, mendukung ekspor & impor/pulihkan arsip ZIP (database SQLite + storage + JSON snapshot) dengan penyamaran path sensitif (`••••••••`).
- **Performa LAN & Background Cache:** Dijalankan melalui **Caddy + PHP-CGI (`PHP_FCGI_CHILDREN=4`)**, SQLite **WAL Mode**, sinkronisasi origin request dinamis (`URL::forceRootUrl`), serta cache metrik dashboard di `storage/app/hris-cache/dashboard_metrics.json` (`HrisDashboardCacheService`, diperbarui otomatis tiap 10 menit oleh `schedule:work` dan ter-invalidasi otomatis saat data berubah).

---

## 🔑 Akun Pengujian Bawaan

> **Kata sandi default:** `password`

| Peran | Email Login | Panel Tujuan |
| :--- | :--- | :---: |
| **Admin Utama (Backup & Recovery)** | `admin@bprbandaraya.com` | `/admin` |
| **IT Pemeliharaan (Tanpa Data HR/Gaji)** | `it.ops@bprbandaraya.com` | `/admin` |
| **HR Officer / Direksi / Leader / Pincab** | Dapat dibuat di `/admin/users` | `/admin` |
| **Karyawan (ESS)** | Terhubung ke data pegawai | `/portal` |

---

## 🚀 Menjalankan Sistem & Pengujian

### Menjalankan Server Web LAN (Caddy + PHP-CGI + Scheduler)
```powershell
cd hris-system
.\start-web-caddy-bg.ps1
```
Atau jalankan `LaraHRIS-WebServer.vbs` (mendukung auto-start Windows).

### Pengujian Otomatis (PHPUnit)
```bash
cd hris-system
php artisan optimize:clear
php artisan test tests/Feature/ItMaintenanceAccessTest.php tests/Feature/PayrollExcelAndDivisionLeaveTest.php tests/Feature/FilamentTabsAndOriginTest.php tests/Feature/BackupTest.php tests/Feature/AuthenticationTest.php tests/Feature/AttendanceGroupingTest.php tests/Feature/AttendanceBranchIsolationTest.php tests/Feature/CompliancePolicyTest.php tests/Feature/AnnouncementTest.php
```
Hasil verifikasi terakhir pada rangkaian modul inti di atas: **30 passed (190 assertions)**.

---

## 📄 Lisensi & Hak Cipta
Hak Cipta &copy; 2026 **PT Bank Perekonomian Rakyat Banda Raya**. Dilindungi Undang-Undang.
