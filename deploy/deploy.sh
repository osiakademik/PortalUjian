#!/usr/bin/env bash
# ==============================================================================
# Skrip Deploy Production — Portal Ujian OSIA
# Cara rollback cepat:
#   1. php artisan down
#   2. git checkout <commit-sebelumnya>
#   3. composer install --no-dev --optimize-autoloader
#   4. php artisan config:cache && php artisan route:cache && php artisan view:cache
#   5. php artisan queue:restart && php artisan up
# ==============================================================================

set -euo pipefail

APP_DIR="/var/www/portal-ujian"
cd "$APP_DIR"

echo "[1/8] Mengaktifkan mode pemeliharaan..."
php artisan down --retry=30 || true

# Pastikan mode pemeliharaan dimatikan atau pesan jelas jika gagal
trap 'echo "ERROR: Deploy gagal! Periksa log lalu jalankan rollback bila perlu."' ERR

echo "[2/8] Menarik kode terbaru..."
git pull --ff-only

echo "[3/8] Menginstal dependensi PHP (production)..."
composer install --no-dev --optimize-autoloader --no-interaction

echo "[4/8] Menjalankan migrasi database..."
php artisan migrate --force

echo "[5/8] Membangun cache konfigurasi, route, dan view..."
php artisan config:cache
php artisan route:cache
php artisan view:cache

echo "[6/8] Me-restart queue worker..."
php artisan queue:restart

echo "[7/8] Menjalankan pemeriksaan kesiapan (osia:preflight)..."
if ! php artisan osia:preflight; then
    echo "PREFLIGHT GAGAL! Mode pemeliharaan tetap aktif. Perbaiki masalah sebelum menjalankan php artisan up."
    exit 1
fi

echo "[8/8] Menonaktifkan mode pemeliharaan..."
php artisan up
echo "Deploy selesai dengan sukses."
