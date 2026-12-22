# Panduan PWA Admin

PWA tersedia untuk dashboard admin pada scope `/admin`. Situs harus dibuka lewat HTTPS pada hosting; localhost hanya untuk development.

## Memasang

- **Android/desktop:** buka dashboard admin, pilih **Pasang Aplikasi**, lalu ikuti pilihan install pada browser.
- **iPhone/iPad:** buka situs di Safari, pilih menu Bagikan, lalu **Tambahkan ke Layar Utama**.
- Jika browser tidak mendukung install prompt, tombol menampilkan panduan browser.

## Perilaku offline dan cache

- Service worker hanya meng-cache asset statis terpilih dan halaman offline generik.
- Navigasi dashboard tetap memerlukan internet.
- Halaman admin, API, formulir booking, pembayaran, dan data pelanggan tidak disimpan untuk akses offline.
- Jika koneksi terputus, halaman offline menjelaskan bahwa koneksi diperlukan; aplikasi tidak menganggap data lama sebagai data terbaru.

## Pembaruan

Browser memeriksa service worker baru saat aplikasi dibuka. Asset build memiliki nama versioned dari Vite; cache lama static yang dikelola worker dibersihkan saat aktivasi.

## Notifikasi browser

Izin browser dan VAPID diperlukan untuk Web Push. Lihat `PANDUAN_NOTIFIKASI.md`. PWA tetap dapat dipasang bila Web Push belum dikonfigurasi.
