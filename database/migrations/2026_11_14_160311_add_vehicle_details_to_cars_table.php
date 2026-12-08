<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('cars', function (Blueprint $table) {
            $table->string('make')->nullable();
            $table->string('model')->nullable();
            $table->unsignedSmallInteger('year')->nullable();
            $table->string('transmission', 30)->nullable();
            $table->unsignedTinyInteger('passenger_capacity')->nullable();
            $table->unsignedTinyInteger('luggage_capacity')->nullable();
            $table->text('description')->nullable();
            $table->json('features')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('cars', function (Blueprint $table) {
            $table->dropColumn([
                'make',
                'model',
                'year',
                'transmission',
                'passenger_capacity',
                'luggage_capacity',
                'description',
                'features',
            ]);
        });
    }
};
