#!/bin/sh
# KiberOne shared-hosting backup script (POSIX sh).
# Dumps MySQL database and archives private media into a directory outside public_html.
# Configure via KiberOneYii2/.env or environment:
#   BACKUP_DIR (default: KiberOneYii2/backups)
#   BACKUP_RETENTION_DAYS (default: 14)
#   KIBERONE_YII_ROOT (optional explicit path to KiberOneYii2)
#   MYSQLDUMP_PATH (default: mysqldump)

set -eu
umask 077

log() {
    printf '%s %s\n' "$(date '+%Y-%m-%d %H:%M:%S')" "$*"
}

fail() {
    log "ERROR: $*" >&2
    exit 1
}

opt_escape() {
    printf '%s' "$1" | sed -e 's/\\/\\\\/g' -e 's/"/\\"/g' -e 's/[[:cntrl:]]//g'
}

SCRIPT_DIR=$(CDPATH= cd -- "$(dirname -- "$0")" && pwd)
YII_ROOT=""
if [ -n "${KIBERONE_YII_ROOT:-}" ]; then
    YII_ROOT=$KIBERONE_YII_ROOT
else
    for candidate in "$SCRIPT_DIR/../../KiberOneYii2" "$SCRIPT_DIR/.." "$SCRIPT_DIR/../KiberOneYii2"; do
        if [ -f "$candidate/yii" ]; then
            YII_ROOT=$(CDPATH= cd -- "$candidate" && pwd)
            break
        fi
    done
fi
[ -n "$YII_ROOT" ] || fail "KiberOneYii2 directory not found; set KIBERONE_YII_ROOT."
[ -d "$YII_ROOT" ] || fail "KiberOneYii2 directory does not exist: $YII_ROOT"

ENV_FILE="$YII_ROOT/.env"
if [ -f "$ENV_FILE" ]; then
    while IFS= read -r line || [ -n "$line" ]; do
        line=$(printf '%s' "$line" | sed 's/\r$//')
        line=$(printf '%s' "$line" | sed 's/^[[:space:]]*//;s/[[:space:]]*$//')
        case "$line" in
            ''|\#*) continue ;;
            export\ *) line=${line#export } ;;
        esac
        case "$line" in
            *=*) ;;
            *) continue ;;
        esac
        key=${line%%=*}
        value=${line#*=}
        key=$(printf '%s' "$key" | tr -d '[:space:]')
        case "$key" in
            ''|*[!A-Za-z0-9_]*) continue ;;
        esac
        value=$(printf '%s' "$value" | sed 's/^[[:space:]]*//;s/[[:space:]]*$//')
        case "$value" in
            \"*\") value=${value#\"}; value=${value%\"} ;;
            \'*\') value=${value#\'}; value=${value%\'} ;;
        esac
        export "$key=$value"
    done < "$ENV_FILE"
fi

BACKUP_DIR=${BACKUP_DIR:-"$YII_ROOT/backups"}
BACKUP_RETENTION_DAYS=${BACKUP_RETENTION_DAYS:-14}
case "$BACKUP_RETENTION_DAYS" in
    ''|*[!0-9]*) BACKUP_RETENTION_DAYS=14 ;;
esac
[ "$BACKUP_RETENTION_DAYS" -ge 1 ] || BACKUP_RETENTION_DAYS=14

mkdir -p "$BACKUP_DIR" || fail "Cannot create backup directory: $BACKUP_DIR"

db_host=""
db_port="3306"
db_name=""
db_user=${DB_USERNAME:-}
db_pass=${DB_PASSWORD:-}

if [ -n "${DB_DSN:-}" ]; then
    dsn=${DB_DSN#*:}
    old_ifs=$IFS
    IFS=';'
    for part in $dsn; do
        IFS=$old_ifs
        case "$part" in
            *=*)
                key=${part%%=*}
                value=${part#*=}
                case "$key" in
                    host) db_host=$value ;;
                    port) db_port=$value ;;
                    dbname) db_name=$value ;;
                    unix_socket) db_socket=$value ;;
                esac
                ;;
        esac
        IFS=';'
    done
    IFS=$old_ifs
