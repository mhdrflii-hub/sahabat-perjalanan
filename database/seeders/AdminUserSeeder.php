<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Membuat/memperbarui akun admin saja dari ADMIN_NAME/ADMIN_EMAIL/
 * ADMIN_PASSWORD di environment. Aman dijalankan ke database berisi
 * data: tidak menyentuh armada, harga, kategori, maupun pengaturan.
 *
 *   php artisan db:seed --class=AdminUserSeeder --force
 */
class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $email = config('admin.email');
        $password = config('admin.password');

        if (is_string($email) && $email !== '' && is_string($password) && $password !== '') {
            User::query()->updateOrCreate(
                ['email' => $email],
                [
                    'name' => config('admin.name') ?: 'Administrator',
                    'password' => Hash::make($password),
                    'role' => 'admin',
                ],
            );
        }
    }
}
