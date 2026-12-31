# Panduan Backup dan Restore

Backup yang belum pernah diuji restore belum boleh dianggap aman. Panduan ini membedakan backup rutin, uji restore terisolasi, dan restore produksi.

## Yang wajib dicadangkan

- Database MySQL/MariaDB lengkap: booking, pembayaran, pelanggan, akun admin, armada/harga, FAQ, persyaratan, pengaturan, activity log, dan subscription push.
- `storage/app/private` — **dokumen privat pelanggan (KTP/SIM/KK), bukti pembayaran, dan file privat lain**. Folder ini tidak boleh publik, tidak boleh ikut Git, dan backup-nya wajib terenkripsi dengan akses paling terbatas.
- `storage/app/public` — foto armada dan file publik yang di-upload admin.
- `public/images` existing bila gambar bawaan diubah di server dan belum ada di Git.
- `.env` produksi disimpan terpisah, terenkripsi, di luar Git dan di luar folder web. `APP_KEY` di dalamnya diperlukan untuk membaca data terenkripsi/subscription push hasil restore; jangan membuat `APP_KEY` baru untuk backup lama.
- Catatan versi kode/commit yang berjalan saat backup dibuat, supaya restore memakai kode yang cocok dengan skema database.

Yang tidak perlu dibackup sebagai data: `vendor/`, `node_modules/`, `public/build/`, `storage/framework/cache`, `storage/framework/sessions`, `storage/framework/views`, dan log lama. Semua itu bisa dibuat ulang dari kode/dependency.

## Jadwal backup rutin dan retensi

Jadwal minimum yang disarankan untuk operasional rental:

- **Harian:** database + `storage/app/private` + `storage/app/public`, di luar jam ramai. Simpan 14 backup harian terakhir.
- **Mingguan:** salinan penuh yang sama ke penyimpanan terpisah/offsite. Simpan 8 backup mingguan terakhir.
- **Bulanan:** satu salinan arsip terenkripsi. Simpan 12 backup bulanan terakhir, kecuali kebijakan privasi pemilik data mewajibkan lebih singkat.
- **Sebelum deploy/migration/restore:** backup khusus diberi label `pre-deploy`, disimpan sampai deploy dinyatakan stabil dan backup harian berikutnya berhasil.
- **Uji restore:** minimal sebulan sekali, dan setiap kali prosedur backup/hosting berubah.

Retensi adalah batas maksimum, bukan alasan menyimpan dokumen KTP/SIM/KK selamanya. Bila pemilik data menetapkan masa simpan lebih singkat, ikuti yang lebih singkat dan hapus backup lama secara aman. Kegagalan backup harian harus terlihat/dilaporkan ke admin, bukan diam sampai dibutuhkan.

Simpan minimal satu salinan di luar server Hostinger dan di akun/penyimpanan berbeda dari produksi. Enkripsi backup database dan terutama `storage/app/private`; kunci enkripsi disimpan terpisah dari file backup. Jangan mengirim backup, `.env`, dokumen pelanggan, atau password database lewat chat.

## Membuat backup database

Jangan memakai `--databases` untuk backup rutin: hasil restore-nya memaksa nama database lama dan menyulitkan uji restore ke database terisolasi bernama berbeda. Dump isi satu database saja, lalu restore dapat diarahkan ke database tujuan mana pun.

Contoh Linux/SSH Hostinger (password diminta interaktif, jangan ditulis sebagai argumen):

