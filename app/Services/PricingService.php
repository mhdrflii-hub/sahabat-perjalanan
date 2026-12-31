<?php

namespace App\Services;

use App\Models\Pricing;
use Illuminate\Validation\ValidationException;

class PricingService
{
    /**
     * @var array<string, array<int, array{0: string, 1: string}>>
     */
    private const SERVICE_RATES = [
        'self_drive' => [
            30 => ['monthly', 'monthly_price'],
            7 => ['weekly', 'weekly_price'],
            1 => ['daily', 'daily_price'],
        ],
        'with_driver' => [
            30 => ['monthly', 'driver_monthly_price'],
            7 => ['weekly', 'driver_weekly_price'],
            1 => ['daily', 'driver_daily_price'],
        ],
    ];

    /**
     * @return list<string>
     */
    public function availableServiceTypes(?Pricing $pricing): array
    {
        if ($pricing === null) {
            return [];
        }

        $serviceTypes = [];

        foreach (array_keys(self::SERVICE_RATES) as $serviceType) {
            foreach (self::SERVICE_RATES[$serviceType] as [, $column]) {
                if ($pricing->{$column} !== null && $pricing->{$column} > 0) {
                    $serviceTypes[] = $serviceType;

                    break;
                }
            }
        }

        return $serviceTypes;
    }

    /**
     * Calculate the lowest available tariff combination for a whole number of rental days.
     *
     * @return array{total: int, days: int, covered_days: int, price_capped: bool, cap_note: ?string, items: list<array{unit: string, days: int, quantity: int, unit_price: int, subtotal: int}>}
     */
    public function calculate(Pricing $pricing, int $days, string $serviceType): array
    {
        $rates = [];
        $columns = self::SERVICE_RATES[$serviceType] ?? self::SERVICE_RATES['self_drive'];

        foreach ($columns as $unitDays => [$unit, $column]) {
            $price = $pricing->{$column};
            if ($price !== null && $price > 0) {
                $rates[$unitDays] = ['unit' => $unit, 'price' => $price];
            }
        }

        // Durasi yang memang bisa dihitung persis tidak boleh lebih mahal
        // daripada paket yang lebih panjang: misalnya 29 hari dibatasi
        // tarif bulanan dan 6 hari dibatasi tarif mingguan bila paket
        // berikutnya lebih murah. Durasi yang tidak bisa dihitung persis
        // tetap ditolak, sehingga Alphard yang hanya punya tarif bulanan
        // tetap khusus kelipatan 30 hari dan tidak terbuka untuk 29 hari.
        $maxCoveredDays = $days + 29;
        $costs = array_fill(0, $maxCoveredDays + 1, PHP_INT_MAX);
        $previous = array_fill(0, $maxCoveredDays + 1, null);
        $costs[0] = 0;

        for ($coveredDays = 1; $coveredDays <= $maxCoveredDays; $coveredDays++) {
            foreach ($rates as $unitDays => $rate) {
                $priorDays = $coveredDays - $unitDays;
                if ($priorDays < 0 || $costs[$priorDays] === PHP_INT_MAX) {
                    continue;
                }

                $candidate = $costs[$priorDays] + $rate['price'];
                if ($candidate < $costs[$coveredDays]) {
                    $costs[$coveredDays] = $candidate;
                    $previous[$coveredDays] = [
                        'prior_days' => $priorDays,
                        'unit_days' => $unitDays,
                    ];
                }
            }
        }

        if ($costs[$days] === PHP_INT_MAX) {
            throw ValidationException::withMessages([
                'service_type' => 'Tarif untuk layanan atau durasi ini belum tersedia. Silakan hubungi admin.',
            ]);
        }

        $coveredDays = $days;
        for ($candidateDays = $days + 1; $candidateDays <= $maxCoveredDays; $candidateDays++) {
            if ($costs[$candidateDays] < $costs[$coveredDays]) {
                $coveredDays = $candidateDays;
            }
        }

        $items = [];
        $remainingDays = $coveredDays;
        while ($remainingDays > 0) {
            $selection = $previous[$remainingDays];
            $unitDays = $selection['unit_days'];
            $unit = $rates[$unitDays]['unit'];

            if (isset($items[$unit])) {
                $items[$unit]['quantity']++;
                $items[$unit]['subtotal'] += $rates[$unitDays]['price'];
            } else {
                $items[$unit] = [
                    'unit' => $unit,
                    'days' => $unitDays,
                    'quantity' => 1,
                    'unit_price' => $rates[$unitDays]['price'],
                    'subtotal' => $rates[$unitDays]['price'],
                ];
            }

            $remainingDays = $selection['prior_days'];
        }

        $items = array_values($items);
        usort($items, fn (array $a, array $b): int => $b['days'] <=> $a['days']);
        $priceCapped = $coveredDays > $days;

        return [
            'total' => $costs[$coveredDays],
            'days' => $days,
            'covered_days' => $coveredDays,
            'price_capped' => $priceCapped,
            'cap_note' => $priceCapped
                ? 'Harga dibatasi tarif paket berikutnya: paket mencakup '.$coveredDays.' hari untuk durasi sewa '.$days.' hari, jadi totalnya tidak lebih mahal dari paket yang lebih panjang.'
                : null,
            'items' => $items,
        ];
    }
}
