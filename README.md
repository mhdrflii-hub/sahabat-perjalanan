# Sahabat Perjalanan

Website rental mobil Sahabat Perjalanan untuk operasional pelanggan dan admin.

## Teknologi

- Laravel 13, PHP 8.3, Blade, MySQL
- Vite, JavaScript, CSS, Tailwind CSS 4
- Web Push opsional melalui `minishlink/web-push` 11
- Hosting permanen yang dituju: Hostinger atas nama client (belum di-deploy; lihat `PANDUAN_DEPLOYMENT.md`). Hosting lama tidak dipakai lagi dan kredensialnya tidak disalin.

## Setup lokal

1. Gunakan Laragon dengan PHP 8.3 dan MySQL yang sudah tersedia.
2. Pada checkout bersih, jalankan `composer install` dan `npm ci` terlebih dahulu — perintah `php artisan ...` di langkah berikutnya membutuhkan dependency yang sudah terpasang.
3. Salin `.env.example` ke `.env` hanya untuk instalasi lokal baru. Jangan menimpa `.env` yang sudah ada.
4. Jalankan `php artisan key:generate` hanya untuk instalasi lokal baru yang belum memiliki `APP_KEY`. Jangan mengganti `APP_KEY` atau kredensial environment yang sudah digunakan, dan jangan menyalin `APP_KEY` dari hosting lama.
5. Isi koneksi MySQL lokal di `.env`.
6. Untuk database kosong, jalankan `php artisan migrate --seed`. Untuk database berisi data, buat dan uji backup dahulu; jalankan migration hanya setelah tabel dan koneksi yang dituju dipastikan benar.
7. Jalankan `php artisan storage:link` jika tautan file publik belum tersedia, kemudian `npm run build`.
8. Jalankan `php artisan serve`.

Jangan gunakan `migrate:fresh`, `migrate:refresh`, `db:wipe`, `DROP DATABASE`, atau `TRUNCATE` pada data yang sudah ada. Seeder admin tidak menanam kredensial bawaan; akun admin lama harus dipertahankan.

## Fitur

- Pengajuan booking tanpa akun pelanggan, plus halaman **Lacak Booking** mandiri: pelanggan memasukkan nomor booking dan nomor WhatsApp yang dipakai saat booking untuk melihat status booking dan pembayaran. Detail lengkap hanya terbuka dengan token pemilik booking.
- Validasi ketersediaan dan snapshot harga di server; permintaan booking menahan tanggal sementara untuk pemeriksaan admin.
- Dashboard admin dengan notifikasi database, polling, riwayat, kalender armada bulanan, dan jadwal perawatan.
- Jumlah unit dapat diperbarui melalui form kendaraan. Nilai migration awal adalah `1` sebagai batas aman, bukan klaim jumlah armada aktual; admin harus mencocokkan data fisik.
- FAQ dan persyaratan penyewaan dikelola melalui dashboard dan ditampilkan dari database pada halaman publik.
- Progressive Web App admin dengan halaman offline generik. Halaman, data booking, dan data pelanggan tidak di-cache untuk akses offline.
- Web Push admin opsional. Tanpa VAPID, fitur tetap nonaktif dan notifikasi database tetap berfungsi.
- Sitemap publik, canonical, Open Graph, serta aturan robots untuk area admin, booking, dan endpoint ketersediaan.

Harga armada dan nomor WhatsApp resmi tidak diganti. Harga Driver yang belum tersedia tidak dihitung dari tarif lepas kunci.

## Web Push

Isi `VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY`, dan `VAPID_SUBJECT` pada environment hosting setelah membuat key pair. Jangan mengisi secret di `.env.example`, menyimpan private key ke Git, atau mengirimkannya melalui chat. Notifikasi push hanya berisi informasi umum.

Push belum dinyatakan aktif sebelum konfigurasi VAPID baru di Hostinger, izin browser, dan koneksi HTTPS keluar dari hosting berhasil diuji.

## Pemeriksaan lokal

Test bersifat mandiri pada checkout bersih: setelah `composer install`, `php artisan test` dapat jalan tanpa `.env` (kunci dummy dan locale `id` khusus test ada di `phpunit.xml`) dan tanpa hasil `npm run build` (test memakai `withoutVite`). Kunci dummy test jangan pernah dipakai di hosting mana pun.

```powershell
composer install
php artisan test --compact
vendor/bin/pint --dirty --format agent
npm ci
npm run build
composer validate
composer audit
```

Test konkurensi MySQL di `tests/Concurrency` tidak ikut test biasa di
atas. Konfigurasinya `phpunit.mysql.xml` (ter-track, tanpa secret;
password hanya dari environment `DB_PASSWORD`) dan cara menyiapkan
database test MySQL 8.0 khusus serta menjalankannya ada di
`tests/Concurrency/README.md`. Backup rutin terenkripsi yang aman untuk
cron ada di `scripts/backup-encrypted.sh`; lihat
`PANDUAN_BACKUP_RESTORE.md`.

## Status deployment

Perubahan lokal belum di-deploy ke Hostinger. Di Hostinger semua kredensial dibuat baru — `APP_KEY`, database, akun admin, dan VAPID tidak disalin dari hosting lama. Lihat `PANDUAN_DEPLOYMENT.md` dan `CHECKLIST_PRODUCTION.md`; jangan jalankan migration produksi sebelum backup database dan file dapat dipulihkan.
