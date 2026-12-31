<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Setting;
use App\Services\ActivityLogger;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SettingsController extends Controller
{
    private const array FIELDS = [
        'whatsapp' => ['public' => true, 'label' => 'WhatsApp resmi', 'group' => 'contact', 'rules' => ['nullable', 'string', 'max:25']],
        'business_address' => ['public' => true, 'label' => 'Alamat operasional', 'group' => 'contact', 'rules' => ['nullable', 'string', 'max:255']],
        'business_email' => ['public' => true, 'label' => 'Email bisnis', 'group' => 'contact', 'rules' => ['nullable', 'email', 'max:255']],
        'business_hours' => ['public' => true, 'label' => 'Jam operasional', 'group' => 'contact', 'rules' => ['nullable', 'string', 'max:255']],
        'bank_name' => ['public' => false, 'label' => 'Nama bank', 'group' => 'payment', 'rules' => ['nullable', 'string', 'max:100']],
        'bank_account_number' => ['public' => false, 'label' => 'Nomor rekening', 'group' => 'payment', 'rules' => ['nullable', 'string', 'max:50']],
        'bank_account_holder' => ['public' => false, 'label' => 'Nama pemilik rekening', 'group' => 'payment', 'rules' => ['nullable', 'string', 'max:100']],
    ];

    public function index(): View
    {
        return view('admin.settings.index', [
            'fields' => self::FIELDS,
            'settings' => Setting::query()->pluck('value', 'key'),
        ]);
    }

    public function update(Request $request, ActivityLogger $activity): RedirectResponse
    {
        $rules = [];
        foreach (self::FIELDS as $key => $field) {
            $rules[$key] = $field['rules'];
        }
        // Format 8xxx/08xxx/+62xxx diterima lalu disimpan ternormalisasi
        // 628xxx; selain itu ditolak supaya tombol wa.me tidak rusak.
        if (is_string($request->input('whatsapp')) && trim($request->input('whatsapp')) !== ''
            && preg_match('/^\+?[0-9\s().-]+$/', trim($request->input('whatsapp'))) === 1) {
            $request->merge([
                'whatsapp' => Customer::normalizeWhatsapp($request->input('whatsapp')),
            ]);
        }
        $rules['whatsapp'][] = static function (string $attribute, mixed $value, Closure $fail): void {
            if ($value === null || $value === '') {
                return;
            }
            if (! is_string($value) || preg_match('/^628\d{8,11}$/', $value) !== 1) {
                $fail('validation.whatsapp')->translate();
            }
        };

        $data = $request->validate($rules);

        DB::transaction(function () use ($data, $activity): void {
            $storedValues = Setting::query()
                ->whereIn('key', array_keys(self::FIELDS))
                ->pluck('value', 'key')
                ->all();
            $before = [];
            $after = [];

            foreach (self::FIELDS as $key => $field) {
                $newValue = $data[$key] ?? null;
                $previousValue = $storedValues[$key] ?? null;

                if ($previousValue !== $newValue) {
                    // Nilai rekening tidak pernah dicatat ke activity log.
                    $isBankField = str_starts_with($key, 'bank_');
                    $before[$key] = $isBankField && $previousValue !== null && $previousValue !== '' ? '[disembunyikan]' : $previousValue;
                    $after[$key] = $isBankField && $newValue !== null && $newValue !== '' ? '[disembunyikan]' : $newValue;
                }

                Setting::query()->updateOrCreate(
                    ['key' => $key],
                    [
                        'value' => $newValue,
                        'group' => $field['group'],
                        'is_public' => $field['public'],
                    ],
                );
            }

            $activity->record('settings.updated', 'Pengaturan kontak dan pembayaran diperbarui.', null, [
                'before' => $before,
                'after' => $after,
            ]);
        });

        return back()->with('status', 'Pengaturan website berhasil diperbarui.');
    }
}
