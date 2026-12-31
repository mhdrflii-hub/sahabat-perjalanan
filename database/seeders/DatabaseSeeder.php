<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Seeder instalasi BARU: armada, kategori, pengaturan, dan admin.
 * JANGAN jalankan ke database berisi data — seeder armada/harga dapat
 * menimpa editan admin. Untuk membuat admin saja di database berisi
 * data gunakan AdminUserSeeder.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(CarSeeder::class);
        $this->call(CategorySeeder::class);
        $this->call(SettingsSeeder::class);
        $this->call(AdminUserSeeder::class);
    }
}
