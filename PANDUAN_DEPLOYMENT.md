# Panduan Deployment Hostinger

## Target dan status

Target hosting permanen adalah **Hostinger** atas nama pemilik usaha/client, dengan domain dan paket yang dibeli client sendiri. Hosting lama (Wasmer) **tidak** dipakai lagi dan URL lamanya tidak dipertahankan sebagai alamat produksi.

**Status saat dokumen diperbarui: belum di-deploy ke Hostinger.** Dokumen ini bukan bukti deployment sudah terjadi.

## Kredensial: semuanya baru

Environment lama tidak boleh disalin ke Hostinger. Buat nilai baru untuk semuanya, diisi langsung oleh pemilik/admin di panel Hostinger atau file `.env` server — jangan lewat chat, jangan di-commit:

- `APP_KEY` baru: jalankan `php artisan key:generate` **sekali saja** pada instalasi Hostinger pertama yang `.env`-nya masih kosong dan belum pernah melayani pengguna. **Jangan mempertahankan/menyalin `APP_KEY` dari Wasmer lama**. Pada situs yang sudah berjalan, **jangan pernah mengulang `key:generate`** dan jangan membuat ulang `.env` dari `.env.example`: session, cookie, data terenkripsi, dan subscription Web Push lama tidak akan terbaca. Bila `APP_KEY` ternyata kosong pada situs yang sudah berjalan, berhenti dan pulihkan nilai aslinya dari backup `.env` terenkripsi; jangan membuat kunci pengganti diam-diam.
- Database baru di Hostinger dengan nama, user, dan password baru; isi `DB_*` dari database itu.
- Akun admin dibuat baru dengan password baru (seeder admin membaca `ADMIN_NAME`/`ADMIN_EMAIL`/`ADMIN_PASSWORD` dari environment saat dijalankan; hapus `ADMIN_PASSWORD` dari `.env` setelah akun dibuat). Password admin lama tidak dipakai ulang.
- Pasangan kunci VAPID baru bila Web Push diaktifkan (lihat `PANDUAN_NOTIFIKASI.md`); private key lama tidak disalin.
- Kredensial lain yang pernah ada di environment lama (token/API key apa pun) dianggap tidak aman dipakai ulang; buat yang baru bila masih dibutuhkan.

Nilai rahasia tidak pernah ditulis di dokumen ini, `.env.example`, Git, atau chat.

## Prasyarat wajib

- Akun Hostinger dan domain atas nama client; akses panel hanya untuk pemilik/admin yang ditunjuk.
- PHP 8.3 atau lebih baru dengan ekstensi yang dibutuhkan dependency (termasuk GD untuk pemrosesan foto armada); document root domain diarahkan ke folder `public/` aplikasi.
- HTTPS aktif untuk domain (sertifikat terpasang) sebelum situs dibuka ke pelanggan; Web Push dan PWA admin memerlukannya.
- Backup database dan file (`storage/app/public`, `storage/app/private`) dari sumber data yang akan dipindahkan, dan restore sudah diuji ke tempat terisolasi sebelum data produksi disentuh. Bila mulai dari database kosong, seeder armada/harga harus ditinjau isinya terhadap data client yang berlaku sebelum dijalankan.
- Scheduler/cron Hostinger dapat menjalankan `php artisan schedule:run` setiap menit agar hold booking kedaluwarsa diproses sesuai jadwal.

## Dependency, build, dan izin folder

Kode saja tidak cukup; tiga hal ini wajib beres sebelum situs dibuka:

1. **Dependency PHP** — jalankan di server (SSH/terminal Hostinger) dari folder aplikasi:

   ```bash
   composer install --no-dev --optimize-autoloader
   ```

   Gunakan `composer install` (mengikuti `composer.lock`), **bukan** `composer update`. Bila paket Hostinger tidak menyediakan Composer/SSH, jalankan perintah yang sama di lokal dengan versi PHP yang sama dengan server, lalu unggah folder `vendor/` hasilnya bersama kode. Tanpa `vendor/` yang sesuai, aplikasi error 500.
2. **Aset frontend** — di lokal jalankan:

   ```bash
   npm ci
   npm run build
   ```

   Unggah hasil build di `public/build/` bersama kode. `node_modules/` tidak perlu diunggah dan Node tidak perlu ada di server produksi.
