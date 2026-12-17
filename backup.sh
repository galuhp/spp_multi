#!/usr/bin/env bash
#
# Backup otomatis aplikasi & semua database di server ke lokal + Cloudflare R2 / Object Storage (rclone).
#
# Penggunaan manual:
#   sudo bash backup.sh
#
# Konfigurasi via /etc/spp/backup.env (root, chmod 600):
#
#   # Opsi 1: Langsung isi kredensial Cloudflare R2 di backup.env (tanpa perlu rclone config):
#   R2_ACCOUNT_ID=...
#   R2_ACCESS_KEY_ID=...
#   R2_SECRET_ACCESS_KEY=...
#   R2_BUCKET=spp-backup
#
#   # Opsi 2: Pakai remote dari ~/.config/rclone/rclone.conf:
#   RCLONE_REMOTE=r2:spp-backup/spp_multi
#
#   # Opsional:
#   LOCAL_RETENTION_DAYS=7
#   REMOTE_RETENTION_DAYS=30
#
# Cron harian (sudo crontab -e):
#   0 2 * * * /bin/bash /var/www/spp_multi/backup.sh >> /var/log/spp-backup.log 2>&1
#
set -euo pipefail
umask 077

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

if [ -f /etc/spp/backup.env ]; then
    # shellcheck disable=SC1091
    source /etc/spp/backup.env
fi

APP_PATH="${APP_PATH:-$SCRIPT_DIR}"
APP_PARENT="$(dirname "$APP_PATH")"
APP_NAME="$(basename "$APP_PATH")"
BACKUP_DIR="${BACKUP_DIR:-/var/backups/$APP_NAME}"
RCLONE_REMOTE="${RCLONE_REMOTE:-}"
LOCAL_RETENTION_DAYS="${LOCAL_RETENTION_DAYS:-7}"
REMOTE_RETENTION_DAYS="${REMOTE_RETENTION_DAYS:-30}"
DB_CNF="${DB_CNF:-}"

# Jika kredensial R2 diisi di backup.env, konfigurasikan remote rclone via env vars
if [ -n "${R2_ACCESS_KEY_ID:-}" ] && [ -n "${R2_SECRET_ACCESS_KEY:-}" ]; then
    R2_ENDPOINT="${R2_ENDPOINT:-}"
    if [ -z "$R2_ENDPOINT" ] && [ -n "${R2_ACCOUNT_ID:-}" ]; then
        R2_ENDPOINT="https://${R2_ACCOUNT_ID}.r2.cloudflarestorage.com"
    fi

    if [ -z "$R2_ENDPOINT" ]; then
        echo "Error: R2_ACCOUNT_ID atau R2_ENDPOINT wajib diisi di /etc/spp/backup.env." >&2
        exit 1
    fi

    export RCLONE_CONFIG_R2_TYPE="s3"
    export RCLONE_CONFIG_R2_PROVIDER="Cloudflare"
    export RCLONE_CONFIG_R2_ACCESS_KEY_ID="$R2_ACCESS_KEY_ID"
    export RCLONE_CONFIG_R2_SECRET_ACCESS_KEY="$R2_SECRET_ACCESS_KEY"
    export RCLONE_CONFIG_R2_ENDPOINT="$R2_ENDPOINT"
    export RCLONE_CONFIG_R2_REGION="auto"
    export RCLONE_CONFIG_R2_NO_CHECK_BUCKET="true"

    if [ -z "$RCLONE_REMOTE" ] && [ -n "${R2_BUCKET:-}" ]; then
        RCLONE_REMOTE="r2:${R2_BUCKET}/${APP_NAME}"
    fi
fi

STAMP="$(date +%F_%H%M%S)"
TARGET="$BACKUP_DIR/$STAMP"

if command -v mariadb-dump >/dev/null 2>&1; then
    DUMP_BIN="mariadb-dump"
elif command -v mysqldump >/dev/null 2>&1; then
    DUMP_BIN="mysqldump"
else
    echo "Error: mariadb-dump atau mysqldump tidak ditemukan." >&2
    exit 1
fi

if command -v mariadb >/dev/null 2>&1; then
    MYSQL_BIN="mariadb"
elif command -v mysql >/dev/null 2>&1; then
    MYSQL_BIN="mysql"
else
    echo "Error: mariadb atau mysql client tidak ditemukan." >&2
    exit 1
fi

MYSQL_ARGS=()
if [ -n "$DB_CNF" ] && [ -f "$DB_CNF" ]; then
    MYSQL_ARGS+=(--defaults-extra-file="$DB_CNF")
fi

mkdir -p "$TARGET/dbs"
chmod 700 "$BACKUP_DIR" "$TARGET"

echo "[$(date '+%F %T')] ==> Mulai backup: $APP_PATH -> $TARGET"

# 1. Backup semua database di server (gabungan + per-database)
echo "[$(date '+%F %T')] ==> Dump semua database"
"$DUMP_BIN" "${MYSQL_ARGS[@]}" \
    --all-databases \
    --single-transaction \
    --quick \
    --routines \
    --triggers \
    --events \
    | gzip > "$TARGET/all-databases.sql.gz"

while IFS= read -r db; do
    [ -z "$db" ] && continue
    echo "    - Dump DB: $db"
    "$DUMP_BIN" "${MYSQL_ARGS[@]}" \
        --single-transaction \
        --quick \
        --routines \
        --triggers \
        "$db" | gzip > "$TARGET/dbs/${db}.sql.gz"
done < <("$MYSQL_BIN" "${MYSQL_ARGS[@]}" -N -e "SHOW DATABASES;" | grep -Ev "^(information_schema|performance_schema|mysql|sys)$")

# 2. Backup aplikasi (kode, .env, storage/app)
echo "[$(date '+%F %T')] ==> Arsip aplikasi ($APP_NAME)"
tar --exclude='vendor' \
    --exclude='node_modules' \
    --exclude='storage/framework/cache/*' \
    --exclude='storage/framework/views/*' \
    --exclude='storage/logs/*' \
    -czf "$TARGET/app-${APP_NAME}.tar.gz" \
    -C "$APP_PARENT" "$APP_NAME"

# 3. Upload ke Object Storage via rclone (jika RCLONE_REMOTE diset)
if [ -n "$RCLONE_REMOTE" ]; then
    if ! command -v rclone >/dev/null 2>&1; then
        echo "Error: rclone belum terinstall. Jalankan: sudo apt install -y rclone" >&2
        exit 1
    fi

    echo "[$(date '+%F %T')] ==> Upload ke Object Storage: $RCLONE_REMOTE/$STAMP"
    rclone copy "$TARGET" "$RCLONE_REMOTE/$STAMP" \
        --s3-no-check-bucket \
        --transfers 4 \
        --retries 3 \
        --no-update-modtime

    rclone delete "$RCLONE_REMOTE" --s3-no-check-bucket --min-age "${REMOTE_RETENTION_DAYS}d"
    rclone rmdirs "$RCLONE_REMOTE" --s3-no-check-bucket --leave-root || true
else
    echo "[$(date '+%F %T')] ==> RCLONE_REMOTE / R2 belum diset; hanya backup lokal yang dibuat."
fi

# 4. Bersihkan backup lokal yang sudah melewati retensi
find "$BACKUP_DIR" -mindepth 1 -maxdepth 1 -type d -mtime +"$LOCAL_RETENTION_DAYS" -exec rm -rf {} +

echo "[$(date '+%F %T')] ==> Backup selesai: $TARGET"