fi
if [ -z "$db_host" ]; then db_host=${DB_HOST:-localhost}; fi
if [ -z "$db_port" ]; then db_port=${DB_PORT:-3306}; fi
if [ -z "$db_name" ]; then db_name=${DB_NAME:-}; fi
[ -n "$db_name" ] || fail "Database name is not configured (DB_DSN or DB_NAME)."
[ -n "$db_user" ] || fail "Database user is not configured (DB_USERNAME)."

MYSQLDUMP_BIN=${MYSQLDUMP_PATH:-mysqldump}
command -v "$MYSQLDUMP_BIN" >/dev/null 2>&1 || fail "mysqldump not found: $MYSQLDUMP_BIN"

STAMP=$(date '+%Y%m%d-%H%M%S')
TMP_DIR=$(mktemp -d "${TMPDIR:-/tmp}/kiberone-backup.XXXXXX" 2>/dev/null || true)
if [ -z "$TMP_DIR" ]; then
    TMP_DIR="$BACKUP_DIR/.tmp-$STAMP"
    mkdir -p "$TMP_DIR"
fi
CRED_FILE="$TMP_DIR/my.cnf"
cleanup_tmp() {
    rm -rf "$TMP_DIR"
}
trap cleanup_tmp 0 1 2 15

{
    printf '[client]\n'
    printf 'host="%s"\n' "$(opt_escape "$db_host")"
    printf 'port=%s\n' "$db_port"
    if [ -n "${db_socket:-}" ]; then
        printf 'socket="%s"\n' "$(opt_escape "$db_socket")"
    fi
    printf 'user="%s"\n' "$(opt_escape "$db_user")"
    if [ -n "$db_pass" ]; then
        printf 'password="%s"\n' "$(opt_escape "$db_pass")"
    fi
} > "$CRED_FILE"
chmod 600 "$CRED_FILE" 2>/dev/null || true

log "Starting backup: database=$db_name dir=$BACKUP_DIR"

SQL_FILE="$BACKUP_DIR/kiberone-db-$STAMP.sql"
if [ "$(command -v gzip || true)" != "" ]; then
    SQL_FILE="$BACKUP_DIR/kiberone-db-$STAMP.sql.gz"
fi

TMP_SQL="$TMP_DIR/dump.sql"
if ! "$MYSQLDUMP_BIN" \
    --defaults-extra-file="$CRED_FILE" \
    --single-transaction \
    --quick \
    --skip-lock-tables \
    --default-character-set=utf8mb4 \
    "$db_name" > "$TMP_SQL" 2>"$TMP_DIR/mysqldump.err"; then
    fail "mysqldump failed (see mysqldump error output; credentials are not logged)."
fi
[ -s "$TMP_SQL" ] || fail "mysqldump produced an empty file."

if [ "${SQL_FILE##*.}" = "gz" ]; then
    gzip -c "$TMP_SQL" > "$SQL_FILE" || fail "gzip failed."
else
    cp "$TMP_SQL" "$SQL_FILE" || fail "Cannot write database backup."
fi
chmod 600 "$SQL_FILE" 2>/dev/null || true
log "Database backup created: $(basename "$SQL_FILE")"

MEDIA_DIR="$YII_ROOT/backend/runtime/private-media"
MEDIA_STATUS="skipped (directory missing or empty)"
if [ -d "$MEDIA_DIR" ] && [ -n "$(find "$MEDIA_DIR" -type f 2>/dev/null | head -n 1)" ]; then
    command -v tar >/dev/null 2>&1 || fail "tar is required for private media backup."
    MEDIA_FILE="$BACKUP_DIR/kiberone-private-media-$STAMP.tar.gz"
    tar -czf "$MEDIA_FILE" -C "$YII_ROOT/backend/runtime" private-media || fail "tar failed for private media."
    chmod 600 "$MEDIA_FILE" 2>/dev/null || true
    MEDIA_STATUS="$(basename "$MEDIA_FILE")"
    log "Private media backup created: $MEDIA_STATUS"
else
    log "Private media backup skipped: no files in $MEDIA_DIR"
fi

find "$BACKUP_DIR" -maxdepth 1 -type f \
    \( -name 'kiberone-db-*' -o -name 'kiberone-private-media-*' \) \
    -mtime +"$BACKUP_RETENTION_DAYS" -exec rm -f {} \; 2>/dev/null || true

log "Backup completed successfully (retention: ${BACKUP_RETENTION_DAYS} days, media: $MEDIA_STATUS)"
