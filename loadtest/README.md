# Load Test 1.500 Peserta Serentak — Portal Ujian OSIA

Skrip [`k6-exam-1500.js`](k6-exam-1500.js) mensimulasikan **1.500 peserta serentak** menjalankan alur penuh CBT:
1. `GET /login` (ambil CSRF token)
2. `POST /login` (single-session lock)
3. `GET /dashboard`
4. `POST /exams/{exam_id}/start`
5. `GET /exams/{session}` (verifikasi tidak ada `is_correct`)
6. 20× autosave jawaban ke `POST /exams/{session}/answers`
7. `POST /exams/{session}/submit`
8. `GET /exams/{session}/result`
9. `POST /logout`

## 1. Persiapan Server Produksi / Staging
Pastikan environment staging memakai konfigurasi yang sama dengan produksi:
- `DB_CONNECTION=mysql` (MySQL 8, `innodb_buffer_pool_size` memadai, `max_connections >= 300`)
- `SESSION_DRIVER=redis`
- `CACHE_STORE=redis`
- `QUEUE_CONNECTION=redis`
- `php artisan config:cache && php artisan route:cache && php artisan view:cache`
- Jalankan **PHP-FPM** (dengan OPcache aktif) atau **Laravel Octane (FrankenPHP / Swoole)** di belakang Nginx. Jangan jalankan load test 1.500 user terhadap `php artisan serve`.

## 2. Seeding Data 1.500 Peserta
```bash
php artisan migrate
php artisan db:seed --class=LoadTestSeeder
```
Catat `Exam ID` yang dicetak oleh seeder (contoh: `3`).

## 3. Menjalankan k6
```bash
k6 run -e BASE_URL=https://staging-ujian.example.com -e EXAM_ID=3 loadtest/k6-exam-1500.js
```

Target ambang batas bawaan skrip:
- Error rate HTTP `< 1%`
- Latency global `p(95) < 500ms`
- Latency autosave `p(95) < 300ms`

## 4. Membersihkan Sesi Sebelum Mengulang Test
```sql
DELETE FROM exam_sessions WHERE exam_id = 3;
UPDATE participants SET active_session_id = NULL, session_expires_at = NULL WHERE event_slug = 'load-test-2027';
```
