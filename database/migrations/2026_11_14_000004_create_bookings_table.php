<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->unique();
            $table->foreignId('car_id')->constrained()->restrictOnDelete();
            $table->string('service_type', 20);
            $table->date('pickup_date');
            $table->date('return_date');
            $table->string('pickup_location');
            $table->string('return_location');
            $table->string('customer_name');
            $table->string('customer_whatsapp', 25);
            $table->string('customer_email')->nullable();
            $table->text('customer_notes')->nullable();
            $table->string('status', 30)->default('pending_review');
            $table->unsignedBigInteger('total_price');
            $table->json('pricing_snapshot');
            $table->string('tracking_token_hash', 64);
            $table->timestamp('expires_at')->nullable();
            $table->string('admin_note')->nullable();
            $table->timestamps();

            $table->index(['car_id', 'status', 'pickup_date', 'return_date']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bookings');
    }
};
