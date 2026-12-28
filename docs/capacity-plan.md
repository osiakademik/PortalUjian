# Rencana Kapasitas (Capacity Plan) — Portal Ujian OSIA

Target beban: **2.500 peserta serentak** pada satu lokasi (satu IP publik Wi-Fi) + **5 petugas monitoring**.

> **Catatan Penting:** Seluruh angka di bawah adalah estimasi teoritis awal dan **wajib divalidasi** dengan uji beban nyata menggunakan `loadtest/k6-exam-2500.js` pada server staging sebelum Hari-H.

---

## 1. Rumus & Estimasi Permintaan per Detik (RPS)

Misalkan jumlah peserta aktif serentak $N = 2.500$:

1. **Heartbeat Ping (`POST /exams/{session}/ping`):**
   - Interval default: $T_{\text{ping}} = 25\text{ detik}$
   - $\text{RPS}_{\text{ping}} = \frac{2.500}{25} = 100\text{ req/detik}$ (query ringan $\le 3$ query per request, penulisan `last_seen_at` di-throttle 15 detik).
2. **Autosave Jawaban (`POST /exams/{session}/answers`):**
   - Rata-rata peserta memilih jawaban tiap $T_{\text{save}} \approx 25\text{ detik}$ (20–30 detik)
   - $\text{RPS}_{\text{autosave}} = \frac{2.500}{25} = 100\text{ req/detik}$ (validasi opsi dari Redis cache, 1 query `upsert` terindeks).
3. **Monitoring Petugas (`GET /admin/monitoring/data`):**
   - 5 petugas tiap 15 detik $\rightarrow < 1\text{ req/detik}$ (summary di-cache 5 detik).
4. **Total Steady-State (Saat Pengerjaan):**
   - $\approx 200\text{ req/detik}$ stabil.

### Puncak Beban (Peak Bursts)
- **Puncak Login (2 menit pertama, 2.500 peserta):**
  - Rata-rata $\frac{2.500}{120\text{ dtk}} \approx 21\text{ login/detik}$ (puncak sesaat bisa $40\text{–}60\text{ login/detik}$).
  - **Dampak `BCRYPT_ROUNDS`:**
    - `BCRYPT_ROUNDS=12`: ~250 ms CPU per login $\rightarrow 40 \times 0{,}25 = 10\text{ core CPU}$ jenuh hanya untuk bcrypt.
    - `BCRYPT_ROUNDS=10` *(rekomendasi)*: ~65 ms CPU per login $\rightarrow 40 \times 0{,}065 = 2{,}6\text{ core CPU}$, menghemat ~4x CPU saat puncak login tanpa mengubah hash yang sudah ada.
- **Puncak Submit Akhir Ujian:**
  - Jika 2.500 peserta mencapai waktu habis bersamaan, terjadi burst ping + submit hingga ~500–1.500 req dalam beberapa detik. Pastikan `php-fpm pm.max_children` cukup (200+) dan `exams:finalize-expired` berjalan tiap menit sebagai jaring pengaman.

---

## 2. Spesifikasi Server Awal yang Disarankan

### A. Server Aplikasi (Nginx + PHP-FPM 8.4 + Supervisor Queue)
- **vCPU:** 8–16 vCPU (penting untuk puncak bcrypt login & PHP-FPM concurrency)
- **RAM:** 16 GB (`pm.max_children = 200`, OPcache 256 MB + JIT)
- **Disk:** 40 GB NVMe SSD

### B. Server Database (MySQL 8.0) *(disarankan terpisah dari server aplikasi)*
- **vCPU:** 4–8 vCPU
- **RAM:** 8–16 GB (`innodb_buffer_pool_size = 6G`, `max_connections = 500`)
- **Disk:** 50+ GB NVMe SSD (IOPS tinggi untuk `exam_answers` upsert & `backup.sh`)

### C. Redis (Cache, Session, Queue)
- **RAM:** 2–4 GB (dapat berjalan di server DB atau node tersendiri dengan `maxmemory-policy noeviction`)

### D. Jaringan Lokasi (Wi-Fi)
- Karena 2.500 peserta berbagi 1 IP publik:
  - Pembatas laju login memakai kunci `username|IP` (10/menit), sedangkan ping/autosave/submit memakai `participant_id` sehingga peserta tidak saling mengunci.
  - Pastikan bandwidth uplink lokasi minimal 100 Mbps simetris dan DHCP lease pool router mencukupi (> 3.000 IP lokal).
