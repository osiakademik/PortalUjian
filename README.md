# Portal Ujian OSIA (`OsiExamApp`)

Aplikasi web **Computer Based Test (CBT / Ujian Online)** untuk **Olimpiade Sains Indonesia Akademi (OSIA)** berbasis **Laravel 13**, PHP `^8.3`, Blade, Tailwind CSS v4, MySQL 8, dan Redis.

Aplikasi ini dirancang terpisah dari Portal Pendaftaran (`OsiAkademicWebApp`), terintegrasi melalui REST API sinkronisasi peserta (`POST /api/participants/sync`), dan dioptimalkan untuk menangani minimal **1.500 peserta serentak**.

---

## Fitur Utama

- **Ruang Ujian CBT (Peserta):** login single-session (1 akun = 1 perangkat), halaman pra-ujian dengan hitung mundur waktu server (WIB), timer sinkron server, navigasi soal (dijawab / ragu-ragu / kosong), autosave ringan + *offline retry* lewat `localStorage`, acak soal/opsi deterministik, konfirmasi submit, dan auto-submit saat waktu habis.
- **Integrasi API Portal Pendaftaran:** endpoint idempoten `POST /api/participants/sync` dengan verifikasi `Authorization: Bearer`, anti-replay `X-Timestamp` (±300 detik), dan `X-Signature` HMAC-SHA256.
- **Panel Admin (`role: admin`):** kelola event & jadwal ujian, bank soal pilihan ganda + gambar/grafik, **Import Soal dari `.docx` / `.pdf` dengan preview** (otomatis ekstrak grafik dari `.docx`), monitoring peserta online, reset sesi login, force-finish, rekap nilai & peringkat, export **CSV/PDF**, dan kelola akun Admin/Panitia.
- **Panel Panitia (`role: panitia`):** akses *read-only* khusus **Monitoring Peserta** dan **Rekap Nilai & Peringkat (termasuk Export CSV/PDF)** untuk pengumuman akhir acara.

---

## Prasyarat Software di Laptop Tim

Pastikan sudah terpasang:
- **PHP >= 8.3** (ekstensi: `pdo_mysql`, `pdo_sqlite`, `gd`, `mbstring`, `xml`, `zlib`, `fileinfo`, `openssl`) — sangat disarankan memakai **Laragon** (Windows) atau **Laravel Herd / Homebrew** (macOS).
- **Composer 2.x**
- **Node.js >= 20** dan **npm**
- **Git**
- **MySQL 8** (sudah sepaket di Laragon) — atau cukup pakai **SQLite** jika ingin coba super cepat.
- **Redis** *(opsional untuk lokal, wajib di server produksi)*

Cek versi di terminal:
```bash
php -v
composer -V
node -v
npm -v
git --version
```

---

## Panduan Instalasi dari Awal (Clone sampai Jalan di Laptop)

### 1. Clone Repository
Buka terminal (PowerShell / Git Bash / Terminal macOS), arahkan ke folder kerja kalian, lalu jalankan:
```bash
git clone https://github.com/osiakademik/PortalUjian.git
cd PortalUjian
```

### 2. Install Dependencies (PHP & Frontend)
```bash
composer install
npm install
```

### 3. Buat File `.env` & Generate App Key
**Windows (PowerShell / CMD):**
```powershell
copy .env.example .env
php artisan key:generate
```

**macOS / Linux / Git Bash:**
```bash
cp .env.example .env
php artisan key:generate
```

### 4. Hubungkan ke Database Lokal
Pilih **salah satu** opsi berikut sesuai kebutuhan di laptop kalian:

#### Opsi A — MySQL Lokal (Direkomendasikan untuk Tim / Laragon)
1. Nyalakan service **MySQL** di Laragon.
2. Buka **HeidiSQL** (atau phpMyAdmin), lalu buat database baru bernama:
   ```sql
   CREATE DATABASE osi_exam CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```
3. Buka file `.env` di VS Code, lalu pastikan bagian database dan session/cache seperti ini:
   ```env
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=osi_exam
   DB_USERNAME=root
   DB_PASSWORD=

   SESSION_DRIVER=database
   CACHE_STORE=database
   QUEUE_CONNECTION=database
   ```
   > **Catatan:** jika **Redis** di Laragon juga sudah kalian nyalakan, ubah `SESSION_DRIVER`, `CACHE_STORE`, dan `QUEUE_CONNECTION` menjadi `redis` agar sama seperti server produksi.

