<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Membuat/memperbarui akun admin saja dari ADMIN_NAME/ADMIN_EMAIL/
 * ADMIN_PASSWORD di environment. Aman dijalankan ke database berisi
 * data: tidak menyentuh armada, harga, kategori, maupun pengaturan.
 *
 *   php artisan db:seed --class=AdminUserSeeder --force
 *
 * Sengaja gagal keras bila ADMIN_EMAIL/ADMIN_PASSWORD kosong atau
 * tidak valid, supaya deploy tidak terlihat berhasil padahal akun
 * admin tidak pernah dibuat.
 */
class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $email = config('admin.email');
        $password = config('admin.password');
        $email = is_string($email) ? trim($email) : '';
        $password = is_string($password) ? $password : '';

        if ($email === '' || $password === '') {
            throw new RuntimeException(
                'AdminUserSeeder gagal: ADMIN_EMAIL dan ADMIN_PASSWORD wajib diisi di environment server sebelum seeder dijalankan. Akun admin tidak dibuat/diperbarui.'
            );
        }
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new RuntimeException(
                'AdminUserSeeder gagal: ADMIN_EMAIL bukan alamat email yang valid. Akun admin tidak dibuat/diperbarui.'
            );
        }
        if (strlen($password) < 12) {
            throw new RuntimeException(
                'AdminUserSeeder gagal: ADMIN_PASSWORD minimal 12 karakter. Akun admin tidak dibuat/diperbarui.'
            );
        }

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
