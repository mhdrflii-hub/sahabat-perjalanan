<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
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
        'whatsapp' => ['label' => 'WhatsApp resmi', 'group' => 'contact', 'rules' => ['nullable', 'string', 'max:25']],
        'business_address' => ['label' => 'Alamat operasional', 'group' => 'contact', 'rules' => ['nullable', 'string', 'max:255']],
        'business_email' => ['label' => 'Email bisnis', 'group' => 'contact', 'rules' => ['nullable', 'email', 'max:255']],
        'business_hours' => ['label' => 'Jam operasional', 'group' => 'contact', 'rules' => ['nullable', 'string', 'max:255']],
        'bank_name' => ['label' => 'Nama bank', 'group' => 'payment', 'rules' => ['nullable', 'string', 'max:100']],
        'bank_account_number' => ['label' => 'Nomor rekening', 'group' => 'payment', 'rules' => ['nullable', 'string', 'max:50']],
        'bank_account_holder' => ['label' => 'Nama pemilik rekening', 'group' => 'payment', 'rules' => ['nullable', 'string', 'max:100']],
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
        $rules['whatsapp'][] = static function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_string($value)) {
                return;
            }

            $digits = preg_replace('/\D/', '', $value);

            if (! preg_match('/^\+?[0-9](?:[0-9 -]|\([0-9 -]+\))*[0-9]$/', $value)
                || ! is_string($digits)
                || strlen($digits) < 9
                || strlen($digits) > 15) {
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
                    $before[$key] = $previousValue;
                    $after[$key] = $newValue;
                }

                Setting::query()->updateOrCreate(
                    ['key' => $key],
                    [
                        'value' => $newValue,
                        'group' => $field['group'],
                        'is_public' => true,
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
