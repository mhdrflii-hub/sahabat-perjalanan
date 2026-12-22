<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('faqs', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 190)->unique();
            $table->string('question', 190);
            $table->text('answer');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'sort_order']);
        });

        $now = now();
        $faqs = [
            ['cara-booking', 'Bagaimana cara melakukan booking?', 'Pilih kendaraan, layanan, dan tanggal, lalu kirim formulir booking. Permintaan Anda belum menjadi konfirmasi sewa; Admin akan memeriksa ketersediaan dan menghubungi Anda melalui WhatsApp.', 1],
            ['persyaratan-lepas-kunci', 'Apa saja persyaratan lepas kunci?', 'Siapkan foto asli KTP dan SIM A. Kartu Keluarga merupakan data pendukung jika diperlukan. Alamat pada KTP harus sesuai dengan alamat rumah. Baca ketentuan lengkap dan konfirmasikan persyaratan kepada Admin.', 2],
            ['layanan-dengan-driver', 'Apakah tersedia layanan Dengan Driver?', 'Tarif Dengan Driver hanya tersedia untuk kendaraan dan durasi yang telah ditetapkan. Jika tarif tidak tercantum, tanyakan ketersediaan dan harga kepada Admin melalui WhatsApp.', 3],
            ['antar-kendaraan', 'Apakah mobil bisa diantar ke lokasi?', 'Ketersediaan pengantaran dan ketentuan lokasinya perlu dikonfirmasi terlebih dahulu kepada Admin.', 4],
            ['bbm', 'Apakah harga sudah termasuk BBM?', 'Informasi mengenai BBM tidak tercantum pada tarif sewa. Silakan konfirmasikan kepada Admin sebelum booking.', 5],
            ['deposit-jaminan', 'Berapa biaya deposit?', 'Untuk sewa lepas kunci, ketentuan existing mencantumkan deposit jaminan Rp2.000.000 atau alternatif motor beserta STNK, kunci, dan KTP. Konfirmasikan pilihan jaminan kepada Admin.', 6],
            ['pengembalian-jaminan', 'Kapan deposit dikembalikan?', 'Waktu dan ketentuan pengembalian jaminan belum ditetapkan pada informasi yang tersedia. Konfirmasikan kepada Admin sebelum menyewa.', 7],
            ['penggunaan-luar-kota', 'Apakah mobil bisa digunakan ke luar kota?', 'Penggunaan ke luar kota perlu dikonfirmasikan kepada Admin. Ketentuan existing mencantumkan jaminan sewa untuk penggunaan dalam maupun luar kota.', 8],
            ['keterlambatan', 'Bagaimana jika terlambat mengembalikan mobil?', 'Ketentuan biaya dan penanganan keterlambatan belum ditetapkan pada informasi yang tersedia. Hubungi Admin untuk mendapatkan konfirmasi sebelum masa sewa berakhir.', 9],
            ['pembatalan', 'Apakah booking bisa dibatalkan?', 'Silakan hubungi Admin secepatnya jika perlu membatalkan booking. Ketentuan pembatalan dan pengembalian dana harus dikonfirmasikan langsung karena belum dicantumkan pada informasi yang tersedia.', 10],
            ['perpanjangan', 'Bagaimana cara memperpanjang masa sewa?', 'Masa sewa dapat diperpanjang sesuai kebutuhan. Hubungi Admin untuk memeriksa ketersediaan kendaraan dan tarif sebelum masa sewa berakhir.', 11],
            ['konfirmasi-booking', 'Bagaimana proses konfirmasi booking?', 'Admin akan memeriksa ketersediaan kendaraan dan menghubungi Anda melalui WhatsApp. Booking menahan tanggal sementara sesuai masa hold yang berlaku dan belum merupakan konfirmasi sewa.', 12],
        ];

        DB::table('faqs')->insertOrIgnore(array_map(
            static fn (array $faq): array => [
                'slug' => $faq[0],
                'question' => $faq[1],
                'answer' => $faq[2],
                'sort_order' => $faq[3],
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            $faqs,
        ));
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('faqs');
    }
};