3. **Izin tulis** — user web server harus bisa menulis folder `storage/` (termasuk `storage/app/private`, `storage/framework/*`, `storage/logs`) dan `bootstrap/cache/`. Di server Linux:

   ```bash
   find storage bootstrap/cache -type d -exec chmod 775 {} +
   find storage bootstrap/cache -type f -exec chmod 664 {} +
   ```

   Sesuaikan kepemilikan (owner/group) dengan user PHP/web server Hostinger bila panel memintanya. Jangan memakai `chmod 777`. Gejala izin salah: error 500 saat login/session, upload foto/dokumen gagal, atau log tidak tertulis.

## Pilih jalur database: kosong atau restore

### A. Database kosong (instalasi baru)

1. Buat database/user/password baru, isi `DB_*`, lalu `php artisan migrate --force`.
2. Tinjau isi `DatabaseSeeder` terhadap data client yang berlaku. Bila sesuai, jalankan `php artisan db:seed --force` **hanya pada database kosong ini** untuk armada, kategori, FAQ/persyaratan, dan pengaturan awal.
3. Periksa Pengaturan admin: WhatsApp bisnis, alamat, email, dan jam operasional harus terisi. Nilai bawaan settings berasal dari `config/business.php`; bila masih kosong/salah, betulkan di menu Pengaturan sebelum situs dibuka.
4. Buat/perbarui admin dengan `AdminUserSeeder` seperti langkah rilis di bawah, lalu hapus `ADMIN_PASSWORD` dari environment.

### B. Restore dari backup (database berisi data)

1. Restore backup database dan file `storage/app/public` + `storage/app/private` ke tempat terisolasi dulu, uji login/booking/dokumen, baru restore ke produksi saat maintenance mode aktif.
2. **Jangan** menjalankan `DatabaseSeeder`/`db:seed` umum. Jalankan hanya `php artisan migrate --force`, lalu `AdminUserSeeder` bila akun admin memang perlu dibuat/direset.
3. Migration susulan memasang unique WhatsApp pelanggan hanya bila duplikat sudah dibersihkan. Bila menu Data Pelanggan menampilkan peringatan duplikat, gabungkan/hapus duplikatnya, lalu jalankan perintah yang bisa diulang `php artisan customers:ensure-whatsapp-unique` sampai berhasil — tidak perlu menunggu migration/deploy berikutnya.
4. Periksa WhatsApp/alamat/email/jam di Pengaturan hasil restore; jangan menimpa nilai client dengan bawaan.

## Proxy, maintenance mode, dan scheduler

- `TRUSTED_PROXIES`: kosongkan bila aplikasi menerima koneksi langsung. Isi hanya IP/CIDR proxy Hostinger/Cloudflare yang benar-benar berada di depan aplikasi, dipisah koma. **Jangan isi `*`** karena header `X-Forwarded-For` klien bisa dipalsukan dan throttle login/booking jadi tidak berguna. Setelah mengubahnya jalankan `php artisan optimize:clear`, lalu bila config cache dipakai ulangi `php artisan config:cache` dan `php artisan view:cache`, kemudian uji IP tercatat dan login. Nilai ini tetap berlaku setelah `config:cache` (tersimpan di config cache dan dibaca cadangan langsung dari `.env` oleh bootstrap); nilai `*` selalu diabaikan.
- Maintenance mode wajib memakai secret bypass agar smoke-test bisa dilakukan sebelum situs dibuka: buat secret acak panjang baru setiap deploy (jangan di-commit/dikirim lewat chat), jalankan `php artisan down --retry=60 --secret="<secret-acak>"`, lalu buka `https://domain-final/<secret-acak>` sekali di browser admin untuk memasang cookie bypass. Pelanggan tetap melihat halaman maintenance; admin yang memegang secret bisa smoke-test. Setelah lulus jalankan `php artisan up`. Jangan tinggalkan situs dalam maintenance mode dan jangan memakai ulang secret deploy sebelumnya.
- Cron `php artisan schedule:run` setiap menit wajib: hold booking kedaluwarsa, pruning activity log lama, dan subscription push basi berjalan dari scheduler.
- `QUEUE_CONNECTION=sync` wajib di Hostinger: tidak ada queue worker tetap, dan push booking dikirim sync setelah response pelanggan selesai. Jangan mengganti ke `database` kecuali cron `php artisan queue:work --stop-when-empty` benar-benar berjalan tiap menit; tanpa worker itu push hanya mengantre dan tidak pernah terkirim.

