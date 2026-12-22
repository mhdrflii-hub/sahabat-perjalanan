# Panduan Deployment Wasmer

## Target dan status

Target tetap aplikasi existing `https://sahabat-perjalanan.wasmer.app/`. Jangan membuat aplikasi baru atau mengganti URL.

**Status saat dokumen dibuat: belum di-deploy.** Backup database produksi dan akses database live belum tervalidasi. Konfigurasi atau CLI deployment Wasmer juga tidak ditemukan di workspace ini. Migration produksi tidak dijalankan.

## Prasyarat wajib

- Konfirmasi aplikasi Wasmer dan metode deploy yang benar dari dashboard/account existing.
- Catat runtime PHP, document root, proses web, scheduler/worker, dan persistent storage aktual. Jangan menebak konfigurasi Wasmer.
- Validasi koneksi database produksi tanpa menampilkan credential.
- Buat backup database dan file, lalu uji restore ke database terisolasi.
- Pastikan `APP_KEY`, URL, kredensial, nomor WhatsApp, database, akun admin, harga, dan gambar existing tidak berubah.
- Siapkan VAPID pada secret/environment hosting hanya bila Web Push akan diaktifkan. Jangan commit secret.
- Pastikan HTTPS dan outbound HTTPS dari Wasmer ke push service telah diuji sebelum menyatakan Push aktif.

## Urutan rilis aman

1. Tinjau diff lokal dan pastikan tidak ada `.env`, backup, credential, atau perubahan data tak disengaja.
2. Jalankan test, Pint, `composer audit`, dan `npm run build` lokal.
3. Buat backup lengkap sebelum upload.
4. Deploy kode dan asset ke **aplikasi existing**, tanpa mengubah URL atau menghapus file upload lama.
5. Jalankan hanya migration forward setelah memverifikasi koneksi database dan backup:

   ```powershell
   php artisan migrate --force
   ```

   Jangan jalankan `migrate:fresh`, `migrate:refresh`, `db:wipe`, `DROP DATABASE`, atau `TRUNCATE`.
6. Jangan menjalankan seeder admin atau seeder harga ke database produksi tanpa meninjau dampaknya terlebih dahulu.
7. Bersihkan cache konfigurasi/view bila metode hosting memerlukannya. Jangan membuat atau mengganti `APP_KEY`.
8. Pastikan scheduler berjalan setiap menit agar hold booking kedaluwarsa diproses sesuai jadwal.
9. Smoke-test homepage, harga, formulir booking, penyimpanan file, dashboard admin, pembayaran, kalender, dan log.
10. Uji ulang URL Wasmer existing dan HTTPS; periksa log server.

## Rollback

Jangan mengandalkan `migrate:rollback` bila migration sudah menyimpan konten operasional. FAQ, persyaratan, dan jadwal yang dibuat admin merupakan data. Pilih forward-fix; pulihkan backup hanya melalui prosedur yang telah diuji dan setelah persetujuan pemilik data.

Dokumen ini bukan bukti bahwa deployment sudah terjadi. Deployment baru boleh dilakukan setelah semua prasyarat di atas dapat diverifikasi.