#### Opsi B — SQLite (Paling Cepat, Tanpa Install/Nyalakan MySQL)
1. Ubah bagian database dan session/cache di `.env` menjadi:
   ```env
   DB_CONNECTION=sqlite
   # DB_HOST=127.0.0.1
   # DB_PORT=3306
   # DB_DATABASE=osi_exam
   # DB_USERNAME=root
   # DB_PASSWORD=

   SESSION_DRIVER=database
   CACHE_STORE=database
   QUEUE_CONNECTION=database
   ```
2. Buat file kosong database SQLite:
   - **Windows PowerShell:**
     ```powershell
     New-Item -ItemType File -Path database\database.sqlite -Force
     ```
   - **macOS / Linux / Git Bash:**
     ```bash
     touch database/database.sqlite
     ```

### 5. Jalankan Migrasi & Data Demo (Seeder)
Perintah ini akan membuat semua tabel sekaligus mengisi akun Admin, Panitia, 10 Peserta Demo, dan contoh soal (termasuk soal grafik/diagram Fisika & Matematika):
```bash
php artisan migrate --seed
```

### 6. Build Tampilan & Jalankan Server Lokal
```bash
npm run build
php artisan serve
```

> Saat sedang aktif mengedit CSS/JS/Blade, buka **terminal kedua** di folder `PortalUjian` dan jalankan `npm run dev` agar perubahan tampilan otomatis ter-refresh.

---

## URL & Akun Demo untuk Uji Coba

Setelah `php artisan serve` berjalan, buka di browser:

### Portal Peserta (Login & Ruang CBT)
- **URL:** `http://127.0.0.1:8000/login`
- **Akun Demo Fisika SMA:** `OSIA27000001` s/d `OSIA27000005`
- **Akun Demo Matematika SMA:** `OSIA27000006` s/d `OSIA27000010`
- **Password semua peserta demo:** `password123`

### Panel Admin & Panitia
- **URL:** `http://127.0.0.1:8000/admin/login`
- **Admin (Akses Penuh):** `admin@osia.id` / `AdminOsia2027!`
- **Panitia (Read-Only: Monitoring & Hasil):** `panitia@osia.id` / `PanitiaOsia2027!`

*(Jangan gunakan password demo ini di server produksi.)*

---

## Alur Kerja Tim dengan Git

Agar pekerjaan tim tetap rapi dan tidak bentrok:

1. **Tarik perubahan terbaru** sebelum mulai mengedit:
   ```bash
   git checkout main
   git pull origin main
   ```
2. **Buat branch baru** untuk setiap fitur atau perbaikan (hindari langsung push ke `main`):
   ```bash
   git checkout -b feat/nama-fitur
   ```
3. **Setelah selesai mengedit**, jalankan pengujian terlebih dahulu:
   ```bash
   php artisan test
   ```
4. **Commit & push branch kalian**, lalu buat **Pull Request** di GitHub:
   ```bash
   git status
   git add .
   git commit -m "feat: jelaskan perubahan singkat"
   git push -u origin feat/nama-fitur
   ```
5. **Penting:** jangan pernah meng-commit file `.env` atau kredensial API (`EXAM_SYNC_API_TOKEN`, `EXAM_SYNC_API_SECRET`). File `.env` sudah dikecualikan di `.gitignore`.

---

## Menjalankan Pengujian Otomatis & Load Test

- **Unit & Feature Test (PHPUnit):**
  ```bash
  php artisan test
  ```
- **Load Test 1.500 Peserta Serentak (k6):** lihat panduan lengkap di [`loadtest/README.md`](loadtest/README.md).

---

## Troubleshooting Umum

| Masalah | Solusi |
| --- | --- |
| `Vite manifest not found` | Jalankan `npm run build` (atau jalankan `npm run dev` di terminal kedua). |
| Error `Connection refused` ke Redis di lokal | Pastikan di `.env` tertulis `SESSION_DRIVER=database`, `CACHE_STORE=database`, dan `QUEUE_CONNECTION=database` jika Redis belum aktif. |
| Error `Unknown database 'osi_exam'` | Nyalakan MySQL di Laragon dan buat database `osi_exam` lewat HeidiSQL/phpMyAdmin. |
| Error `No application encryption key` | Jalankan `php artisan key:generate`. |
| Ingin mengulang isi data demo dari nol | Jalankan `php artisan migrate:fresh --seed` *(hati-hati: menghapus seluruh data lokal lalu mengisi ulang data demo)*. |
| Error `Access denied` saat `storage:link` di Windows | Tidak masalah untuk gambar soal — aplikasi sudah memakai route aman `/media/{path}` sehingga gambar & grafik tetap tampil tanpa symlink. |
| Setelah `git pull` ada error class/migration baru | Jalankan `composer install`, `php artisan migrate`, dan `npm run build`. |