```bash
set -euo pipefail
mkdir -p "$HOME/secure-backups/sahabat-perjalanan"
timestamp="$(date +%Y%m%d-%H%M%S)"
backup_file="$HOME/secure-backups/sahabat-perjalanan/database-$timestamp.sql.gz"
backup_tmp="$backup_file.tmp"
trap 'rm -f "$backup_tmp"' ERR

# Hostinger dapat memakai MariaDB: mariadb-dump/mysqldump MariaDB tidak
# mendukung opsi GTID MySQL --set-gtid-purged. Deteksi binary dan versi
# dulu; jangan memaksa opsi MySQL ke MariaDB.
dump_bin="$(command -v mariadb-dump || command -v mysqldump)"
dump_version="$($dump_bin --version)"
gtid_option=()
if [[ "$dump_version" != *[Mm]aria* ]]; then
  gtid_option=(--set-gtid-purged=OFF)
fi

# pipefail wajib: tanpa itu kegagalan dump tertutup keberhasilan gzip
# dan file parsial terlihat seperti backup sukses. Tulis ke .tmp dulu,
# pindahkan hanya setelah dump+gzip+uji gzip semuanya berhasil.
"$dump_bin" \
  --host="$DB_HOST" \
  --user="$DB_USERNAME" \
  --password \
  --single-transaction \
  --routines \
  --triggers \
  --events \
  ${gtid_option[@]+"${gtid_option[@]}"} \
  "$DB_DATABASE" | gzip > "$backup_tmp"

test -s "$backup_tmp"
gzip -t "$backup_tmp"
mv "$backup_tmp" "$backup_file"
trap - ERR
sha256sum "$backup_file" > "$backup_file.sha256"
```

Isi `$DB_HOST`, `$DB_USERNAME`, dan `$DB_DATABASE` dari panel/environment server tanpa menulis password di script atau riwayat shell. Script di atas memakai `set -euo pipefail`, file `.tmp`, dan `gzip -t`: bila dump/gzip gagal, perintah keluar dengan status gagal, file `.tmp` dihapus trap, dan tidak ada file backup final/checksum baru — backup hari itu wajib dianggap dan dilaporkan gagal, bukan sukses. Cron yang menjalankan script ini harus meneruskan status gagal itu ke notifikasi admin.

Contoh PowerShell/Laragon:

```powershell
$backupDirectory = 'D:\secure-backups\sahabat-perjalanan'
New-Item -ItemType Directory -Force -Path $backupDirectory | Out-Null
$timestamp = Get-Date -Format 'yyyyMMdd-HHmmss'
$backupFile = Join-Path $backupDirectory "database-$timestamp.sql"

$dbHost = Read-Host 'Host database'
$dbName = Read-Host 'Nama database'
$dbUser = Read-Host 'User database'

$dumpBin = (Get-Command mariadb-dump -ErrorAction SilentlyContinue)?.Source ?? (Get-Command mysqldump).Source
$dumpVersion = & $dumpBin --version
$gtidOption = if ($dumpVersion -match 'Maria') { @() } else { @('--set-gtid-purged=OFF') }
& $dumpBin --host="$dbHost" --user="$dbUser" --password --single-transaction --routines --triggers --events @gtidOption --result-file="$backupFile" "$dbName"
if ($LASTEXITCODE -ne 0) {
    throw 'Backup database gagal; jangan lanjutkan deployment.'
}
Get-FileHash $backupFile -Algorithm SHA256
Get-Item $backupFile | Select-Object FullName, Length, LastWriteTime
```

## Membuat backup file

Cadangkan struktur folder persis seperti aslinya, termasuk dokumen privat:

```bash
set -euo pipefail
timestamp="$(date +%Y%m%d-%H%M%S)"
tar -czf "$HOME/secure-backups/sahabat-perjalanan/storage-$timestamp.tar.gz" \
  storage/app/private \
  storage/app/public
sha256sum "$HOME/secure-backups/sahabat-perjalanan/storage-$timestamp.tar.gz" \
  > "$HOME/secure-backups/sahabat-perjalanan/storage-$timestamp.tar.gz.sha256"
```

Setelah backup dibuat, verifikasi ukuran tidak nol, checksum tercatat, arsip bisa didaftar isinya, dan salinan offsite benar-benar sampai. Catat waktu, commit kode, nama database sumber, jumlah file privat/publik, dan lokasi backup tanpa mencantumkan secret atau isi dokumen pelanggan.

## Uji restore yang benar-benar terisolasi

Uji restore tidak boleh menyentuh produksi sama sekali:

