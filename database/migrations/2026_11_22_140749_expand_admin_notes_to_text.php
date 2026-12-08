<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->text('admin_note')->nullable()->change();
            $table->text('admin_note_history')->nullable();
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->text('admin_note')->nullable()->change();
        });

    }

    public function down(): void
    {
        $hasDistinctHistory = DB::table('bookings')
            ->whereNotNull('admin_note_history')
            ->where('admin_note_history', '<>', '')
            ->where(function ($query) {
                $query->whereNull('admin_note')
                    ->orWhereColumn('admin_note_history', '!=', 'admin_note');
            })
            ->exists();

        if ($hasDistinctHistory) {
            throw new RuntimeException('Riwayat catatan booking tidak dapat dihapus saat migrasi dibatalkan.');
        }

        foreach ([
            ['bookings', 'admin_note'],
            ['payments', 'admin_note'],
        ] as [$tableName, $columnName]) {
            if ($this->hasNotesExceedingStringLength($tableName, $columnName)) {
                throw new RuntimeException('Catatan admin melebihi batas kolom string dan tidak dapat dipersempit dengan aman.');
            }
        }

        Schema::table('bookings', function (Blueprint $table) {
            $table->string('admin_note')->nullable()->change();
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->string('admin_note')->nullable()->change();
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn('admin_note_history');
        });
    }

    private function hasNotesExceedingStringLength(string $tableName, string $columnName): bool
    {
        return DB::table($tableName)
            ->whereNotNull($columnName)
            ->whereRaw("LENGTH({$columnName}) > 255")
            ->exists();
    }
};
