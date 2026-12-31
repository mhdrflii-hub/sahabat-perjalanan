# Panduan Notifikasi Admin

## Notifikasi dalam dashboard

- Pengajuan booking membuat notifikasi database untuk admin.
- Dashboard memeriksa pembaruan secara berkala dan menampilkan toast/riwayat.
- Suara bersifat pilihan per browser dan memerlukan interaksi pengguna untuk mengaktifkan audio.
- Jika Web Push tidak tersedia, notifikasi database tetap menjadi sumber riwayat.

## Mengaktifkan Web Push

1. Buat VAPID key pair menggunakan library Web Push yang terpasang dan simpan private key hanya di environment Hostinger.
2. Isi `VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY`, dan `VAPID_SUBJECT` pada environment server. `VAPID_SUBJECT` harus berupa kontak yang sah dengan skema `mailto:` atau URL HTTPS yang dikelola bisnis.
3. Jangan menaruh private key di `.env.example`, source control, log, issue, atau chat. Di Hostinger gunakan pasangan VAPID baru dan `APP_KEY` baru (bukan dari hosting lama); setelah situs berjalan jangan mengganti `APP_KEY` lagi, karena subscription tersimpan terenkripsi dengan kunci itu.
4. Pastikan `QUEUE_CONNECTION=sync` di environment Hostinger (push booking dikirim sync setelah response; antrean database tanpa queue worker tidak akan terkirim). Deploy konfigurasi ke HTTPS dan pastikan hosting dapat membuat koneksi HTTPS keluar ke push services browser.
5. Login sebagai admin, buka **Notifikasi**, pilih **Aktifkan di perangkat ini**, dan berikan izin di browser.
6. Gunakan **Kirim notifikasi uji** untuk memeriksa perangkat. Hapus perangkat yang tidak lagi dipakai dari daftar.

Fitur membaca nilai konfigurasi melalui `config/webpush.php`. Setelah mengubah environment pada hosting yang memakai config cache, rebuild/refresh cache di server (`php artisan optimize:clear`).

## Data dan kegagalan

- Endpoint dan key subscription dienkripsi di database; hash endpoint digunakan untuk mencegah duplikasi per admin.
- Pendaftaran hanya menerima HTTPS endpoint dari host push service yang diizinkan.
- Isi push bersifat generik dan tidak menyertakan nama, nomor WhatsApp, tanggal, atau catatan pelanggan.
- Subscription yang ditolak sebagai kedaluwarsa dihapus. Kegagalan pengiriman dicatat tanpa menulis endpoint atau secret ke log.
- Push best-effort; ia tidak boleh membatalkan booking. Email/push tidak dianggap aktif di Hostinger sebelum konfigurasi dan jaringan keluar diuji. Karena `APP_KEY`/VAPID baru, setiap perangkat admin harus mengaktifkan ulang notifikasi.

## Pembuatan key

Di mesin lokal/server yang aman dan sudah `composer install`, jalankan:

```bash
php artisan tinker --execute="print_r(\Minishlink\WebPush\VAPID::createVapidKeys());"
```

Hasilnya berisi `publicKey` dan `privateKey`. Isi `VAPID_PUBLIC_KEY` dari `publicKey`, `VAPID_PRIVATE_KEY` dari `privateKey`, dan `VAPID_SUBJECT` dengan `mailto:email@domain` atau URL HTTPS situs, hanya di environment hosting. Jangan menyalin hasil key ke dokumentasi, repo, log, atau chat.
