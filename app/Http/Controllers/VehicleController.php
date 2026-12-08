<?php

namespace App\Http\Controllers;

use App\Models\Car;
use App\Models\Category;
use App\Models\Pricing;
use App\Services\PricingService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class VehicleController extends Controller
{
    public function home(PricingService $pricing): View
    {
        $featuredSlugs = ['alphard-g', 'pajero-new-at', 'fortuner-gr-at'];
        $cars = Car::query()
            ->where('is_active', true)
            ->whereIn('slug', $featuredSlugs)
            ->with(['pricing', 'images'])
            ->orderByRaw('CASE slug WHEN ? THEN 0 WHEN ? THEN 1 WHEN ? THEN 2 END', $featuredSlugs)
            ->limit(count($featuredSlugs))
            ->get();
        $availableBookingServices = $cars->mapWithKeys(fn (Car $car): array => [
            $car->id => $pricing->availableServiceTypes($car->pricing),
        ])->all();

        return view('welcome', compact('cars', 'availableBookingServices'));
    }

    public function index(Request $request, PricingService $pricing): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:80'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'max_price' => ['nullable', 'integer', 'min:0'],
            'service' => ['nullable', Rule::in(['self_drive', 'with_driver'])],
            'sort' => ['nullable', Rule::in(['price_asc', 'price_desc'])],
        ]);

        $query = Car::query()
            ->where('is_active', true)
            ->with(['pricing', 'category', 'images']);

        if (! empty($filters['search'])) {
            $query->where('name', 'like', '%'.$filters['search'].'%');
        }

        if (! empty($filters['category_id'])) {
            $query->where('category_id', $filters['category_id']);
        }

        $priceField = ($filters['service'] ?? 'self_drive') === 'with_driver'
            ? 'driver_daily_price'
            : 'daily_price';

        if (isset($filters['max_price'])) {
            $query->whereHas('pricing', fn ($pricing) => $pricing
                ->whereNotNull($priceField)
                ->where($priceField, '<=', $filters['max_price']));
        } elseif (($filters['service'] ?? null) === 'with_driver') {
            $query->whereHas('pricing', fn ($pricing) => $pricing
                ->whereNotNull($priceField));
        }

        if (! empty($filters['sort'])) {
            $direction = $filters['sort'] === 'price_asc' ? 'asc' : 'desc';
            $query->orderBy(
                Pricing::query()
                    ->select($priceField)
                    ->whereColumn('pricings.car_id', 'cars.id')
                    ->limit(1),
                $direction,
            );
        } else {
            $query->orderBy('id');
        }

        $cars = $query->get();
        $availableBookingServices = $cars->mapWithKeys(fn (Car $car): array => [
            $car->id => $pricing->availableServiceTypes($car->pricing),
        ])->all();

        return view('vehicles.index', [
            'cars' => $cars,
            'availableBookingServices' => $availableBookingServices,
            'filters' => $filters,
            'categories' => Category::query()->orderBy('name')->get(),
        ]);
    }

    public function show(Car $car, PricingService $pricing): View
    {
        abort_unless($car->is_active, 404);
        $car->load(['pricing', 'category', 'images']);

        $availableBookingServices = $pricing->availableServiceTypes($car->pricing);

        return view('vehicles.show', compact('car', 'availableBookingServices'));
    }
}
