<?php

namespace App\Http\Controllers;

use App\Models\Car;
use App\Models\Category;
use App\Models\Pricing;
use App\Services\AvailabilityService;
use App\Services\PricingService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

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

    public function index(Request $request, PricingService $pricing): View|RedirectResponse
    {
        // Terima ketikan harga ala Indonesia: 500.000, Rp500.000, 500000.
        $maxPrice = $request->input('max_price');
        if (is_string($maxPrice)) {
            $cleaned = str_replace([' ', "\u{00A0}"], '', trim($maxPrice));
            $cleaned = preg_replace('/^rp/i', '', $cleaned) ?? $cleaned;
            if (preg_match('/^\d{1,3}(\.\d{3})+$/', $cleaned) === 1 || preg_match('/^\d+$/', $cleaned) === 1) {
                $request->merge(['max_price' => str_replace('.', '', $cleaned)]);
            }
        }

        try {
            $filters = $request->validate([
                'search' => ['nullable', 'string', 'max:80'],
                'category_id' => ['nullable', 'integer', 'exists:categories,id'],
                'max_price' => ['nullable', 'integer', 'min:1'],
                'service' => ['nullable', Rule::in(['self_drive', 'with_driver'])],
                'sort' => ['nullable', Rule::in(['price_asc', 'price_desc'])],
            ], [
                'search.max' => 'Kata kunci pencarian maksimal 80 karakter.',
                'category_id.integer' => 'Pilihan kategori tidak valid.',
                'category_id.exists' => 'Kategori yang dipilih tidak tersedia.',
                'max_price.integer' => 'Harga harian maksimal harus berupa angka, contoh 500.000.',
                'max_price.min' => 'Harga harian maksimal harus lebih dari 0.',
                'service.in' => 'Pilihan layanan tidak valid.',
                'sort.in' => 'Pilihan urutan harga tidak valid.',
            ]);
        } catch (ValidationException $exception) {
            // Filter lain yang valid (pencarian/kategori/urutan/layanan)
            // tetap diterapkan; hanya field yang error yang dibuang dari
            // query. Isian mentah tetap terbawa sebagai old input agar
            // pelanggan bisa membetulkan harga tanpa kehilangan filter.
            $invalidFields = array_keys($exception->errors());
            $validFilters = collect($request->only([
                'search', 'category_id', 'max_price', 'service', 'sort',
            ]))->reject(fn ($value, string $field): bool => in_array($field, $invalidFields, true)
                || $value === null || $value === '' || is_array($value))->all();

            return redirect()->to(route('vehicles.index', $validFilters).'#filter-form-errors')
                ->withErrors($exception->errors())
                ->withInput($request->except(['_token']));
        }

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
                ->where($priceField, '>', 0)
                ->where($priceField, '<=', $filters['max_price']));
        } elseif (($filters['service'] ?? null) === 'with_driver') {
            $query->whereHas('pricing', fn ($pricing) => $pricing
                ->whereNotNull($priceField)
                ->where($priceField, '>', 0));
        }

        if (! empty($filters['sort'])) {
            $direction = $filters['sort'] === 'price_asc' ? 'asc' : 'desc';
            $priceSubquery = Pricing::query()
                ->select($priceField)
                ->whereColumn('pricings.car_id', 'cars.id')
                ->limit(1);
            // Mobil tanpa harga harian (Alphard/Hiace) selalu di belakang,
            // bukan dianggap termurah karena NULL.
            $query->orderByRaw('CASE WHEN ('.$priceSubquery->toSql().') IS NULL OR ('.$priceSubquery->toSql().') <= 0 THEN 1 ELSE 0 END')
                ->orderBy($priceSubquery, $direction);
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
            'categories' => Category::query()
                ->whereHas('cars', fn ($cars) => $cars->where('is_active', true))
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function show(Car $car, PricingService $pricing): View
    {
        abort_unless($car->is_active, 404);
        $car->load(['pricing', 'category', 'images']);

        $availableBookingServices = $pricing->availableServiceTypes($car->pricing);

        return view('vehicles.show', compact('car', 'availableBookingServices'));
    }

    public function availability(
        Request $request,
        Car $car,
        AvailabilityService $availability,
    ): JsonResponse {
        abort_unless($car->is_active, 404);

        $validated = $request->validate([
            'start_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ]);
        $startDate = Carbon::parse($validated['start_date']);
        $endDate = Carbon::parse($validated['end_date']);

        if ($startDate->diffInDays($endDate) > 90) {
            throw ValidationException::withMessages([
                'end_date' => 'Rentang ketersediaan maksimal 90 hari.',
            ]);
        }

        $dates = $availability->availabilityForRange($car, $startDate, $endDate);

        return response()->json([
            'car' => ['slug' => $car->slug],
            'availability' => collect($dates)->map(fn (array $day, string $date): array => [
                'date' => $date,
                'available' => $day['available_units'] > 0,
            ])->values(),
        ])->header('Cache-Control', 'no-store');
    }
}
