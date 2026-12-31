# Checklist Kesiapan Produksi

## Data dan akses

- [ ] Hosting permanen Hostinger atas nama client dan domain finalnya; hosting lama (Wasmer) tidak dipakai lagi.
- [ ] Database produksi telah diidentifikasi dan koneksi diverifikasi.
- [ ] Backup rutin harian database + `storage/app/public` + `storage/app/private` (dokumen KTP/SIM/KK dan bukti pembayaran) terenkripsi, ada salinan offsite, retensi harian/mingguan/bulanan diterapkan, dan kegagalan backup terpantau.
- [ ] Uji restore terisolasi (database, folder, `.env`, dan storage terpisah dari produksi; cron/push/email uji mati) lulus dan lingkungan uji berisi data pribadi sudah dihapus aman.
- [ ] Semua kredensial baru di Hostinger: `APP_KEY` dibuat baru sekali di server pada instalasi pertama (bukan salinan dari Wasmer lama dan tidak diulang pada situs berjalan), database dan password-nya baru, akun admin dengan password baru, dan pasangan VAPID baru bila Push diaktifkan.
- [ ] Urutan rilis aman diikuti: maintenance secret, unggah tanpa menimpa `.env`/`storage`, izin folder, `optimize:clear`, migration, admin seeder, storage link, lalu `config:cache` + `view:cache` setelah environment final.
- [ ] `APP_DEBUG=false`, HTTPS, `SESSION_SECURE_COOKIE=true`, dan akses environment secret diverifikasi di hosting.
- [ ] Tidak ada `.env`, key, credential, database dump, atau file bukti pembayaran dalam artifact deploy.

## Rilis dan operasi

- [ ] Review seluruh diff; pastikan hanya file yang dimaksud ikut dirilis.
- [ ] `composer audit`, PHPUnit, Pint, serta `npm run build` lulus.
- [ ] `composer install --no-dev --optimize-autoloader` dijalankan di server (atau `vendor/` hasil perintah itu dari lokal dengan PHP sama diunggah); bukan `composer update`.
- [ ] Hasil `npm run build` di `public/build/` ikut terunggah; `node_modules/` tidak diunggah.
- [ ] Folder `storage/` dan `bootstrap/cache/` dapat ditulis user web server (folder 775, file 664, bukan 777).
- [ ] Runtime PHP dan extension memenuhi dependency yang benar-benar terpasang.
- [ ] Migration forward ditinjau, diuji pada salinan database, dan dijalankan hanya setelah backup.
- [ ] Tidak ada perintah `migrate:fresh`, `migrate:refresh`, `db:wipe`, `DROP`, atau `TRUNCATE`.
- [ ] Scheduler pemroses hold booking dikonfigurasi dan terpantau.
- [ ] Penyimpanan publik/private memiliki persistent storage dan izin akses yang benar.
- [ ] Smoke-test booking, Lacak Booking, pembayaran, login admin ke Ringkasan, availability, kalender, maintenance, FAQ, persyaratan, dan upload.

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

Deployment ke Hostinger belum dilakukan; checklist di atas belum dapat ditandai selesai hanya berdasarkan test lokal.
