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

        $activeBookingWarning = null;

        try {
            DB::transaction(function () use ($data, $request, $car, &$storedPaths, $activity, $carFields, &$activeBookingWarning): void {
                $lockedCar = Car::query()->whereKey($car->id)->lockForUpdate()->firstOrFail();
                $before = $lockedCar->only($carFields);

                $newUnitCount = (int) ($data['unit_count'] ?? $lockedCar->unit_count);
                if ($newUnitCount < (int) $lockedCar->unit_count) {
                    $peak = $lockedCar->peakActiveBookingUnits();
                    if ($newUnitCount < $peak) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            'unit_count' => 'Jumlah unit tidak dapat diturunkan di bawah '.$peak.' karena ada booking aktif/terkonfirmasi yang memakai unit bersamaan.',
                        ]);
                    }
                }

                if (($data['is_active'] ?? true) == false && $lockedCar->is_active) {
                    $activeCount = $lockedCar->activeFutureBookingCount();
                    if ($activeCount > 0) {
                        $activeBookingWarning = 'Perhatian: kendaraan dinonaktifkan padahal masih ada '.$activeCount.' booking aktif/mendatang. Booking tersebut tidak dapat dikonfirmasi selama kendaraan nonaktif.';
                    }
                }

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
            ->with('status', 'Informasi kendaraan berhasil diperbarui.'.($activeBookingWarning !== null ? ' '.$activeBookingWarning : ''));
    }

    public function deactivate(Car $car, ActivityLogger $activity): RedirectResponse
    {
        $activeCount = DB::transaction(function () use ($car, $activity): int {
            $lockedCar = Car::query()->whereKey($car->id)->lockForUpdate()->firstOrFail();
            $activeCount = $lockedCar->activeFutureBookingCount();
            $before = $lockedCar->only(['is_active']);
            $lockedCar->update(['is_active' => false]);
            $activity->record('car.deactivated', 'Kendaraan '.$lockedCar->name.' dinonaktifkan.', $lockedCar, [
                'before' => $before,
                'after' => $lockedCar->fresh()->only(['is_active']),
            ]);

            return $activeCount;
        });

        return redirect()
            ->route('admin.cars.index')
            ->with('status', 'Kendaraan dinonaktifkan tanpa menghapus riwayat booking.'
                .($activeCount > 0
                    ? ' Perhatian: masih ada '.$activeCount.' booking aktif/mendatang; booking tersebut tidak dapat dikonfirmasi selama kendaraan nonaktif.'
                    : ''));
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
            $this->stripExif($image);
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

    /**
     * Tulis ulang gambar via GD agar metadata EXIF (termasuk lokasi) tidak
     * ikut tersimpan. Fail-closed: bila GD tidak tersedia atau gambar gagal
     * didekode/ditulis ulang, upload ditolak — file asli ber-GPS tidak
     * pernah disimpan.
     */
    private function stripExif(UploadedFile $image): void
    {
        $fail = fn (): never => throw \Illuminate\Validation\ValidationException::withMessages([
            'images' => 'Foto kendaraan gagal diproses untuk menghapus metadata lokasi. Coba foto lain atau hubungi admin sistem.',
        ]);

        if (! extension_loaded('gd')) {
            $fail();
        }

        $path = $image->getRealPath();
        $mime = $image->getMimeType();

        if (! is_string($path) || $path === '') {
            $fail();
        }

        $resource = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($path),
            'image/png' => @imagecreatefrompng($path),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
            default => false,
        };

        if ($resource === false) {
            $fail();
        }

        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $exif = @exif_read_data($path);
            $orientation = (int) ($exif['Orientation'] ?? 1);

            // Koreksi orientasi termasuk mirror (2, 4, 5, 7).
            $flip = match ($orientation) {
                2, 5, 7 => IMG_FLIP_HORIZONTAL,
                4 => IMG_FLIP_VERTICAL,
                default => null,
            };
            $angle = match ($orientation) {
                3 => 180,
                5, 6 => -90,
                7, 8 => 90,
                default => 0,
            };

            if ($angle !== 0) {
                $rotated = @imagerotate($resource, $angle, 0);
                if ($rotated === false) {
                    imagedestroy($resource);
                    $fail();
                }
                imagedestroy($resource);
                $resource = $rotated;
            }

            if ($flip !== null && ! @imageflip($resource, $flip)) {
                imagedestroy($resource);
                $fail();
            }
        }

        if (in_array($mime, ['image/png', 'image/webp'], true)) {
            imagealphablending($resource, false);
            imagesavealpha($resource, true);
        }

        $written = match ($mime) {
            'image/jpeg' => @imagejpeg($resource, $path, 90),
            'image/png' => @imagepng($resource, $path),
            'image/webp' => function_exists('imagewebp') ? @imagewebp($resource, $path, 90) : false,
            default => false,
        };
        imagedestroy($resource);

        if (! $written) {
            $fail();
        }
    }
}
