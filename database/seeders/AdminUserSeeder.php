<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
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
 *
 * Menjalankan ulang seeder ini untuk email yang sudah ada dengan
 * ADMIN_PASSWORD berbeda adalah jalur reset password admin: selain
 * mengganti password, session lama akun itu dicabut (baris `sessions`
 * miliknya dihapus; efektif untuk SESSION_DRIVER=database, bawaan
 * aplikasi), remember_token dirotasi, dan push subscription lamanya
 * dihapus, supaya perangkat/cookie lama tidak tetap bisa masuk atau
 * menerima notifikasi setelah reset. Menjalankan ulang dengan
 * password yang sama bukan reset, jadi session/push tidak disentuh.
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

        DB::transaction(function () use ($email, $password): void {
            $user = User::query()->where('email', $email)->lockForUpdate()->first();

            if ($user === null) {
                User::query()->create([
                    'name' => config('admin.name') ?: 'Administrator',
                    'email' => $email,
                    'password' => Hash::make($password),
                    'role' => 'admin',
                ]);

                return;
            }

            // Pencabutan juga perlu bila akun lama baru dinaikkan jadi
            // admin: session lamanya tidak boleh ikut naik haknya.
            $revokeAccess = ! Hash::check($password, (string) $user->password)
                || $user->role !== 'admin';

            $user->forceFill([
                'name' => config('admin.name') ?: 'Administrator',
                'password' => Hash::make($password),
                'role' => 'admin',
            ]);

            if ($revokeAccess) {
                // Reset password: cookie "remember me" lama harus mati.
                $user->forceFill(['remember_token' => Str::random(60)]);
            }

            $user->save();

            if (! $revokeAccess) {
                return;
            }

            // Cabut session lama dan push subscription lama akun ini saja;
            // akun admin lain tidak ikut ter-logout/kehilangan notifikasi.
            if (Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }
            $user->pushSubscriptions()->delete();
        });
    }
}
