<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

class SettingsSeeder extends Seeder
{
    public function run(): void
    {
        // [key, nilai bawaan, group, is_public]
        // Pengaturan pembayaran (rekening) tidak publik.
        $settings = [
            ['whatsapp', config('business.whatsapp'), 'contact', true],
            ['business_address', config('business.address'), 'contact', true],
            ['business_email', config('business.email'), 'contact', true],
            ['business_hours', config('business.hours'), 'contact', true],
            ['bank_name', null, 'payment', false],
            ['bank_account_number', null, 'payment', false],
            ['bank_account_holder', null, 'payment', false],
        ];

        foreach ($settings as [$key, $value, $group, $isPublic]) {
            $setting = Setting::query()->firstOrNew(['key' => $key]);

            // Nilai yang sudah diisi admin tidak ditimpa; nilai kosong
            // diisi bawaan agar email/jam tidak hilang dari footer/kontak.
            if (! $setting->exists || $setting->value === null || trim((string) $setting->value) === '') {
                $setting->value = $value;
            }

            $setting->group = $group;
            $setting->is_public = $isPublic;
            $setting->save();
        }
    }
}
