# Panduan Pemulihan (Restore) Database — Portal Ujian OSIA

## 1. Persiapan
Pastikan Anda memiliki berkas backup `.sql.gz` yang valid dari `/var/backups/osia/` dan file kredensial MySQL (`/etc/mysql/backup.cnf`).

## 2. Menguji Pemulihan di Database Terpisah (WAJIB dilakukan sebelum Hari-H)
Jangan langsung menimpa database produksi saat menguji backup:

```bash
# 1. Buat database uji coba terpisah
mysql --defaults-extra-file=/etc/mysql/backup.cnf -e "CREATE DATABASE IF NOT EXISTS osi_exam_restore_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

# 2. Ekstrak dan impor backup ke database uji coba
gunzip -c /var/backups/osia/osi_exam-YYYYMMDD-HHMMSS.sql.gz | mysql --defaults-extra-file=/etc/mysql/backup.cnf osi_exam_restore_test

# 3. Verifikasi jumlah baris tabel utama
mysql --defaults-extra-file=/etc/mysql/backup.cnf osi_exam_restore_test -e "SELECT COUNT(*) AS participants FROM participants; SELECT COUNT(*) AS sessions FROM exam_sessions; SELECT COUNT(*) AS answers FROM exam_answers;"

# 4. Bersihkan database uji setelah verifikasi selesai
mysql --defaults-extra-file=/etc/mysql/backup.cnf -e "DROP DATABASE osi_exam_restore_test;"
```

## 3. Pemulihan Darurat ke Database Produksi
1. Aktifkan mode pemeliharaan: `php artisan down`
2. Buat snapshot database saat ini terlebih dahulu sebagai cadangan darurat.
3. Impor backup target ke `osi_exam`:
   ```bash
   gunzip -c /var/backups/osia/osi_exam-YYYYMMDD-HHMMSS.sql.gz | mysql --defaults-extra-file=/etc/mysql/backup.cnf osi_exam
   ```
4. Jalankan `php artisan osia:preflight` untuk memastikan kondisi sehat.
5. Aktifkan kembali aplikasi: `php artisan up`
