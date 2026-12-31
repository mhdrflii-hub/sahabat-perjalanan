<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

class SettingsSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            ['whatsapp', config('business.whatsapp'), 'contact'],
            ['business_address', config('business.address'), 'contact'],
            ['business_email', config('business.email'), 'contact'],
            ['business_hours', config('business.hours'), 'contact'],
            ['bank_name', null, 'payment'],
            ['bank_account_number', null, 'payment'],
            ['bank_account_holder', null, 'payment'],
        ];

        foreach ($settings as [$key, $value, $group]) {
            Setting::query()->firstOrCreate(
                ['key' => $key],
                ['value' => $value, 'group' => $group, 'is_public' => true],
            );
        }
    }
}
