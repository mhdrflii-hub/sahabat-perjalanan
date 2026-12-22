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
        Schema::create('rental_requirements', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 190)->unique();
            $table->string('category', 40);
            $table->string('title', 190);
            $table->text('content');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['category', 'is_active', 'sort_order']);
        });

        $now = now();
        $requirements = [
            ['rental-day-calculation', 'rental', 'Perhitungan durasi sewa', 'Hitungan per hari dimulai pukul 00.00 hingga pukul 24.00 di tanggal yang sama.', 1],
            ['rental-extension', 'rental', 'Perpanjangan sewa', 'Durasi sewa bisa diperpanjang sesuai kebutuhan.', 2],
            ['rental-vehicle-condition', 'rental', 'Kondisi kendaraan', 'Mobil dikembalikan dengan keadaan yang sama ketika pengambilan (tidak ada kerusakan tambahan).', 3],
            ['self-drive-documents', 'self_drive', 'Dokumen penyewa', 'Foto asli KTP, SIM A, dan Kartu Keluarga (data pendukung jika diperlukan).', 4],
            ['self-drive-guarantee', 'self_drive', 'Deposit atau jaminan', 'Deposit jaminan sewa dalam/luar kota Rp2.000.000 atau dengan motor, STNK, kunci, dan KTP.', 5],
            ['self-drive-address', 'self_drive', 'Kesesuaian alamat', 'Alamat KTP sesuai dengan alamat rumah.', 6],
            ['with-driver-service', 'with_driver', 'Layanan Dengan Driver', 'Hubungi Admin untuk informasi ketersediaan dan tarif Dengan Driver.', 7],
            ['rental-duration-rates', 'rental', 'Durasi dan tarif sewa', 'Durasi sewa tersedia harian, mingguan, dan bulanan. Tarif yang tersedia dapat dilihat pada halaman detail kendaraan.', 8],
        ];

        DB::table('rental_requirements')->insertOrIgnore(array_map(
            static fn (array $requirement): array => [
                'slug' => $requirement[0],
                'category' => $requirement[1],
                'title' => $requirement[2],
                'content' => $requirement[3],
                'sort_order' => $requirement[4],
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            $requirements,
        ));
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('rental_requirements');
    }
};