## Urutan rilis aman

Urutan di bawah membedakan instalasi pertama dari update situs yang sudah berjalan. Jangan mencampur keduanya.

### Persiapan sebelum menyentuh server

1. Tinjau diff; pastikan tidak ada `.env`, backup, credential, `storage/app/private`, atau perubahan data tak disengaja ikut terunggah.
2. Jalankan test, Pint, `composer audit`, `composer install --no-dev --optimize-autoloader` (atau siapkan `vendor/` dari lokal dengan PHP yang sama), dan `npm ci` lalu `npm run build` di lokal. Test bersifat mandiri (tanpa `.env` dan tanpa hasil build) — lihat bagian Pemeriksaan lokal di `README.md`.
3. Buat backup database + `storage/app/public` + `storage/app/private` terbaru dan pastikan file backup terbaca/checksum-nya cocok (lihat `PANDUAN_BACKUP_RESTORE.md`). Deploy tanpa backup yang terverifikasi tidak boleh dilanjutkan.

### Maintenance, unggah, izin folder, dan cache

4. Bila situs sudah pernah dibuka, aktifkan maintenance mode **sebelum** unggah/migration dengan secret bypass baru:

   ```bash
   php artisan down --retry=60 --secret="<secret-acak>"
   ```

   Buka `https://domain-final/<secret-acak>` sekali di browser admin untuk memasang cookie bypass. Pelanggan melihat halaman maintenance, admin bisa smoke-test nanti.
5. Unggah kode, `vendor/` (bila Composer tidak dijalankan di server), dan hasil `npm run build` di `public/build/`. **Jangan menimpa** `.env` server, `storage/app/public`, `storage/app/private`, atau folder `storage/` berisi data. Jangan mengunggah `.env` lokal, `node_modules/`, atau backup.
6. Segera setelah unggah, sebelum perintah Artisan lain yang menulis cache/session/log, pastikan izin tulis `storage/` dan `bootstrap/cache/` benar (lihat bagian izin folder di atas). Folder cache hasil unggahan dari lokal tidak boleh membuat server gagal menulis.
7. Bersihkan cache lama **sebelum** membaca environment/menjalankan migration, supaya `.env` atau kode lama tidak terbaca dari config cache basi:

   ```bash
   php artisan optimize:clear
   ```

   Bila perintah ini gagal karena izin folder, betulkan izinnya dulu; jangan lanjut migration.

### Environment: instalasi pertama vs situs berjalan

