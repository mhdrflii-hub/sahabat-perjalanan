# Test Konkurensi MySQL

Test di folder ini (`MySqlBookingConcurrencyTest`) membuktikan perilaku
kunci baris (row lock) InnoDB pada skenario balapan nyata yang tidak bisa
dibuktikan SQLite: verifikasi pembayaran melawan kedaluwarsa booking,
dua verifikasi pembayaran bersamaan, dan worker yang benar-benar terlihat
menunggu kunci baris booking di `performance_schema`. Worker dijalankan
sebagai proses PHP terpisah (`Support/mysql-concurrency-worker.php`).

Test ini **tidak** ikut `php artisan test` biasa (`phpunit.xml` hanya
menjalankan Unit + Feature di SQLite). Konfigurasinya ada di
`phpunit.mysql.xml` di root repo — file itu ter-track di Git, tidak
berisi secret, dan tidak boleh diabaikan `.gitignore` lagi.

## Syarat

- MySQL **8.0** (bukan MariaDB: test memeriksa `VERSION()` diawali
  `8.0.` dan membaca metadata kunci `performance_schema.data_locks` /
  `data_lock_waits`) berjalan di `127.0.0.1:3306`, semua tabel InnoDB.
- Database khusus test bernama persis `sahabat_perjalanan_testing` dan
  user persis `sahabat_test`. Nama/host/port ini dikunci oleh test dan
  worker; koneksi ke target lain ditolak sebelum skenario berjalan.
  **Jangan pernah mengarahkan test ini ke database produksi atau
  preview** — test membuat dan menghapus data fixture-nya sendiri.
- PHP 8.3 + `composer install` sudah jalan, ekstensi `pdo_mysql` aktif.
- Password user `sahabat_test` hanya lewat environment proses
  `DB_PASSWORD`. `bootstrap.php` di folder ini keluar dengan error bila
  `DB_PASSWORD` tidak ada di environment — fallback `.env` sengaja
  dimatikan supaya test tidak diam-diam memakai kredensial aplikasi.

## Menyiapkan database test (sekali)

Jalankan sebagai admin MySQL lokal (Laragon/phpMyAdmin/CLI). Ganti
`password-test-lokal` dengan password khusus test yang kuat; jangan
memakai password database produksi:

```sql
CREATE DATABASE sahabat_perjalanan_testing
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'sahabat_test'@'127.0.0.1' IDENTIFIED BY 'password-test-lokal';
GRANT ALL PRIVILEGES ON sahabat_perjalanan_testing.*
    TO 'sahabat_test'@'127.0.0.1';
-- Test membaca metadata kunci InnoDB; tanpa ini skenario gagal dengan
-- pesan "SELECT access to MySQL 8 performance_schema lock metadata ...".
GRANT SELECT ON performance_schema.* TO 'sahabat_test'@'127.0.0.1';
```

Lalu jalankan migration ke database test itu saja. Perhatikan
`APP_ENV=testing` dan semua variabel `DB_*` disebut eksplisit agar
tidak menyentuh database di `.env`. `DB_URL` dan `DB_SOCKET` sengaja
dikosongkan pada contoh PowerShell maupun bash: URL/socket dari `.env`
aplikasi dapat mengalahkan host/database test yang disebut di bawah.

```powershell
$env:APP_ENV = 'testing'
$env:DB_CONNECTION = 'mysql'
$env:DB_HOST = '127.0.0.1'
$env:DB_PORT = '3306'
$env:DB_DATABASE = 'sahabat_perjalanan_testing'
$env:DB_USERNAME = 'sahabat_test'
$env:DB_PASSWORD = 'password-test-lokal'
$env:DB_URL = ''
$env:DB_SOCKET = ''
php artisan migrate --force
```

```bash
APP_ENV=testing DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3306 \
DB_DATABASE=sahabat_perjalanan_testing DB_USERNAME=sahabat_test \
DB_PASSWORD='password-test-lokal' DB_URL= DB_SOCKET= \
php artisan migrate --force
```

Jangan memakai `migrate:fresh`/`db:wipe` sebagai jalan pintas di
database yang belum dipastikan isinya; untuk database test kosong,
`migrate` biasa cukup. Bila skema berubah, jalankan `migrate` lagi
dengan environment yang sama sebelum test.

## Menjalankan

```powershell
$env:DB_PASSWORD = 'password-test-lokal'
vendor/bin/phpunit -c phpunit.mysql.xml --testdox
Remove-Item Env:DB_PASSWORD
```

```bash
DB_PASSWORD='password-test-lokal' vendor/bin/phpunit -c phpunit.mysql.xml --testdox
```

`phpunit.mysql.xml` memaksa host/port/database/user test dan
mengosongkan `DB_URL`/`DB_SOCKET`, jadi satu-satunya nilai yang harus
datang dari luar adalah `DB_PASSWORD`. Hasil tiap skenario dicetak
sebagai baris `MYSQL_CONCURRENCY_REPORT {...}` untuk bukti urutan kunci.

Bila test gagal di `setUp` soal versi/engine/identitas koneksi, itu
pengaman yang bekerja: periksa server benar-benar MySQL 8.0 di
127.0.0.1:3306, database sudah termigrasi, dan user-nya `sahabat_test`.
