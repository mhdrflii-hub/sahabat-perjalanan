#!/usr/bin/env bash
# Backup terenkripsi Sahabat Perjalanan: database MySQL/MariaDB +
# storage/app/private (dokumen KTP/SIM/KK, bukti pembayaran) +
# storage/app/public, dalam satu kali jalan yang aman untuk cron.
#
# Tidak ada password/passphrase plaintext di script ini dan tidak ada
# secret yang dilewatkan sebagai argumen perintah (argumen terlihat di
# daftar proses). Semua kredensial dibaca dari environment proses atau
# dari file kredensial berizin 0600/0400 milik user yang menjalankan
# script:
#
#   BACKUP_ENV_FILE          file KEY=VALUE (0600) berisi konfigurasi di
#                            bawah; satu-satunya yang perlu disebut di
#                            crontab. Default:
#                            $HOME/.config/sahabat-perjalanan/backup.env
#   APP_DIR                  folder aplikasi (berisi storage/app/...)
#   BACKUP_DIR               tujuan backup, DI LUAR folder web publik
#   DB_HOST DB_PORT DB_DATABASE DB_USERNAME
#   DB_PASSWORD_FILE         file 0600 berisi password database saja
#                            (atau DB_PASSWORD dari environment)
#   BACKUP_ENCRYPTION        openssl (default) atau gpg
#   BACKUP_PASSPHRASE_FILE   file 0600 berisi passphrase enkripsi
#                            (wajib untuk openssl dan gpg simetris)
#   BACKUP_GPG_RECIPIENT     bila diisi (mode gpg): enkripsi asimetris ke
#                            public key ini; private key TIDAK perlu ada
#                            di server, jadi server tidak bisa membuka
#                            backup-nya sendiri. Ini pilihan teraman
#                            untuk cron.
#   BACKUP_RETENTION_DAYS    retensi label daily dan label lain
#                            (default 14 hari)
#   BACKUP_WEEKLY_RETENTION_DAYS
#                            retensi label weekly (default 56 hari)
#   BACKUP_MONTHLY_RETENTION_DAYS
#                            retensi label monthly (default 372 hari)
#   BACKUP_KEEP_MINIMUM      jangan pernah menyisakan kurang dari sekian
#                            set terbaru untuk setiap label (default 3)
#                            Label pre-deploy tidak pernah dihapus
#                            otomatis; hapus manual setelah deploy stabil.
#
# Contoh file dan jadwal cron: lihat PANDUAN_BACKUP_RESTORE.md dan
# scripts/backup.env.example. Kegagalan apa pun membuat script keluar
# dengan status non-nol dan tanpa file final baru, supaya cron dapat
# melaporkan kegagalan itu ke admin.
set -euo pipefail
umask 077

label="daily"
dry_run=0

usage() {
    cat <<'EOF'
Pemakaian: backup-encrypted.sh [--label NAMA] [--dry-run]

  --label NAMA   label set backup, mis. pre-deploy (default: daily).
                 Hanya huruf kecil, angka, dan tanda hubung.
  --dry-run      periksa konfigurasi dan kredensial tanpa membuat backup.

Konfigurasi dibaca dari $BACKUP_ENV_FILE (default
$HOME/.config/sahabat-perjalanan/backup.env, wajib 0600/0400) dan/atau
environment proses. Lihat PANDUAN_BACKUP_RESTORE.md.
EOF
}

while [[ $# -gt 0 ]]; do
    case "$1" in
        --label)
            [[ $# -ge 2 ]] || { echo "ERROR: --label butuh nilai" >&2; exit 2; }
            label="$2"
            shift 2
            ;;
        --dry-run)
            dry_run=1
            shift
            ;;
        -h|--help)
            usage
            exit 0
            ;;
        *)
            echo "ERROR: argumen tidak dikenal: $1" >&2
            usage >&2
            exit 2
            ;;
    esac
done

