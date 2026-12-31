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
        // DatabaseSeeder instalasi baru tidak boleh gagal hanya karena
        // admin belum diisi; tetapi AdminUserSeeder yang dijalankan
        // langsung tetap gagal keras bila env admin kosong.
        if (filled(config('admin.email')) && filled(config('admin.password'))) {
            $this->call(AdminUserSeeder::class);
        } elseif (isset($this->command)) {
            $this->command->warn('ADMIN_EMAIL/ADMIN_PASSWORD kosong: akun admin belum dibuat. Isi env admin lalu jalankan php artisan db:seed --class=AdminUserSeeder --force.');
        }
    }
}
