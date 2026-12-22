# Panduan Admin Sahabat Perjalanan

## Masuk dan keamanan akun

- Buka `/admin/login` menggunakan akun admin existing.
- Jangan menghapus, mengganti, atau membagikan akun admin existing. Gunakan password kuat dan jangan menyimpan kredensial di repository.
- Dashboard memerlukan koneksi internet. PWA tidak menyimpan halaman admin atau data pelanggan untuk dibuka offline.

## Armada, harga, dan kapasitas

1. Buka **Armada & harga** untuk menambah atau mengubah data kendaraan.
2. Isi spesifikasi hanya setelah dikonfirmasi. Foto yang sudah ada tetap dipertahankan.
3. Cocokkan **Jumlah unit fisik** dengan stok aktual sebelum kalender dipakai untuk menerima booking. Nilai awal `1` hanya batas aman migrasi.
4. Atur tarif pada menu harga berdasarkan daftar resmi. Tarif kosong berarti belum tersedia; jangan menaksir tarif Dengan Driver.
5. Jangan menonaktifkan kendaraan yang sedang memiliki booking tanpa meninjau dampaknya terlebih dahulu.

## Kalender dan perawatan

- Pilih bulan pada **Kalender armada**; angka menampilkan unit tersedia dibanding jumlah unit terdaftar.
- Booking aktif dan hold yang belum kedaluwarsa mengurangi ketersediaan. Hold yang kedaluwarsa atau booking yang dibatalkan tidak memblokir kapasitas.
- Catat periode perawatan beserta jumlah unit. Sistem menolak jumlah yang melebihi unit tersedia pada rentang tanggal.
- Jadwal perawatan yang dihapus tercatat dalam log aktivitas admin.
- Kalender menggunakan tanggal inklusif, mengikuti aturan ketersediaan booking aplikasi.

## Booking dan notifikasi

- Pengajuan baru harus ditinjau admin; pengajuan belum menjadi konfirmasi sewa.
- Detail pelanggan hanya ditampilkan pada dashboard yang memerlukan autentikasi admin.
- Notifikasi database dan riwayat tetap tersedia tanpa Web Push. Suara notifikasi dapat diaktifkan dari menu notifikasi browser.
- Web Push hanya berfungsi setelah VAPID dikonfigurasi pada server dan izin notifikasi diberikan di browser. Konten push tidak memuat nama atau detail pelanggan.

## FAQ dan persyaratan

- **FAQ website** mengelola pertanyaan yang aktif pada homepage.
- **Persyaratan sewa** mengelola konten bersama pada homepage, halaman syarat dan ketentuan, detail kendaraan, dan formulir booking.
- Perubahan konten langsung terlihat di halaman publik. Pastikan ketentuan dan tarif telah dikonfirmasi sebelum menerbitkannya.
- Gunakan status nonaktif untuk menyembunyikan konten sementara; hapus hanya jika memang sudah tidak diperlukan.

## PWA di smartphone

Gunakan browser modern pada HTTPS. Pilih **Pasang Aplikasi** lalu ikuti pilihan install browser. Petunjuk rinci tersedia di `PANDUAN_PWA.md`.