[[ "$label" =~ ^[a-z0-9][a-z0-9-]*$ ]] || {
    echo "ERROR: label hanya boleh huruf kecil, angka, dan tanda hubung" >&2
    exit 2
}

fail() {
    echo "ERROR: $*" >&2
    exit 1
}

# File kredensial wajib milik user ini dan tidak terbaca user lain.
require_private_file() {
    local path="$1" name="$2" perms owner
    [[ -f "$path" ]] || fail "$name tidak ditemukan: $path"
    perms="$(stat -c '%a' "$path" 2>/dev/null || stat -f '%Lp' "$path")"
    case "$perms" in
        600|400) ;;
        *) fail "$name harus berizin 0600 atau 0400 (sekarang 0$perms): $path — jalankan: chmod 600 \"$path\"" ;;
    esac
    owner="$(stat -c '%u' "$path" 2>/dev/null || stat -f '%u' "$path")"
    [[ "$owner" == "$(id -u)" ]] || fail "$name bukan milik user yang menjalankan script: $path"
}

# Kanonisasi path absolut yang mungkin belum ada: setiap komponen
# symlink (termasuk symlink rusak ke folder yang belum ada) diikuti
# dengan readlink, sedangkan . dan .. dinormalisasi setelah resolusi. Ini mencegah
# BACKUP_DIR seperti /link-ke-public/backup atau
# $APP_DIR/public/../public/backup lolos dari pemeriksaan folder publik
# hanya karena bentuk tulisannya berbeda.
canonicalize_absolute_path() {
    local path="$1" component candidate target
    local -a queue=() parts=() target_components=()
    local symlink_count=0

    IFS='/' read -ra queue <<< "$path"
    while [[ "${#queue[@]}" -gt 0 ]]; do
        component="${queue[0]}"
        if [[ "${#queue[@]}" -gt 1 ]]; then
            queue=("${queue[@]:1}")
        else
            queue=()
        fi

        case "$component" in
            ''|'.')
                continue
                ;;
            '..')
                if [[ "${#parts[@]}" -gt 0 ]]; then
                    parts=("${parts[@]:0:${#parts[@]}-1}")
                fi
                continue
                ;;
        esac

        if [[ "${#parts[@]}" -eq 0 ]]; then
            candidate="/$component"
        else
            local IFS='/'
            candidate="/${parts[*]}/$component"
            unset IFS
        fi

        if [[ -L "$candidate" ]]; then
            symlink_count=$((symlink_count + 1))
            if [[ "$symlink_count" -gt 40 ]]; then
                echo "ERROR: terlalu banyak symlink saat menyelesaikan BACKUP_DIR: $path" >&2
                return 1
            fi
            target="$(readlink "$candidate")"
            IFS='/' read -ra target_components <<< "$target"
            case "$target" in
                /*)
                    parts=()
                    ;;
            esac
            if [[ "${#target_components[@]}" -gt 0 ]]; then
                queue=("${target_components[@]}" "${queue[@]+"${queue[@]}"}")
            fi
            continue
        fi

        parts+=("$component")
    done

    if [[ "${#parts[@]}" -eq 0 ]]; then
        printf '/\n'
    else
        local IFS='/'
        printf '/%s\n' "${parts[*]}"
    fi
}

# Baca file konfigurasi KEY=VALUE tanpa mengeksekusinya sebagai shell:
# hanya kunci yang dikenal yang diterima, nilai tidak dievaluasi.
load_env_file() {
    local path="$1" line key value
    while IFS= read -r line || [[ -n "$line" ]]; do
        line="${line%$'\r'}"
        [[ "$line" =~ ^[[:space:]]*(#|$) ]] && continue
        [[ "$line" == *=* ]] || fail "baris tidak valid di $path: bukan KEY=VALUE"
        key="${line%%=*}"
        value="${line#*=}"
        key="${key//[[:space:]]/}"
        # Lepas kutip pembungkus sederhana bila ada.
        if [[ "$value" =~ ^\"(.*)\"$ ]] || [[ "$value" =~ ^\'(.*)\'$ ]]; then
            value="${BASH_REMATCH[1]}"
        fi
        case "$key" in
            APP_DIR|BACKUP_DIR|DB_HOST|DB_PORT|DB_DATABASE|DB_USERNAME|\
            DB_PASSWORD|DB_PASSWORD_FILE|BACKUP_ENCRYPTION|\
            BACKUP_PASSPHRASE_FILE|BACKUP_GPG_RECIPIENT|\
            BACKUP_RETENTION_DAYS|BACKUP_WEEKLY_RETENTION_DAYS|\
            BACKUP_MONTHLY_RETENTION_DAYS|BACKUP_KEEP_MINIMUM)
                # Environment proses menang atas file.
                if [[ -z "${!key:-}" ]]; then
                    printf -v "$key" '%s' "$value"
                fi
                ;;
            *)
                fail "kunci tidak dikenal di $path: $key"
                ;;
        esac
    done < "$path"
}

BACKUP_ENV_FILE="${BACKUP_ENV_FILE:-$HOME/.config/sahabat-perjalanan/backup.env}"
if [[ -f "$BACKUP_ENV_FILE" ]]; then
    require_private_file "$BACKUP_ENV_FILE" "BACKUP_ENV_FILE"
    load_env_file "$BACKUP_ENV_FILE"
fi

APP_DIR="${APP_DIR:-}"
BACKUP_DIR="${BACKUP_DIR:-}"
DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-3306}"
DB_DATABASE="${DB_DATABASE:-}"
DB_USERNAME="${DB_USERNAME:-}"
DB_PASSWORD="${DB_PASSWORD:-}"
DB_PASSWORD_FILE="${DB_PASSWORD_FILE:-}"
BACKUP_ENCRYPTION="${BACKUP_ENCRYPTION:-openssl}"
BACKUP_PASSPHRASE_FILE="${BACKUP_PASSPHRASE_FILE:-}"
BACKUP_GPG_RECIPIENT="${BACKUP_GPG_RECIPIENT:-}"
BACKUP_RETENTION_DAYS="${BACKUP_RETENTION_DAYS:-14}"
BACKUP_WEEKLY_RETENTION_DAYS="${BACKUP_WEEKLY_RETENTION_DAYS:-56}"
BACKUP_MONTHLY_RETENTION_DAYS="${BACKUP_MONTHLY_RETENTION_DAYS:-372}"
BACKUP_KEEP_MINIMUM="${BACKUP_KEEP_MINIMUM:-3}"

[[ -n "$APP_DIR" ]] || fail "APP_DIR belum diisi"
[[ -n "$BACKUP_DIR" ]] || fail "BACKUP_DIR belum diisi"
[[ -n "$DB_DATABASE" ]] || fail "DB_DATABASE belum diisi"
[[ -n "$DB_USERNAME" ]] || fail "DB_USERNAME belum diisi"
[[ "$DB_PORT" =~ ^[0-9]+$ ]] || fail "DB_PORT harus angka"
[[ "$BACKUP_RETENTION_DAYS" =~ ^[0-9]+$ ]] || fail "BACKUP_RETENTION_DAYS harus angka"
[[ "$BACKUP_WEEKLY_RETENTION_DAYS" =~ ^[0-9]+$ ]] || fail "BACKUP_WEEKLY_RETENTION_DAYS harus angka"
[[ "$BACKUP_MONTHLY_RETENTION_DAYS" =~ ^[0-9]+$ ]] || fail "BACKUP_MONTHLY_RETENTION_DAYS harus angka"
[[ "$BACKUP_KEEP_MINIMUM" =~ ^[0-9]+$ ]] || fail "BACKUP_KEEP_MINIMUM harus angka"
[[ -d "$APP_DIR/storage/app/private" ]] || fail "tidak ada $APP_DIR/storage/app/private — APP_DIR salah atau dokumen privat hilang; backup dibatalkan"
[[ -d "$APP_DIR/storage/app/public" ]] || fail "tidak ada $APP_DIR/storage/app/public — APP_DIR salah; backup dibatalkan"

# Backup berisi dokumen privat: tidak boleh tinggal di folder yang
# disajikan web server.
app_real="$(cd "$APP_DIR" && pwd -P)"
case "$BACKUP_DIR" in
    /*) ;;
    *) fail "BACKUP_DIR harus path absolut" ;;
esac
BACKUP_DIR="$(canonicalize_absolute_path "$BACKUP_DIR")"
case "$BACKUP_DIR/" in
    "$app_real/public/"*) fail "BACKUP_DIR tidak boleh di dalam folder publik aplikasi" ;;
esac

if [[ -n "$DB_PASSWORD_FILE" ]]; then
    require_private_file "$DB_PASSWORD_FILE" "DB_PASSWORD_FILE"
    DB_PASSWORD="$(cat "$DB_PASSWORD_FILE")"
fi
[[ -n "$DB_PASSWORD" ]] || fail "password database belum ada: isi DB_PASSWORD_FILE (0600) atau DB_PASSWORD dari environment"

case "$BACKUP_ENCRYPTION" in
    openssl)
        command -v openssl >/dev/null || fail "openssl tidak ditemukan"
        [[ -n "$BACKUP_PASSPHRASE_FILE" ]] || fail "BACKUP_PASSPHRASE_FILE wajib untuk enkripsi openssl"
        require_private_file "$BACKUP_PASSPHRASE_FILE" "BACKUP_PASSPHRASE_FILE"
        [[ -s "$BACKUP_PASSPHRASE_FILE" ]] || fail "BACKUP_PASSPHRASE_FILE kosong"
        ext="enc"
        ;;
    gpg)
        command -v gpg >/dev/null || fail "gpg tidak ditemukan"
        if [[ -z "$BACKUP_GPG_RECIPIENT" ]]; then
            [[ -n "$BACKUP_PASSPHRASE_FILE" ]] || fail "isi BACKUP_GPG_RECIPIENT (asimetris) atau BACKUP_PASSPHRASE_FILE (simetris)"
            require_private_file "$BACKUP_PASSPHRASE_FILE" "BACKUP_PASSPHRASE_FILE"
            [[ -s "$BACKUP_PASSPHRASE_FILE" ]] || fail "BACKUP_PASSPHRASE_FILE kosong"
        fi
        ext="gpg"
        ;;
    *)
        fail "BACKUP_ENCRYPTION harus openssl atau gpg"
        ;;
esac

dump_bin="$(command -v mariadb-dump || command -v mysqldump || true)"
[[ -n "$dump_bin" ]] || fail "mariadb-dump/mysqldump tidak ditemukan"
for tool in tar gzip sha256sum flock find sort; do
    command -v "$tool" >/dev/null || fail "$tool tidak ditemukan"
done

if [[ "$dry_run" -eq 1 ]]; then
    echo "OK: konfigurasi valid (enkripsi=$BACKUP_ENCRYPTION, dump=$dump_bin, tujuan=$BACKUP_DIR, retensi daily=${BACKUP_RETENTION_DAYS} hari, weekly=${BACKUP_WEEKLY_RETENTION_DAYS} hari, monthly=${BACKUP_MONTHLY_RETENTION_DAYS} hari, pre-deploy=manual, minimum simpan=$BACKUP_KEEP_MINIMUM set per label)"
    exit 0
fi

mkdir -p "$BACKUP_DIR"
chmod 700 "$BACKUP_DIR"

# Satu backup dalam satu waktu; cron yang tumpang tindih langsung gagal
# terlihat, bukan saling menimpa.
exec 9>"$BACKUP_DIR/.backup.lock"
flock -n 9 || fail "backup lain sedang berjalan (lock $BACKUP_DIR/.backup.lock)"

work_dir="$(mktemp -d)"
timestamp="$(date +%Y%m%d-%H%M%S)"
base="sahabat-$label-$timestamp"
db_file="$BACKUP_DIR/$base-database.sql.gz.$ext"
storage_file="$BACKUP_DIR/$base-storage.tar.gz.$ext"
manifest_file="$BACKUP_DIR/$base-manifest.txt"
tmp_files=("$db_file.tmp" "$storage_file.tmp" "$manifest_file.tmp")

cleanup() {
    rm -rf "$work_dir"
    rm -f "${tmp_files[@]}"
}
trap cleanup EXIT

# Password database lewat file defaults 0600 di folder sementara 0700,
# bukan argumen --password=... yang terlihat di daftar proses.
# --defaults-extra-file harus argumen pertama client MariaDB/MySQL.
defaults_file="$work_dir/client.cnf"
{
    printf '[client]\n'
    printf 'host=%s\n' "$DB_HOST"
    printf 'port=%s\n' "$DB_PORT"
    printf 'user=%s\n' "$DB_USERNAME"
    printf 'password=%s\n' "$DB_PASSWORD"
} > "$defaults_file"
chmod 600 "$defaults_file"
unset DB_PASSWORD

encrypt() {
    if [[ "$BACKUP_ENCRYPTION" == "openssl" ]]; then
        openssl enc -aes-256-cbc -salt -pbkdf2 -iter 600000 \
            -pass "file:$BACKUP_PASSPHRASE_FILE"
    elif [[ -n "$BACKUP_GPG_RECIPIENT" ]]; then
        gpg --batch --yes --trust-model always \
            --encrypt --recipient "$BACKUP_GPG_RECIPIENT"
    else
        gpg --batch --yes --pinentry-mode loopback \
            --passphrase-file "$BACKUP_PASSPHRASE_FILE" \
            --symmetric --cipher-algo AES256
    fi
}

# Verifikasi hasil enkripsi bisa dibuka lagi dan isinya utuh, sebelum
# file dianggap backup. Mode gpg asimetris memang tidak bisa diverifikasi
# di server (private key tidak ada di sini) — verifikasinya lewat uji
# restore berkala di mesin pemegang private key.
decrypt_check() {
    local file="$1"
    if [[ "$BACKUP_ENCRYPTION" == "openssl" ]]; then
        openssl enc -d -aes-256-cbc -pbkdf2 -iter 600000 \
            -pass "file:$BACKUP_PASSPHRASE_FILE" -in "$file" | gzip -t
    elif [[ -n "$BACKUP_GPG_RECIPIENT" ]]; then
        test -s "$file"
    else
        gpg --batch --yes --pinentry-mode loopback \
            --passphrase-file "$BACKUP_PASSPHRASE_FILE" \
            --decrypt "$file" 2>/dev/null | gzip -t
    fi
}

# Hostinger dapat memakai MariaDB: mariadb-dump/mysqldump MariaDB tidak
# mendukung opsi GTID MySQL --set-gtid-purged. Deteksi binary dan versi
# dulu; jangan memaksa opsi MySQL ke MariaDB.
dump_version="$("$dump_bin" --version)"
gtid_option=()
if [[ "$dump_version" != *[Mm]aria* ]]; then
    gtid_option=(--set-gtid-purged=OFF)
fi

# pipefail wajib: tanpa itu kegagalan dump tertutup keberhasilan
# gzip/enkripsi dan file parsial terlihat seperti backup sukses.
# Tulis ke .tmp dulu, pindahkan hanya setelah semuanya terverifikasi.
"$dump_bin" \
    --defaults-extra-file="$defaults_file" \
    --single-transaction \
    --routines \
    --triggers \
    --events \
    ${gtid_option[@]+"${gtid_option[@]}"} \
    "$DB_DATABASE" | gzip | encrypt > "$db_file.tmp"
test -s "$db_file.tmp"
decrypt_check "$db_file.tmp"

tar -czf - -C "$APP_DIR" storage/app/private storage/app/public \
    | encrypt > "$storage_file.tmp"
test -s "$storage_file.tmp"
decrypt_check "$storage_file.tmp"

commit="tidak diketahui"
if command -v git >/dev/null && git -C "$APP_DIR" rev-parse HEAD >/dev/null 2>&1; then
    commit="$(git -C "$APP_DIR" rev-parse HEAD)"
fi
private_count="$(find "$APP_DIR/storage/app/private" -type f | wc -l | tr -d ' ')"
public_count="$(find "$APP_DIR/storage/app/public" -type f | wc -l | tr -d ' ')"

# Manifest hanya metadata operasional: tanpa secret dan tanpa nama
# file dokumen pelanggan.
{
    printf 'waktu=%s\n' "$timestamp"
    printf 'label=%s\n' "$label"
    printf 'database=%s\n' "$DB_DATABASE"
    printf 'commit=%s\n' "$commit"
    printf 'enkripsi=%s\n' "$BACKUP_ENCRYPTION"
    printf 'file_database=%s\n' "$(basename "$db_file")"
    printf 'file_storage=%s\n' "$(basename "$storage_file")"
    printf 'jumlah_file_privat=%s\n' "$private_count"
    printf 'jumlah_file_publik=%s\n' "$public_count"
} > "$manifest_file.tmp"

mv "$db_file.tmp" "$db_file"
mv "$storage_file.tmp" "$storage_file"
mv "$manifest_file.tmp" "$manifest_file"
chmod 600 "$db_file" "$storage_file" "$manifest_file"
(
    cd "$BACKUP_DIR"
    sha256sum "$(basename "$db_file")" > "$(basename "$db_file").sha256"
    sha256sum "$(basename "$storage_file")" > "$(basename "$storage_file").sha256"
    chmod 600 "$(basename "$db_file").sha256" "$(basename "$storage_file").sha256"
)

# Retensi per label: hapus set (database + storage + manifest +
# checksum) yang lebih tua dari batas labelnya sendiri, tetapi selalu
# sisakan BACKUP_KEEP_MINIMUM set terbaru untuk label itu. Set weekly,
# monthly, dan pre-deploy tidak ikut terhapus oleh retensi daily;
# pre-deploy tidak pernah dihapus otomatis dan hanya dibersihkan manual
# setelah deploy dinyatakan stabil.
mapfile -t manifests < <(
    find "$BACKUP_DIR" -maxdepth 1 -name 'sahabat-*-manifest.txt' -printf '%T@ %p\n' \
        | sort -rn | cut -d' ' -f2-
)
now_epoch="$(date +%s)"
declare -A label_counts=()
for manifest in "${manifests[@]+"${manifests[@]}"}"; do
    manifest_name="$(basename "$manifest")"
    if [[ "$manifest_name" =~ ^sahabat-(.+)-[0-9]{8}-[0-9]{6}-manifest\.txt$ ]]; then
        set_label="${BASH_REMATCH[1]}"
    else
        continue
    fi

    label_counts["$set_label"]=$(( ${label_counts["$set_label"]:-0} + 1 ))

    case "$set_label" in
        pre-deploy)
            continue
            ;;
        weekly)
            retention_days="$BACKUP_WEEKLY_RETENTION_DAYS"
            ;;
        monthly)
            retention_days="$BACKUP_MONTHLY_RETENTION_DAYS"
            ;;
        *)
            retention_days="$BACKUP_RETENTION_DAYS"
            ;;
    esac

    [[ "${label_counts["$set_label"]}" -gt "$BACKUP_KEEP_MINIMUM" ]] || continue
    cutoff_epoch=$((now_epoch - retention_days * 86400))
    mtime="$(stat -c '%Y' "$manifest" 2>/dev/null || stat -f '%m' "$manifest")"
    [[ "$mtime" -lt "$cutoff_epoch" ]] || continue
    set_base="${manifest%-manifest.txt}"
    rm -f "$set_base"-database.sql.gz.* "$set_base"-storage.tar.gz.* "$manifest"
done

echo "OK: backup $base selesai di $BACKUP_DIR (database + storage terenkripsi, checksum tercatat)"
