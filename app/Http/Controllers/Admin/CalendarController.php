<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Car;
use App\Models\CarMaintenancePeriod;
use App\Services\ActivityLogger;
use App\Services\AvailabilityService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CalendarController extends Controller
{
    public function index(Request $request, AvailabilityService $availability): View
    {
        $validated = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
        ]);
        $month = Carbon::createFromFormat('!Y-m', $validated['month'] ?? today()->format('Y-m'));
        $startDate = $month->copy()->startOfMonth();
        $endDate = $month->copy()->endOfMonth();
        $cars = Car::query()->orderBy('name')->get();

        return view('admin.calendar.index', [
            'cars' => $cars,
            'dates' => collect(range(0, $month->daysInMonth - 1))
                ->map(fn (int $offset): Carbon => $startDate->copy()->addDays($offset)),
            'availability' => $availability->availabilityForCars($cars, $startDate, $endDate),
            'maintenancePeriods' => CarMaintenancePeriod::query()
                ->with('car:id,name')
                ->whereDate('start_date', '<=', $endDate->toDateString())
                ->whereDate('end_date', '>=', $startDate->toDateString())
                ->orderBy('start_date')
                ->get(),
            'month' => $month,
        ]);
    }

    public function storeMaintenance(
        Request $request,
        AvailabilityService $availability,
        ActivityLogger $activity,
    ): RedirectResponse {
        $validated = $request->validate([
            'car_id' => ['required', 'integer', 'exists:cars,id'],
            // Batas wajar: perawatan tidak dijadwalkan bertahun-tahun
            // ke belakang/depan, dan rentang raksasa tidak boleh membuat
            // perhitungan ketersediaan per hari berjalan tanpa batas.
            'start_date' => [
                'required', 'date_format:Y-m-d',
                'after_or_equal:'.today()->subYear()->toDateString(),
                'before_or_equal:'.today()->addYear()->toDateString(),
            ],
            'end_date' => [
                'required', 'date_format:Y-m-d', 'after_or_equal:start_date',
                'before_or_equal:'.today()->addYears(2)->toDateString(),
            ],
            'unit_count' => ['required', 'integer', 'min:1', 'max:100'],
            'note' => ['nullable', 'string', 'max:255'],
        ], [
            'start_date.after_or_equal' => 'Tanggal mulai perawatan tidak boleh lebih dari 1 tahun yang lalu.',
            'start_date.before_or_equal' => 'Tanggal mulai perawatan maksimal 1 tahun dari hari ini.',
            'end_date.before_or_equal' => 'Tanggal selesai perawatan terlalu jauh. Periksa kembali rentangnya.',
        ]);

        $maintenanceDays = Carbon::parse($validated['start_date'])
            ->diffInDays(Carbon::parse($validated['end_date'])) + 1;
        if ($maintenanceDays > 366) {
            throw ValidationException::withMessages([
                'end_date' => 'Rentang perawatan maksimal 366 hari. Untuk perawatan lebih lama, buat jadwal baru setelah jadwal ini selesai.',
            ]);
        }

        DB::transaction(function () use ($validated, $availability, $activity): void {
            $car = Car::query()->whereKey($validated['car_id'])->lockForUpdate()->firstOrFail();
            $unitCount = (int) $validated['unit_count'];

            if ($unitCount > $car->unit_count) {
                throw ValidationException::withMessages([
                    'unit_count' => 'Jumlah unit perawatan tidak boleh melebihi jumlah unit kendaraan.',
                ]);
            }

            $days = $availability->availabilityForRange(
                $car,
                Carbon::parse($validated['start_date']),
                Carbon::parse($validated['end_date']),
            );

            foreach ($days as $date => $day) {
                if ($unitCount > $day['available_units']) {
                    throw ValidationException::withMessages([
                        'unit_count' => "Jumlah unit yang masih tersedia tidak mencukupi pada {$date}.",
                    ]);
                }
            }

            $period = $car->maintenancePeriods()->create([
                'start_date' => $validated['start_date'],
                'end_date' => $validated['end_date'],
                'unit_count' => $unitCount,
                'note' => $validated['note'] ?? null,
            ]);

            $activity->record('car.maintenance_created', 'Jadwal perawatan '.$car->name.' ditambahkan.', $period, [
                'after' => $period->only(['car_id', 'start_date', 'end_date', 'unit_count', 'note']),
            ]);
        });

        return redirect()
            ->route('admin.calendar.index', ['month' => substr($validated['start_date'], 0, 7)])
            ->with('status', 'Jadwal perawatan berhasil disimpan.');
    }

    public function destroyMaintenance(
        CarMaintenancePeriod $period,
        ActivityLogger $activity,
    ): RedirectResponse {
        $month = substr($period->start_date->toDateString(), 0, 7);

        DB::transaction(function () use ($period, $activity): void {
            Car::query()->whereKey($period->car_id)->lockForUpdate()->firstOrFail();
            $lockedPeriod = CarMaintenancePeriod::query()
                ->whereKey($period->id)
                ->lockForUpdate()
                ->firstOrFail();
            $before = $lockedPeriod->only(['car_id', 'start_date', 'end_date', 'unit_count', 'note']);
            $lockedPeriod->delete();

            $activity->record('car.maintenance_deleted', 'Jadwal perawatan kendaraan dihapus.', $lockedPeriod, [
                'before' => $before,
                'after' => [],
            ]);
        });

        return redirect()
            ->route('admin.calendar.index', ['month' => $month])
            ->with('status', 'Jadwal perawatan dihapus.');
    }
}
