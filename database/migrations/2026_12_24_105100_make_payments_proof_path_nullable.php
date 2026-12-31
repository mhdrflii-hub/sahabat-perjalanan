<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pembayaran di tempat tidak memiliki bukti transfer, jadi proof_path boleh kosong.
        Schema::table('payments', function (Blueprint $table) {
            $table->string('proof_path')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Guard rollback: pembayaran di tempat proof_path-nya kosong.
        // Mengembalikan NOT NULL akan gagal/menghapus data, jadi kolom
        // dibiarkan nullable bila masih ada baris seperti itu.
        if (Schema::hasTable('payments')
            && DB::table('payments')->whereNull('proof_path')->exists()) {
            return;
        }

        Schema::table('payments', function (Blueprint $table) {
            $table->string('proof_path')->nullable(false)->change();
        });
    }
};
