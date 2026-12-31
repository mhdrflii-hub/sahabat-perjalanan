<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\ActivityLogger;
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
 * miliknya dihapus), remember_token dirotasi, dan push subscription
 * lamanya dihapus, supaya perangkat/cookie lama tidak tetap bisa masuk
 * atau menerima notifikasi setelah reset. Pencabutan session hanya
 * dapat dibuktikan untuk SESSION_DRIVER=database (bawaan aplikasi),
 * jadi reset/promosi gagal keras sebelum akun diubah bila driver lain
 * dipakai. Menjalankan ulang dengan password yang sama untuk admin
 * yang sudah ada bukan reset, jadi session/push tidak disentuh.
 *
 * Pembuatan, promosi, dan reset admin dicatat ke audit trail dalam
 * transaksi yang sama, tanpa email, nama, password, atau token mentah.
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
            $activity = app(ActivityLogger::class);
            $user = User::query()->where('email', $email)->lockForUpdate()->first();

            if ($user === null) {
                $user = User::query()->create([
                    'name' => config('admin.name') ?: 'Administrator',
                    'email' => $email,
                    'password' => Hash::make($password),
                    'role' => 'admin',
                ]);

                $activity->record(
                    'admin.created',
                    'Akun admin dibuat melalui AdminUserSeeder.',
                    $user,
                    [
                        'source' => 'AdminUserSeeder',
                        'previous_role' => null,
                        'new_role' => 'admin',
                        'password_reset' => false,
                        'sessions_revoked' => 0,
                        'push_subscriptions_revoked' => 0,
                    ],
                );

                return;
            }

            $previousRole = (string) $user->role;
            $passwordReset = ! Hash::check($password, (string) $user->password);
            $promoted = $previousRole !== 'admin';

            // Pencabutan juga perlu bila akun lama baru dinaikkan jadi
            // admin: session lamanya tidak boleh ikut naik haknya.
            $revokeAccess = $passwordReset || $promoted;
            $sessionDriver = (string) config('session.driver', '');

            if ($revokeAccess && $sessionDriver !== 'database') {
                throw new RuntimeException(
                    'AdminUserSeeder gagal: reset/promosi admin dibatalkan karena SESSION_DRIVER saat ini "'
                    .$sessionDriver.'" bukan "database", sehingga session lama tidak dapat dicabut dan dibuktikan mati. '
                    .'Ubah SESSION_DRIVER=database lalu jalankan ulang seeder; akun admin tidak diubah.'
                );
            }
            if ($revokeAccess && ! Schema::hasTable('sessions')) {
                throw new RuntimeException(
                    'AdminUserSeeder gagal: reset/promosi admin dibatalkan karena tabel sessions tidak ada, '
                    .'sehingga session lama tidak dapat dicabut. Jalankan migration terlebih dahulu; akun admin tidak diubah.'
                );
            }

            $newName = config('admin.name') ?: 'Administrator';
            $nameChanged = $user->name !== $newName;

            $user->forceFill([
                'name' => $newName,
                'password' => Hash::make($password),
                'role' => 'admin',
            ]);

            if ($revokeAccess) {
                // Reset password: cookie "remember me" lama harus mati.
                $user->forceFill(['remember_token' => Str::random(60)]);
            }

            $user->save();

            $sessionsRevoked = 0;
            $pushSubscriptionsRevoked = 0;

            if ($revokeAccess) {
                // Cabut session lama dan push subscription lama akun ini
                // saja; akun admin lain tidak ikut ter-logout/kehilangan
                // notifikasi.
                if (Schema::hasTable('sessions')) {
                    $sessionsRevoked = DB::table('sessions')
                        ->where('user_id', $user->id)
                        ->delete();
                }
                $pushSubscriptionsRevoked = $user->pushSubscriptions()->delete();
            }

            if (! $revokeAccess && ! $nameChanged) {
                return;
            }

            $event = $promoted
                ? 'admin.promoted'
                : ($passwordReset ? 'admin.password_reset' : 'admin.updated');
            $description = $promoted
                ? 'Akun dinaikkan menjadi admin melalui AdminUserSeeder.'
                : ($passwordReset
                    ? 'Password admin direset melalui AdminUserSeeder.'
                    : 'Data akun admin diperbarui melalui AdminUserSeeder.');

            $activity->record($event, $description, $user, [
                'source' => 'AdminUserSeeder',
                'previous_role' => $previousRole,
                'new_role' => 'admin',
                'password_reset' => $passwordReset,
                'name_changed' => $nameChanged,
                'session_driver' => $sessionDriver,
                'sessions_revoked' => $sessionsRevoked,
                'push_subscriptions_revoked' => $pushSubscriptionsRevoked,
            ]);
        });
    }
}
