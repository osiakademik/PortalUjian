#!/usr/bin/env bash
# ==============================================================================
# Skrip Backup Database MySQL — Portal Ujian OSIA
# Kredensial HANYA dibaca dari berkas konfigurasi MySQL (~/.my.cnf / /etc/mysql/backup.cnf),
# TIDAK pernah dikirim lewat argumen baris perintah (mencegah kebocoran di `ps aux`).
#
# Saran jadwal cron:
#   - Hari biasa (non-ujian) : tiap jam  -> 0 * * * * /var/www/portal-ujian/deploy/backup.sh
#   - Hari H ujian           : tiap 10 mnt -> */10 * * * * /var/www/portal-ujian/deploy/backup.sh
# ==============================================================================

set -euo pipefail

MYSQL_CNF="/etc/mysql/backup.cnf"
DB_NAME="osi_exam"
BACKUP_DIR="/var/backups/osia"
RETENTION_DAYS=14
TIMESTAMP=$(date +"%Y%m%d-%H%M%S")
OUT_FILE="${BACKUP_DIR}/${DB_NAME}-${TIMESTAMP}.sql.gz"

mkdir -p "$BACKUP_DIR"

mysqldump --defaults-extra-file="$MYSQL_CNF" \
    --single-transaction \
    --quick \
    --routines \
    --triggers \
    "$DB_NAME" | gzip > "$OUT_FILE"

# Hapus backup yang lebih tua dari 14 hari
find "$BACKUP_DIR" -name "${DB_NAME}-*.sql.gz" -type f -mtime +${RETENTION_DAYS} -delete

echo "Backup selesai: $OUT_FILE"
