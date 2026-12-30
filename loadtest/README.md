# Load Testing Portal Ujian OSIA (Target 2.500 Peserta Serentak)

## 1. Persiapan Data Uji di Server Staging / Lokal
> **Peringatan:** Perintah ini otomatis ditolak jika `APP_ENV=production`.

```bash
php artisan osia:loadtest:seed 2500
```
Perintah di atas membuat:
- 2.500 akun peserta (`LT0001` s/d `LT2500`)
- 1 ujian uji (`Ujian Uji Beban OSIA 2027`) dengan 10 soal pilihan ganda dan cache hangat
- File kredensial di `storage/app/loadtest/credentials.csv` (tercantum di `.gitignore`)

## 2. Menjalankan k6 dari Mesin Terpisah
Jalankan k6 dari mesin generator beban (bukan dari server aplikasi agar hasil akurat):

```bash
k6 run \
  -e BASE_URL=https://staging-ujian.osia.id \
  -e VUS=2500 \
  -e CREDENTIALS_FILE=./credentials.csv \
  -e ADMIN_EMAIL=admin@osia.id \
  -e ADMIN_PASSWORD=PasswordAdminAnda \
  loadtest/k6-exam-2500.js
```

## 3. Cara Membaca Hasil & Ambang Lulus
- **`login_duration_ms` p(95) < 2000 ms**: Proses login + bcrypt harus di bawah 2 detik pada 95% permintaan.
- **`autosave_duration_ms` p(95) < 500 ms**: Simpan jawaban peserta harus di bawah 500 ms.
- **`ping_duration_ms` p(95) < 500 ms**: Heartbeat ping harus di bawah 500 ms.
- **`http_req_failed` & `exam_flow_errors` < 1%**: Tingkat kegagalan total di bawah 1%.

## 4. Membersihkan Data Uji Beban
Setelah selesai, bersihkan seluruh data uji dengan:
```bash
php artisan osia:loadtest:cleanup
```