8. **Instalasi pertama saja:** buat `.env` di server dari `.env.example`: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` domain HTTPS final, `APP_LOCALE=id`, `SESSION_SECURE_COOKIE=true` (wajib setelah HTTPS aktif; jangan aktifkan di lokal HTTP karena login akan gagal), `QUEUE_CONNECTION=sync`, koneksi database Hostinger yang baru, batas hold booking bila perlu diubah, lalu `php artisan key:generate` **sekali** untuk `APP_KEY` baru (bukan dari hosting lama). Setelah itu jalankan `php artisan optimize:clear` lagi.
9. **Situs yang sudah berjalan:** pertahankan `.env` dan `APP_KEY` yang ada. Ubah hanya variabel yang memang direncanakan, catat perubahannya tanpa menulis nilai rahasia, lalu `php artisan optimize:clear`. **Jangan** menjalankan `key:generate`, jangan mengganti `APP_KEY`, dan jangan menyalin `.env.example` menimpa `.env` produksi.

### Migration, admin, storage link, dan cache produksi

10. Jalankan hanya migration forward setelah koneksi database, izin folder, cache bersih, dan backup terverifikasi:

    ```bash
    php artisan migrate --force
    ```

    Jangan jalankan `migrate:fresh`, `migrate:refresh`, `db:wipe`, `DROP DATABASE`, atau `TRUNCATE` pada database berisi data.
11. Buat akun admin baru hanya bila memang perlu, dengan `ADMIN_NAME`/`ADMIN_EMAIL`/`ADMIN_PASSWORD` di environment server, lalu jalankan **seeder admin saja**:

    ```bash
    php artisan db:seed --class=AdminUserSeeder --force
    ```

    Seeder ini **gagal keras** bila `ADMIN_EMAIL`/`ADMIN_PASSWORD` kosong, email tidak valid, atau password kurang dari 12 karakter; kegagalan itu berarti akun admin belum dibuat dan deploy belum boleh dinyatakan selesai. Pembuatan, promosi, dan reset password admin lewat seeder dicatat ke audit trail (Aktivitas admin) tanpa email/password mentah. Reset/promosi juga mencabut session, `remember_token`, dan subscription push lama akun itu, dan **gagal keras sebelum akun diubah bila `SESSION_DRIVER` bukan `database`** karena pencabutan session tidak dapat dibuktikan pada driver lain; pastikan `SESSION_DRIVER=database` sebelum reset/promosi. Perintah itu hanya membuat/memperbarui akun admin dan tidak menyentuh armada, harga, kategori, atau pengaturan. **Jangan** menjalankan `php artisan db:seed` (DatabaseSeeder) ke database berisi data. Setelah akun admin dibuat, hapus `ADMIN_PASSWORD` dari `.env`, lalu jalankan `php artisan optimize:clear` agar password tidak tertinggal di config cache.
12. Pastikan tautan file publik benar: `public/storage` harus symlink ke `storage/app/public`, bukan folder salinan hasil unggahan. Bila symlink belum ada jalankan `php artisan storage:link`. Bila `public/storage` sudah ada sebagai folder biasa, berhenti, cadangkan isinya, dan betulkan manual; jangan menimpa file publik pelanggan/armada.
13. Setelah environment final dan `ADMIN_PASSWORD` sudah dihapus, buat cache produksi yang aman:

    ```bash
    php artisan config:cache
    php artisan view:cache
    ```

    Jangan menjalankan `route:cache`/`optimize` penuh selama masih ada route closure. Setiap perubahan `.env` sesudah langkah ini wajib diikuti `php artisan optimize:clear` lalu ulangi `config:cache` dan `view:cache`; kalau ragu, biarkan cache bersih tanpa config cache daripada memakai konfigurasi basi.
14. Aktifkan cron `schedule:run` setiap menit dan pastikan benar-benar berjalan. Bila ada peringatan duplikat WhatsApp pelanggan, bersihkan duplikatnya lalu jalankan `php artisan customers:ensure-whatsapp-unique`. Nomor WhatsApp pelanggan yang kosong/non-digit/invalid dikosongkan menjadi `null` oleh migration/perintah itu agar deploy tidak gagal; lengkapi nomornya kemudian di menu Data Pelanggan.
15. Smoke-test **selagi maintenance mode masih aktif** lewat browser admin yang sudah membuka URL secret bypass: beranda, armada dan filter harga (termasuk filter salah), detail kendaraan, formulir booking sampai tercatat, **Lacak Booking** dengan nomor booking + WhatsApp, login admin mendarat di Ringkasan, dashboard, pembayaran, kalender armada, upload foto, dokumen pelanggan privat, unduh CSV, dan log server.
16. Aktifkan Web Push dari dashboard admin (perangkat mendaftar ulang karena `APP_KEY`/VAPID baru pada instalasi pertama) dan kirim notifikasi uji sebelum menyatakan Push aktif.
17. Jalankan `php artisan up` hanya setelah smoke-test lulus; sesudah itu buka situs sebagai pelanggan tanpa cookie bypass untuk memastikan halaman maintenance sudah hilang. Setelah hosting permanen stabil, matikan preview/hosting sementara agar pelanggan tidak membuka alamat lama.

## Rollback

Jangan mengandalkan `migrate:rollback` bila migration sudah menyimpan konten operasional. FAQ, persyaratan, dan jadwal yang dibuat admin merupakan data. Pilih forward-fix; pulihkan backup hanya melalui prosedur yang telah diuji dan setelah persetujuan pemilik data.