1. Buat **database uji baru** dengan nama dan user berbeda dari produksi. Jangan restore ke database produksi, database preview yang dipakai pelanggan, atau database yang masih terhubung ke aplikasi aktif.
2. Buat **folder aplikasi uji terpisah** di luar folder produksi, dari commit kode yang sama dengan backup. Document root/subdomain uji tidak boleh publik; batasi dengan autentikasi/IP allowlist atau jalankan hanya lokal.
3. Pulihkan database ke database uji:

   ```bash
   set -euo pipefail
   mysql_bin="$(command -v mariadb || command -v mysql)"
   gzip -dc database-YYYYMMDD-HHMMSS.sql.gz | "$mysql_bin" --host="$TEST_DB_HOST" --user="$TEST_DB_USERNAME" --password "$TEST_DB_DATABASE"
   ```

   `pipefail` di sini juga wajib agar kegagalan `gzip -dc` (file rusak/terpotong) tidak tertutup status client database.

4. Pulihkan `storage/app/private` dan `storage/app/public` hanya ke folder aplikasi uji. Pastikan symlink `public/storage` aplikasi uji menunjuk folder uji, bukan folder produksi.
5. Buat `.env` uji dari salinan terenkripsi, lalu ubah minimal: `APP_ENV=local`/`staging`, `APP_URL` alamat uji, `DB_*` database uji, `SESSION_SECURE_COOKIE` sesuai skema uji, `QUEUE_CONNECTION=sync`, mailer log/nonaktif, dan kredensial layanan eksternal dinonaktifkan. Pertahankan `APP_KEY` dari backup bila menguji data terenkripsi; jangan menjalankan `key:generate` pada salinan restore.
6. Matikan cron/scheduler, Web Push, email keluar, dan integrasi pembayaran pada lingkungan uji agar restore tidak mengirim notifikasi atau mengubah data eksternal.
7. Jalankan `php artisan optimize:clear`, periksa izin `storage/` dan `bootstrap/cache/` folder uji, lalu verifikasi:
   - jumlah booking, pembayaran, pelanggan, armada, dan akun admin masuk akal;
   - login admin berhasil;
   - beranda, armada, detail kendaraan, Lacak Booking, dan dashboard terbuka;
   - foto armada tampil;
   - dokumen KTP/SIM/KK dan bukti pembayaran yang memang ada bisa dibuka hanya oleh admin login;
   - harga Alphard/Hiace dan tarif armada sesuai data backup;
   - tidak ada error 500 di log uji.
8. Catat tanggal uji, file backup, checksum, commit kode, hasil verifikasi, dan masalah yang ditemukan.
9. Setelah selesai, hapus database uji, folder uji, `.env` uji, dan salinan dokumen privat hasil uji secara aman. Lingkungan uji berisi data pribadi asli tidak boleh dibiarkan hidup.

## Restore ke produksi

Restore produksi hanya setelah persetujuan pemilik data dan prosedur perubahan disetujui:

1. Aktifkan maintenance mode dengan secret bypass seperti `PANDUAN_DEPLOYMENT.md`.
2. Buat backup kondisi produksi saat ini terlebih dahulu, walaupun kondisinya rusak, agar jalan kembali tetap ada.
3. Verifikasi checksum backup yang akan dipulihkan dan pastikan uji restore terisolasi dari backup yang sama/terbaru sudah lulus.
4. Restore database ke database produksi tujuan atau, lebih aman, ke database baru lalu arahkan `DB_DATABASE` ke database baru setelah verifikasi. Jangan menimpa database lama sebelum salinan pengganti terbukti bisa dipakai.
5. Pulihkan `storage/app/private` dan `storage/app/public` ke folder produksi, periksa kepemilikan/izin tulis, dan pastikan `public/storage` adalah symlink yang benar.
6. Pertahankan `.env`/`APP_KEY` yang cocok dengan backup. Jangan menjalankan `key:generate` pada situs hasil restore yang sudah berjalan.
7. Jalankan `php artisan optimize:clear`, migration forward hanya bila versi kode memang lebih baru dari backup, lalu `php artisan config:cache` dan `php artisan view:cache` setelah environment final.
8. Smoke-test selagi maintenance aktif: login admin, booking, Lacak Booking, pembayaran, dokumen privat, foto armada, unduh CSV, dan log.
9. Jalankan `php artisan up` hanya setelah smoke-test lulus. Simpan backup pra-restore sampai operasional dinyatakan stabil.

Jangan menimpa database atau file produksi untuk melakukan uji restore.
