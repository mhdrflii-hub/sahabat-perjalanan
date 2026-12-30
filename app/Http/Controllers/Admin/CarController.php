<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCarRequest;
use App\Http\Requests\UpdateCarRequest;
use App\Models\Car;
use App\Models\CarImage;
use App\Models\Category;
use App\Services\ActivityLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class CarController extends Controller
{
    public function index(): View
    {
        return view('admin.cars.index', [
            'cars' => Car::query()
                ->with(['category', 'pricing'])
                ->withCount(['bookings as current_booking_count' => function ($query): void {
                    $query
                        ->whereIn('status', BookingStatus::blockingValues())
                        ->whereDate('pickup_date', '<=', today())
                        ->whereDate('return_date', '>=', today())
                        ->where(function ($availability): void {
                            $availability
                                ->whereIn('status', [
                                    BookingStatus::PaymentVerification->value,
                                    BookingStatus::Confirmed->value,
                                    BookingStatus::Ongoing->value,
                                ])
                                ->orWhere(function ($hold): void {
                                    $hold->whereIn('status', [
                                        BookingStatus::PendingReview->value,
                                        BookingStatus::AwaitingPayment->value,
                                    ])->where(function ($expiry): void {
                                        $expiry->whereNull('expires_at')->orWhere('expires_at', '>', now());
                                    });
                                });
                        });
                }])
                ->orderBy('name')
                ->paginate(20),
        ]);
    }

    public function create(): View
    {
        return view('admin.cars.create', [
            'car' => new Car(['is_active' => true]),
            'categories' => Category::query()->orderBy('name')->get(),
        ]);
    }

    public function store(StoreCarRequest $request, ActivityLogger $activity): RedirectResponse
    {
        $data = $this->normalize($request->validated());
        $storedPaths = [];

        try {
            $car = DB::transaction(function () use ($data, $request, &$storedPaths, $activity): Car {
                $car = Car::query()->create(Arr::only($data, [
                    'name',
                    'slug',
                    'category_id',
                    'make',
                    'model',
                    'year',
                    'transmission',
                    'fuel_type',
                    'passenger_capacity',
                    'luggage_capacity',
                    'unit_count',
                    'description',
                    'features',
                    'is_active',
                ]));

                $car->pricing()->create([
                    'daily_price' => null,
                    'weekly_price' => null,
                    'monthly_price' => null,
                ]);

                $this->storeImages($car, $request->file('images', []), $storedPaths);
                $activity->record('car.created', 'Kendaraan '.$car->name.' ditambahkan.', $car, [
                    'after' => $car->only([
                        'name',
                        'slug',
                        'category_id',
                        'make',
                        'model',
                        'year',
                        'transmission',
                        'fuel_type',
                        'passenger_capacity',
                        'luggage_capacity',
                        'unit_count',
                        'description',
                        'features',
                        'is_active',
                    ]),
                ]);

                return $car;
            });
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($storedPaths);
            throw $exception;
        }

        return redirect()
            ->route('admin.cars.edit', $car)
            ->with('status', 'Kendaraan dibuat. Lengkapi harga setelah dikonfirmasi.');
    }

    public function edit(Car $car): View
    {
        return view('admin.cars.edit', [
            'car' => $car->load(['images', 'category']),
            'categories' => Category::query()->orderBy('name')->get(),
        ]);
    }

    public function update(UpdateCarRequest $request, Car $car, ActivityLogger $activity): RedirectResponse
    {
        $data = $this->normalize($request->validated());
        $storedPaths = [];
        $carFields = [
            'name',
            'slug',
            'category_id',
            'make',
            'model',
            'year',
            'transmission',
            'fuel_type',
            'passenger_capacity',
            'luggage_capacity',
            'unit_count',
            'description',
            'features',
            'is_active',
        ];

        try {
            DB::transaction(function () use ($data, $request, $car, &$storedPaths, $activity, $carFields): void {
                $lockedCar = Car::query()->whereKey($car->id)->lockForUpdate()->firstOrFail();
                $before = $lockedCar->only($carFields);
                $lockedCar->update(Arr::only($data, $carFields));

                $this->storeImages($lockedCar, $request->file('images', []), $storedPaths);
                $activity->record('car.updated', 'Informasi kendaraan '.$lockedCar->name.' diperbarui.', $lockedCar, [
                    'before' => $before,
                    'after' => $lockedCar->fresh()->only($carFields),
                ]);
            });
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($storedPaths);
            throw $exception;
        }

        return redirect()
            ->route('admin.cars.edit', $car)
            ->with('status', 'Informasi kendaraan berhasil diperbarui.');
    }

    public function deactivate(Car $car, ActivityLogger $activity): RedirectResponse
    {
        DB::transaction(function () use ($car, $activity): void {
            $lockedCar = Car::query()->whereKey($car->id)->lockForUpdate()->firstOrFail();
            $before = $lockedCar->only(['is_active']);
            $lockedCar->update(['is_active' => false]);
            $activity->record('car.deactivated', 'Kendaraan '.$lockedCar->name.' dinonaktifkan.', $lockedCar, [
                'before' => $before,
                'after' => $lockedCar->fresh()->only(['is_active']),
            ]);
        });

        return redirect()
            ->route('admin.cars.index')
            ->with('status', 'Kendaraan dinonaktifkan tanpa menghapus riwayat booking.');
    }

    public function destroyImage(CarImage $image, ActivityLogger $activity): RedirectResponse
    {
        $path = DB::transaction(function () use ($image, $activity): string {
            $lockedImage = CarImage::query()->whereKey($image->id)->lockForUpdate()->firstOrFail();
            $before = $lockedImage->only(['image_path', 'alt_text', 'sort_order']);
            $path = $lockedImage->image_path;
            $lockedImage->delete();
            $activity->record('car.image_deleted', 'Foto kendaraan '.$lockedImage->car_id.' dihapus.', $lockedImage, [
                'before' => $before,
                'after' => [],
            ]);

            return $path;
        });

        Storage::disk('public')->delete($path);

        return back()->with('status', 'Foto kendaraan dihapus.');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalize(array $data): array
    {
        $data['features'] = array_values(array_filter(array_map(
            'trim',
            preg_split('/\R/', $data['features'] ?? '') ?: [],
        )));

        return $data;
    }

    /**
     * @param  list<UploadedFile>  $images
     * @param  list<string>  $storedPaths
     */
    private function storeImages(Car $car, array $images, array &$storedPaths): void
    {
        foreach ($images as $image) {
            $path = $image->store('cars', 'public');
            if (! is_string($path) || $path === '') {
                throw new RuntimeException('Foto kendaraan gagal disimpan.');
            }

            $storedPaths[] = $path;
            $car->images()->create([
                'image_path' => $path,
                'alt_text' => $car->name,
            ]);
        }
    }
}
