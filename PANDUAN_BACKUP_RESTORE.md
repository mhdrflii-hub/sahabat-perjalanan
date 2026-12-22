# Panduan Backup dan Restore

## Yang perlu dicadangkan

- Database MySQL lengkap: booking, pembayaran, akun admin, harga, FAQ, persyaratan, dan pengaturan.
- `storage/app/public` untuk file publik yang dikelola aplikasi, termasuk foto armada yang di-upload.
- `storage/app/private` untuk bukti pembayaran yang tidak boleh dipublikasikan.
- File gambar/logo existing dalam `public/images` dan konfigurasi environment yang disimpan secara aman di luar Git.

Backup `.env` harus dienkripsi dan dibatasi aksesnya. Jangan mengirim file tersebut melalui chat atau menyimpan salinannya di repository.

## Membuat backup MySQL dari PowerShell

Jalankan `mysqldump` dari Laragon atau instalasi MySQL yang benar. Simpan backup di luar folder repository dan web root.

```powershell
$backupDirectory = 'D:\secure-backups\sahabat-perjalanan'
New-Item -ItemType Directory -Force -Path $backupDirectory | Out-Null
$timestamp = Get-Date -Format 'yyyyMMdd-HHmmss'
$backupFile = Join-Path $backupDirectory "sahabat-perjalanan-$timestamp.sql"

$dbHost = Read-Host 'Host database'
$dbName = Read-Host 'Nama database'
$dbUser = Read-Host 'User database'

mysqldump --host="$dbHost" --user="$dbUser" --password --single-transaction --routines --triggers --databases "$dbName" --result-file="$backupFile"
if ($LASTEXITCODE -ne 0) {
    throw 'Backup database gagal; jangan lanjutkan deployment.'
}
Get-Item $backupFile | Select-Object FullName, Length, LastWriteTime
```

`mysqldump` meminta password secara interaktif. Jangan menambahkan password sebagai argumen command line. Verifikasi ukuran file, akses baca, dan checksum sesuai kebijakan penyimpanan organisasi.

Salin kedua folder storage di atas menggunakan alat backup yang mempertahankan struktur dan metadata. Catat waktu backup, aplikasi, database, serta lokasi penyimpanan tanpa mencantumkan secret.

## Uji restore

1. Pulihkan SQL ke database terisolasi, bukan database produksi.
2. Pulihkan file ke folder uji yang terpisah.
3. Hubungkan aplikasi lokal/staging ke salinan tersebut tanpa mengubah `.env` produksi.
4. Verifikasi jumlah record, akun admin, harga, gambar, dan bukti pembayaran yang memang ada.
5. Uji homepage, login admin, detail kendaraan, dan riwayat booking.
6. Catat hasil, waktu, dan checksum backup.

Jangan menimpa database atau file produksi untuk melakukan uji restore. Restore ke produksi hanya setelah persetujuan pemilik data dan prosedur perubahan disetujui.
