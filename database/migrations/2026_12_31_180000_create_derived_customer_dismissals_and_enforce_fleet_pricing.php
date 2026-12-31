<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('derived_customer_dismissals')) {
            Schema::create('derived_customer_dismissals', function (Blueprint $table): void {
                $table->id();
                $table->string('whatsapp', 32)->unique();
                $table->unsignedBigInteger('dismissed_through_booking_id')->default(0);
                $table->foreignId('dismissed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('cars') && Schema::hasTable('pricings')) {
            $alphardIds = DB::table('cars')->where('slug', 'alphard-g')->orWhere('name', 'Alphard G')->pluck('id');
            foreach ($alphardIds as $carId) {
                DB::table('pricings')->updateOrInsert(
                    ['car_id' => $carId],
                    [
                        'daily_price' => null,
                        'weekly_price' => null,
                        'monthly_price' => 45000000,
                        'driver_daily_price' => null,
                        'driver_weekly_price' => null,
                        'driver_monthly_price' => null,
                        'updated_at' => now(),
                    ],
                );
            }
            $hiaceIds = DB::table('cars')->where('slug', 'hiace')->orWhere('name', 'Hiace')->pluck('id');
            foreach ($hiaceIds as $carId) {
                DB::table('pricings')->updateOrInsert(
                    ['car_id' => $carId],
                    [
                        'daily_price' => null,
                        'weekly_price' => null,
                        'monthly_price' => null,
                        'driver_daily_price' => null,
                        'driver_weekly_price' => null,
                        'driver_monthly_price' => null,
                        'updated_at' => now(),
                    ],
                );
            }
        }

        // Susulan unique WhatsApp: pasang sekarang bila duplikat lama sudah
        // dibersihkan admin sejak migration sebelumnya.
        if (Schema::hasTable('customers') && ! self::hasUniqueWhatsappIndex()) {
            $hasDuplicates = DB::table('customers')->select('whatsapp')
                ->groupBy('whatsapp')->havingRaw('COUNT(*) > 1')->exists();
            if (! $hasDuplicates) {
                Schema::table('customers', function (Blueprint $table): void {
                    $table->unique('whatsapp', 'customers_whatsapp_unique');
                });
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('derived_customer_dismissals');
    }

    private static function hasUniqueWhatsappIndex(): bool
    {
        foreach (Schema::getIndexes('customers') as $index) {
            if (($index['name'] ?? null) === 'customers_whatsapp_unique') {
                return true;
            }
        }
        return false;
    }
};
