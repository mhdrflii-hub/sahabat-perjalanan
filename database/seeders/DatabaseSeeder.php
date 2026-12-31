<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(CarSeeder::class);
        $this->call(CategorySeeder::class);
        $this->call(SettingsSeeder::class);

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
