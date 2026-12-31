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
        $prices = $request->validate([
            'daily_price' => ['nullable', 'integer', 'min:1', 'max:999999999'],
            'weekly_price' => ['nullable', 'integer', 'min:1', 'max:999999999'],
            'monthly_price' => ['nullable', 'integer', 'min:1', 'max:999999999'],
            'driver_daily_price' => ['nullable', 'integer', 'min:1', 'max:999999999'],
            'driver_weekly_price' => ['nullable', 'integer', 'min:1', 'max:999999999'],
            'driver_monthly_price' => ['nullable', 'integer', 'min:1', 'max:999999999'],
        ]);

        $car = $pricing->loadMissing('car')->car;
        if ($car->slug === 'alphard-g' || $car->name === 'Alphard G') {
            $prices = array_merge($prices, [
                'daily_price' => null, 'weekly_price' => null, 'monthly_price' => 45000000,
                'driver_daily_price' => null, 'driver_weekly_price' => null, 'driver_monthly_price' => null,
            ]);
        }
        if ($car->slug === 'hiace' || $car->name === 'Hiace') {
            $prices = array_fill_keys(array_keys($prices), null);
        }

        DB::transaction(function () use ($pricing, $prices, $activity): void {
            $lockedPricing = Pricing::query()->whereKey($pricing->id)->lockForUpdate()->firstOrFail();
            $before = $lockedPricing->only(array_keys($prices));
            $lockedPricing->update($prices);
            $activity->record('pricing.updated', 'Harga kendaraan diperbarui.', $lockedPricing, [
                'before' => $before,
                'after' => $lockedPricing->fresh()->only(array_keys($prices)),
            ]);
        });

        return redirect()
            ->route('admin.pricing.index')
            ->with('status', 'Harga berhasil diperbarui.');
    }
    public function store(Car $car): RedirectResponse
    {
        $pricing = Pricing::firstOrCreate(['car_id' => $car->id]);

        return redirect()->route('admin.pricing.edit', $pricing)
            ->with('status', 'Silakan isi tarif '.$car->name.'. Kolom yang belum diketahui client boleh dikosongkan.');
    }
}
