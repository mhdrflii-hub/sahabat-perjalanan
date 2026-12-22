# Checklist Kesiapan Produksi

## Data dan akses

- [ ] Aplikasi Wasmer existing dan URL tetap `https://sahabat-perjalanan.wasmer.app/`.
- [ ] Database produksi telah diidentifikasi dan koneksi diverifikasi.
- [ ] Backup database dan `storage/app/public` serta `storage/app/private` berhasil dan restore sudah diuji.
- [ ] `APP_KEY`, akun admin, kredensial, data booking, harga, nomor WhatsApp, dan gambar existing dipertahankan.
- [ ] `APP_DEBUG=false`, HTTPS, dan akses environment secret diverifikasi di hosting.
- [ ] Tidak ada `.env`, key, credential, database dump, atau file bukti pembayaran dalam artifact deploy.

## Rilis dan operasi

- [ ] Review seluruh diff; pastikan hanya file yang dimaksud ikut dirilis.
- [ ] `composer audit`, PHPUnit, Pint, serta `npm run build` lulus.
- [ ] Runtime PHP dan extension memenuhi dependency yang benar-benar terpasang.
- [ ] Migration forward ditinjau, diuji pada salinan database, dan dijalankan hanya setelah backup.
- [ ] Tidak ada perintah `migrate:fresh`, `migrate:refresh`, `db:wipe`, `DROP`, atau `TRUNCATE`.
- [ ] Scheduler pemroses hold booking dikonfigurasi dan terpantau.
- [ ] Penyimpanan publik/private memiliki persistent storage dan izin akses yang benar.
- [ ] Smoke-test booking, pembayaran, admin, availability, kalender, maintenance, FAQ, persyaratan, dan upload.

## Data bisnis

- [ ] Jumlah unit setiap jenis kendaraan dikonfirmasi terhadap armada fisik (nilai awal aplikasi adalah 1).
- [ ] Tarif dan persyaratan publik dikonfirmasi bisnis; tidak ada asumsi tarif Dengan Driver.
- [ ] FAQ tidak menjanjikan kebijakan yang belum disetujui.
- [ ] Nomor WhatsApp dan URL website existing benar.

## PWA dan Push

- [ ] PWA diuji pada smartphone dan desktop melalui HTTPS.
- [ ] Akses offline hanya menampilkan halaman offline generik; data pribadi tidak di-cache.
- [ ] VAPID hanya dipasang di secret/environment bila dibutuhkan.
- [ ] Koneksi HTTPS keluar dan notifikasi uji berhasil sebelum Push dinyatakan aktif.
- [ ] Log tidak memuat private key, endpoint push, atau data sensitif pelanggan.

## Status saat ini

Deployment belum dilakukan karena backup database produksi dan akses Wasmer belum tervalidasi. Checklist di atas belum dapat ditandai selesai hanya berdasarkan test lokal.
