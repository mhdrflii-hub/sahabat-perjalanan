<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Sisa data tes pemilik: kategori "Tes Konfirmasi Hapus" muncul di
     * filter armada publik. Hapus hanya bila tidak dipakai mobil mana pun.
     */
    public function up(): void
    {
        if (Schema::hasTable('categories') && Schema::hasTable('cars')) {
            DB::table('categories')
                ->where('name', 'Tes Konfirmasi Hapus')
                ->whereNotExists(function ($query) {
                    $query->select(DB::raw(1))
                        ->from('cars')
                        ->whereColumn('cars.category_id', 'categories.id');
                })
                ->delete();
        }
    }

    public function down(): void
    {
        // Data tes yang dihapus tidak dikembalikan.
    }
};
