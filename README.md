# Sahabat Perjalanan

Website rental mobil Sahabat Perjalanan untuk operasional pelanggan dan admin.

## Teknologi

- Laravel 13, PHP 8.3, Blade, MySQL
- Vite, JavaScript, CSS, Tailwind CSS 4
- Web Push opsional melalui `minishlink/web-push` 11
- Aplikasi produksi yang dipertahankan: `https://sahabat-perjalanan.wasmer.app/`

## Setup lokal

1. Gunakan Laragon dengan PHP 8.3 dan MySQL yang sudah tersedia.
2. Salin `.env.example` ke `.env` hanya untuk instalasi lokal baru. Jangan menimpa `.env` yang sudah ada.
3. Isi koneksi MySQL lokal. Jangan mengganti `APP_KEY` atau kredensial environment yang sudah digunakan.
4. Pada checkout bersih, jalankan `composer install` dan `npm ci`.
5. Jalankan `php artisan key:generate` hanya untuk instalasi lokal baru yang belum memiliki `APP_KEY`.
6. Untuk database kosong, jalankan `php artisan migrate --seed`. Untuk database berisi data, buat dan uji backup dahulu; jalankan migration hanya setelah tabel dan koneksi yang dituju dipastikan benar.
7. Jalankan `php artisan storage:link` jika tautan file publik belum tersedia, kemudian `npm run build`.
8. Jalankan `php artisan serve`.

Jangan gunakan `migrate:fresh`, `migrate:refresh`, `db:wipe`, `DROP DATABASE`, atau `TRUNCATE` pada data yang sudah ada. Seeder admin tidak menanam kredensial bawaan; akun admin lama harus dipertahankan.

## Fitur

- Pengajuan booking tanpa akun pelanggan dan tanpa halaman pelacakan mandiri. Token internal yang diperlukan alur pembayaran tetap terpisah dari tampilan pelanggan.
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

Push belum dinyatakan aktif untuk Wasmer sebelum konfigurasi VAPID, izin browser, dan koneksi HTTPS keluar dari hosting berhasil diuji.

## Pemeriksaan lokal

```powershell
php artisan test --compact
vendor/bin/pint --dirty --format agent
npm run build
composer validate
composer audit
```

## Status deployment

Perubahan lokal belum di-deploy ke Wasmer. Koneksi dan backup database produksi belum tervalidasi, dan konfigurasi/alat deployment Wasmer tidak tersedia pada workspace ini. Lihat `PANDUAN_DEPLOYMENT.md`; jangan jalankan migration produksi sebelum backup database dan file dapat dipulihkan.
