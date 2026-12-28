# Runbook Operasional Hari-H — Portal Ujian OSIA (30 Januari 2027)

Target: Hingga **2.500 peserta serentak** dalam satu lokasi dengan satu jaringan Wi-Fi.

---

## 1. Garis Waktu H-7 sampai H+1

| Waktu | Kegiatan Utama | Penanggung Jawab |
|---|---|---|
| **H-7** | Uji beban (`loadtest/k6-exam-2500.js`) di staging dengan 2.500 VU, lalu `osia:loadtest:cleanup`. | Tim Infra / Dev |
| **H-3** | Pastikan seluruh soal sudah diimpor, divalidasi, dan jadwal ujian terpublikasi; uji restore backup di DB terpisah. | Admin Soal & Infra |
| **H-1** | Sinkronisasi final peserta dari Portal Pendaftaran; cek `/admin/participants/unmatched` harus 0; jalankan `php artisan osia:preflight`; aktifkan backup tiap 10 menit. | Koordinator Teknis |
| **H-0 (Pagi)** | Eksekusi Checklist Pagi (Bagian 2); putuskan **GO / NO-GO** minimal 45 menit sebelum ujian. | Ketua Panitia & Infra |
| **H-0 (Ujian)** | Pantau `/admin` (Kesehatan Sistem) & `/admin/monitoring` (Online/Offline/Terkunci). | Admin & Panitia |
| **H-0 (Pasca)** | Tunggu seluruh sesi selesai / `exams:finalize-expired`, lakukan **Finalisasi Hasil** per ujian, ekspor CSV/PDF final. | Ketua Panitia & Admin |
| **H+1** | Kembalikan jadwal backup ke per jam; arsipkan backup final & audit log; nonaktifkan akun sementara bila perlu. | Tim Infra |

---

## 2. Checklist Pagi Hari Ujian (H-0)

1. Jalankan `php artisan osia:preflight` di server aplikasi — pastikan **0 FAIL**.
2. Buka `/admin` → cek **Kesehatan Sistem**:
   - `Queue Worker`: hijau (heartbeat ≤ 3 menit).
   - `Scheduler (Cron)`: hijau (heartbeat ≤ 3 menit).
   - `Failed Jobs`: `0`.
   - `APP_DEBUG`: `false`, `APP_ENV`: `production`, Zona Waktu: `Asia/Jakarta`.
   - `Driver`: `redis` / `redis` / `redis`.
3. Buka `/admin/exams` → klik **Panaskan Ulang** (*Warm Cache*) untuk seluruh ujian hari ini.
4. Pastikan `/admin/participants/unmatched` berjumlah **0** (atau sudah ditangani).
5. Uji login **1 akun peserta uji** di perangkat lokasi menggunakan Wi-Fi lokasi → pastikan halaman pra-ujian dan hitung mundur WIB tampil normal, lalu logout & reset sesi peserta uji tersebut.

---

## 3. Kriteria GO / NO-GO (H-45 Menit)

**GO** jika seluruh syarat terpenuhi:
- `osia:preflight` lulus tanpa `FAIL`.
- Seluruh ujian hari H berstatus **Terjadwal** (bukan Draft), memiliki soal valid, dan cache sudah dipanaskan.
- Uji login peserta lewat Wi-Fi lokasi berhasil.
- Backup otomatis berjalan normal.

**NO-GO (Tunda Start / Eskalasi)** jika:
- `APP_DEBUG=true` atau koneksi DB/Redis gagal.
- Ada ujian hari H yang gagal validasi soal / gambar hilang.
- Jaringan Wi-Fi lokasi tidak dapat menjangkau server aplikasi.

---

## 4. Tabel Masalah & Tindakan Cepat

| Masalah | Gejala | Tindakan Cepat | Pengambil Keputusan |
|---|---|---|---|
| **Peserta tidak bisa login** | Muncul *"Username atau password tidak sesuai"* atau *"Akun aktif di perangkat lain"* | Cek username di `/admin/monitoring`; jika terkunci di perangkat lama, Admin klik **Reset Sesi** (wajib isi alasan). | Admin / Pengawas |
| **Sesi terkunci saat ganti perangkat** | HP/laptop peserta mati mendadak | Verifikasi identitas peserta, Admin klik **Reset Sesi** dengan alasan jelas. | Pengawas → Admin |
| **Internet lokasi putus sementara** | Banyak peserta berstatus `Tidak Stabil` / `Offline` | Tenangkan peserta (jawaban tersimpan lokal di `localStorage` dan otomatis retry saat online). Jika > 5 menit, pertimbangkan Tambah Waktu Massal. | Koordinator Teknis |
| **Listrik padam di ruangan tertentu** | Ruangan X berhenti mengerjakan | Setelah listrik/Wi-Fi pulih, Admin buka `/admin/monitoring` → **+ Tambah Waktu Massal** (pilih ujian + filter sekolah/ruangan, isi alasan). | Ketua Panitia → Admin |
| **Server lambat / CPU tinggi** | Latency ping/autosave > 500ms | Cek `htop` & `mysql-slow.log`, pastikan `queue:work` & Redis berjalan, kurangi frekuensi buka tab monitoring berlebih. | Tim Infra |
| **Sinkronisasi peserta gagal** | Peserta baru belum muncul | Cek `/admin/participants/unmatched` dan log API `/api/participants/sync`; jalankan ulang sinkronisasi dari portal pendaftaran. | Tim Integrasi |
| **Kesalahan kunci jawaban setelah ujian berjalan** | Laporan soal bermasalah | JANGAN ubah soal langsung (terkunci). Setelah ujian selesai, buka `/admin/exams/{exam}/corrections` untuk **Koreksi Kunci** atau **Anulir Soal** (otomatis hitung ulang). | Koordinator Soal → Admin |
| **Finalisasi & Pengumuman** | Waktu ujian sudah berakhir | Pastikan `Sedang Mengerjakan` = `0`, buka `/admin/results`, klik **Finalisasi Hasil**, lalu ekspor CSV/PDF `FINAL`. | Ketua Panitia → Admin |
