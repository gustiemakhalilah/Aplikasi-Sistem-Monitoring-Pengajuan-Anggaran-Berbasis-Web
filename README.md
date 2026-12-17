# Sistem Informasi Monitoring Pengajuan Anggaran BPKAD

Aplikasi web berbasis PHP Native + MySQL/MariaDB untuk memantau pengajuan anggaran Perangkat Daerah (SKPD/OPD) pada Badan Pengelolaan Keuangan dan Aset Daerah (BPKAD) Provinsi Kalimantan Selatan.

## Fitur Utama

- **Autentikasi Multi-Role (Sesuai Rancangan PKL)**:
  - `Admin`: Mengelola semua data pengajuan (tambah, edit, hapus), mengubah status pengajuan (`Menunggu` / `Diproses` / `Disetujui` / `Ditolak`), memantau riwayat, melihat rekapitulasi & 5 laporan, export CSV, serta manajemen pengguna (tambah akun, aktif/nonaktifkan, reset password).
  - `Pegawai`: Membuat pengajuan baru, mengunggah lampiran dokumen (PDF/JPG/PNG maks 5 MB), memantau dashboard, daftar pengajuan, riwayat status, rekapitulasi, dan laporan miliknya sendiri.
  - `Pimpinan`: Melihat dan memantau keseluruhan data pengajuan pada dashboard monitoring, detail pengajuan, riwayat perubahan status, rekapitulasi, serta mencetak 5 laporan resmi (akses baca / *read-only* tanpa mengubah status atau data).
- **Dashboard Monitoring**: Statistik jumlah dan nilai anggaran (termasuk total anggaran disetujui), grafik batang distribusi status, dan 5 pengajuan terbaru.
- **Data Pengajuan & Lampiran**: Kode otomatis (`PGJ-TAHUN-XXX`), pilihan/daftar Perangkat Daerah, unggah dokumen pendukung aman via `lampiran.php`, filter server-side (kata kunci, status, OPD, rentang tanggal), halaman detail & timeline riwayat, serta edit/revisi.
- **Rekapitulasi & Laporan Resmi (Siap Cetak PDF)**:
  - Menu **Laporan** di sidebar terdiri dari 5 halaman laporan terpisah yang masing-masing dilengkapi filter, tabel pratinjau, serta cetak PDF berkop resmi BPKAD Provinsi Kalimantan Selatan dan tanda tangan pimpinan (`cetak_laporan.php`):
    1. Laporan Pengajuan Anggaran (`laporan_pengajuan.php`)
    2. Laporan Rekapitulasi per Perangkat Daerah / OPD (`laporan_opd.php`)
    3. Laporan Hasil Verifikasi Pengajuan (`laporan_verifikasi.php`)
    4. Laporan Riwayat Perubahan Status (`laporan_riwayat.php`)
    5. Laporan Data Pengguna & Aktivitas Pengusul (`laporan_pengguna.php`, khusus Admin & Pimpinan)
  - Ditambah cetak lembar monitoring satuan di `detail_pengajuan.php` serta export CSV kompatibel Excel (`UTF-8 BOM` + proteksi CSV injection) melalui `export.php`.
- **Keamanan**: PDO prepared statements, `password_hash()` / `password_verify()`, proteksi CSRF pada seluruh form POST, cookie session `HttpOnly` & `SameSite=Lax`, serta proteksi direktori `config/` dan `uploads/` via `.htaccess`.

## Akun Bawaan (Demo)

> Segera ubah kata sandi setelah aplikasi dihosting secara publik melalui menu **Profil & Password** atau **Manajemen Pengguna**.

| Role | Username | Password |
| :--- | :--- | :--- |
| Admin | `admin` | `Admin123!` |
| Pegawai | `pegawai` | `Pegawai123!` |
| Pimpinan | `pimpinan` | `Pimpinan123!` |

## Cara Menjalankan di Lokal (Laragon)

1. Pastikan Apache dan MySQL di Laragon berjalan.
2. Buat database `monitoring_anggaran_bpkad` (jika belum ada) dan import `database.sql`.
3. Periksa konfigurasi lokal pada `config/env.php` (`app_env => 'local'`).
4. Buka di browser: `http://monitoring-anggaran-bpkad.test/` atau `http://localhost/monitoring-anggaran-bpkad/`.

## Panduan Upload ke Web Hosting (cPanel / Shared Hosting / VPS)

1. **Siapkan File Upload**:
   - Kompres seluruh isi folder proyek ini menjadi `.zip` (kecuali file lokal sensitif jika tidak dipakai).
   - Unggah ke `public_html/` (atau subdomain, mis. `monitoring.domainanda.com`) melalui **File Manager** cPanel lalu ekstrak.
2. **Buat & Import Database**:
   - Di cPanel, buka **MySQL Databases**, buat database baru dan user database baru, lalu beri hak akses **ALL PRIVILEGES** user ke database tersebut.
   - Buka **phpMyAdmin**, pilih database baru Anda, masuk ke tab **Import**, lalu pilih file `database.sql`.
3. **Konfigurasi Produksi**:
   - Salin `config/env.example.php` menjadi `config/env.php` (atau edit `config/env.php` yang ada).
   - Ubah `app_env` menjadi `'production'`, serta isi `db_host` (`localhost`), `db_name`, `db_user`, dan `db_pass` sesuai database hosting.
4. **Pastikan Izin Folder Upload & HTTPS**:
   - Pastikan folder `uploads/` memiliki izin tulis (`755`).
   - Jika domain sudah memiliki SSL (HTTPS), buka file `.htaccess` di root dan hapus tanda `#` pada bagian `RewriteEngine On` agar seluruh trafik otomatis diarahkan ke HTTPS.
5. **Ubah Password Bawaan**:
   - Login ke aplikasi menggunakan akun `admin`, lalu ubah password seluruh akun demo di menu **Manajemen Pengguna**.

## Opsi Demo Online Cepat dari Laptop (Cloudflare Tunnel / Ngrok)

Jika ingin menampilkan website secara online sementara kepada pembimbing magang atau membuka langsung dari HP tanpa membeli hosting dulu:
1. Pastikan Laragon aktif (`http://monitoring-anggaran-bpkad.test/` bisa dibuka).
2. Jalankan perintah berikut di PowerShell / Terminal (**Cloudflare Tunnel**, gratis & tanpa perlu akun):
   ```powershell
   cloudflared tunnel --url http://127.0.0.1:80 --http-host-header monitoring-anggaran-bpkad.test
   ```
3. Buka tautan `https://xxxx.trycloudflare.com` yang muncul di terminal langsung dari browser HP Anda (bisa lewat Wi-Fi maupun paket data seluler).

*(Alternatif lain: `ngrok http 80 --host-header=monitoring-anggaran-bpkad.test` setelah mengisi authtoken ngrok).*
