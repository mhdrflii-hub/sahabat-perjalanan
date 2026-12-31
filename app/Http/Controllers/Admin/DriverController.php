<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Driver;
use App\Services\ActivityLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DriverController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['available', 'unavailable'])],
        ]);

        return view('admin.drivers.index', [
            'filters' => $filters,
            'drivers' => Driver::query()
                ->withCount('bookings')
                ->when($filters['search'] ?? null, function ($query, string $search): void {
                    $query->where(function ($driverQuery) use ($search): void {
                        $driverQuery
                            ->where('name', 'like', '%'.$search.'%');
                        foreach (Customer::whatsappSearchVariants($search) as $variant) {
                            $driverQuery->orWhere('whatsapp', 'like', '%'.$variant.'%');
                        }
                    });
                })
                ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('availability_status', $status))
                ->orderBy('name')
                ->paginate(20)
                ->withQueryString(),
        ]);
    }

    public function show(Driver $driver): View
    {
        return view('admin.drivers.show', [
            'driver' => $driver,
            'bookings' => $driver->bookings()
                ->with('car')
                ->latest('pickup_date')
                ->latest('id')
                ->paginate(20),
        ]);
    }

    public function store(Request $request, ActivityLogger $activity): RedirectResponse
    {
        $data = $this->validated($request);
        DB::transaction(function () use ($data, $activity): void {
            $driver = Driver::query()->create($data);
            $activity->record('driver.created', 'Data Driver '.$driver->name.' ditambahkan.', $driver, [
                'after' => $driver->fresh()->only(array_keys($data)),
            ]);
        });

        return back()->with('status', 'Data Driver berhasil ditambahkan.');
    }

    public function update(Request $request, Driver $driver, ActivityLogger $activity): RedirectResponse
    {
        $data = $this->validated($request);
        $activeBookingWarning = null;
        DB::transaction(function () use ($data, $driver, $activity, &$activeBookingWarning): void {
            $lockedDriver = Driver::query()->whereKey($driver->id)->lockForUpdate()->firstOrFail();
            $before = $lockedDriver->only(array_keys($data));
            if (($data['availability_status'] ?? null) === 'unavailable'
                && $lockedDriver->availability_status !== 'unavailable') {
                $activeCount = $lockedDriver->activeFutureBookingCount();
                if ($activeCount > 0) {
                    $activeBookingWarning = 'Perhatian: driver dijadikan tidak tersedia padahal masih ditugaskan pada '.$activeCount.' booking aktif/mendatang. Periksa booking tersebut dan tugaskan driver lain bila perlu.';
                }
            }
            $lockedDriver->update($data);
            $activity->record('driver.updated', 'Data Driver '.$lockedDriver->name.' diperbarui.', $lockedDriver, [
                'before' => $before,
                'after' => $lockedDriver->fresh()->only(array_keys($data)),
            ]);
        });

        return back()->with('status', 'Data Driver berhasil diperbarui.'.($activeBookingWarning !== null ? ' '.$activeBookingWarning : ''));
    }

    public function destroy(Driver $driver, ActivityLogger $activity): RedirectResponse
    {
        DB::transaction(function () use ($driver, $activity): void {
            $lockedDriver = Driver::query()->whereKey($driver->id)->lockForUpdate()->firstOrFail();

            if ($lockedDriver->bookings()->exists()) {
                throw ValidationException::withMessages([
                    'driver' => 'Driver memiliki riwayat penugasan. Ubah status menjadi tidak tersedia agar riwayat tetap tersimpan.',
                ]);
            }

            $before = $lockedDriver->only(['name', 'whatsapp', 'license_number', 'availability_status', 'admin_notes']);
            $name = $lockedDriver->name;
            $lockedDriver->delete();
            $activity->record('driver.deleted', 'Data Driver '.$name.' dihapus.', $lockedDriver, [
                'before' => $before,
                'after' => [],
            ]);
        });

        return back()->with('status', 'Data Driver dihapus.');
    }

    /**
     * @return array{name: string, whatsapp: string, license_number: ?string, availability_status: string, admin_notes: ?string}
     */
    private function validated(Request $request): array
    {
        // Pemisah titik/spasi/strip diterima, tetapi disimpan tanpa
        // pemisah supaya pencarian nomor admin tetap menemukan driver.
        $whatsapp = $request->input('whatsapp');
        if (is_string($whatsapp) && preg_match('/^\+?[0-9\s().-]+$/', trim($whatsapp)) === 1) {
            $request->merge([
                'whatsapp' => preg_replace('/[\s().-]+/', '', trim($whatsapp)),
            ]);
        }

        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'whatsapp' => ['required', 'string', 'max:25', 'regex:/^(?=(?:\D*\d){9,15}\D*$)\+?[0-9\s().-]+$/'],
            'license_number' => ['nullable', 'string', 'max:100'],
            'availability_status' => ['required', Rule::in(['available', 'unavailable'])],
            'admin_notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'whatsapp.regex' => 'Masukkan nomor WhatsApp yang valid.',
        ]);
    }
}
