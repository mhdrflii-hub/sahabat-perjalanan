<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Car;
use App\Models\Pricing;
use App\Services\ActivityLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PricingController extends Controller
{
    public function index(): View
    {
        return view('admin.pricing.index', [
            'pricings' => Pricing::query()->with('car')->orderBy('car_id')->get(),
        ]);
    }

    public function edit(Pricing $pricing): View
    {
        return view('admin.pricing.edit', [
            'pricing' => $pricing->load('car'),
        ]);
    }

    public function update(Request $request, Pricing $pricing, ActivityLogger $activity): RedirectResponse
    {
        $validatedPrices = $request->validate([
            'daily_price' => ['nullable', 'integer', 'min:1', 'max:999999999'],
            'weekly_price' => ['nullable', 'integer', 'min:1', 'max:999999999'],
            'monthly_price' => ['nullable', 'integer', 'min:1', 'max:999999999'],
            'driver_daily_price' => ['nullable', 'integer', 'min:1', 'max:999999999'],
            'driver_weekly_price' => ['nullable', 'integer', 'min:1', 'max:999999999'],
            'driver_monthly_price' => ['nullable', 'integer', 'min:1', 'max:999999999'],
        ]);

        DB::transaction(function () use ($pricing, $validatedPrices, $activity): void {
            // Kunci mobil dulu (urutan yang sama dengan CarController),
            // lalu baris harga, agar invariant Alphard/Hiace yang
            // ditegakkan dan snapshot before/after konsisten.
            $lockedCar = Car::query()->whereKey($pricing->car_id)->lockForUpdate()->firstOrFail();
            $lockedPricing = Pricing::query()->whereKey($pricing->id)->lockForUpdate()->firstOrFail();
            $before = $lockedPricing->only(Pricing::PRICE_FIELDS);
            $prices = array_merge($validatedPrices, $lockedCar->enforcedPricing() ?? []);
            $lockedPricing->update($prices);
            // Audit trail harga: angka saja, id dan nama mobil.
            // Snapshot selalu keenam field, termasuk hasil invariant.
            $activity->record('pricing.updated', 'Harga '.$lockedCar->name.' diperbarui.', $lockedPricing, [
                'car_id' => $lockedCar->id,
                'car_name' => $lockedCar->name,
                'invariant' => self::invariantName($lockedCar),
                'before' => $before,
                'after' => $lockedPricing->fresh()->only(Pricing::PRICE_FIELDS),
            ]);
        });

        return redirect()
            ->route('admin.pricing.index')
            ->with('status', 'Harga berhasil diperbarui.');
    }

    public function store(Car $car, ActivityLogger $activity): RedirectResponse
    {
        $pricing = DB::transaction(function () use ($car, $activity): Pricing {
            $lockedCar = Car::query()->whereKey($car->id)->lockForUpdate()->firstOrFail();
            $pricing = Pricing::query()->firstOrCreate(['car_id' => $lockedCar->id]);

            // Baris harga baru untuk mobil invariant langsung berisi
            // tarif terkunci (Alphard bulanan / Hiace kosong); catat
            // before/after-nya. Mobil biasa yang tarifnya masih kosong
            // belum mengalami perubahan harga.
            if ($pricing->wasRecentlyCreated && $lockedCar->enforcedPricing() !== null) {
                $activity->record('pricing.created', 'Harga '.$lockedCar->name.' dibuat mengikuti tarif terkunci.', $pricing, [
                    'car_id' => $lockedCar->id,
                    'car_name' => $lockedCar->name,
                    'invariant' => self::invariantName($lockedCar),
                    'before' => array_fill_keys(Pricing::PRICE_FIELDS, null),
                    'after' => $pricing->fresh()->only(Pricing::PRICE_FIELDS),
                ]);
            }

            return $pricing;
        });

        return redirect()->route('admin.pricing.edit', $pricing)
            ->with('status', 'Silakan isi tarif '.$car->name.'. Kolom yang belum diketahui client boleh dikosongkan.');
    }

    private static function invariantName(Car $car): ?string
    {
        return match (true) {
            $car->isAlphardG() => 'alphard',
            $car->isHiace() => 'hiace',
            default => null,
        };
    }
}
