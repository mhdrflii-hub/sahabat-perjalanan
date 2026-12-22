# Changelog

## 2026-12-22

- Menambahkan input jumlah unit kendaraan dengan nilai migration awal konservatif `1`.
- Menambahkan kalender kapasitas armada per bulan dan pencatatan/penghapusan jadwal perawatan dengan audit log.
- Menambahkan endpoint availability publik yang tidak memuat data pelanggan dan membatasi rentang query.
- Menambahkan CRUD FAQ dan persyaratan sewa, serta memakai data aktif pada halaman publik.
- Menambahkan pendaftaran subscription Web Push admin, penyimpanan terenkripsi, validasi host endpoint, notifikasi generik, dan pengelolaan perangkat.
- Melengkapi PWA admin dengan event push/click tanpa menyimpan halaman privat secara offline.
- Menambahkan metadata canonical/Open Graph, robots, dan sitemap untuk halaman publik.
- Memperbarui dependency Composer dalam constraint kompatibel; audit dependency lokal tidak menemukan advisory saat validasi.
- Deployment Wasmer tidak dilakukan karena prasyarat backup database produksi dan akses deployment belum tervalidasi.
