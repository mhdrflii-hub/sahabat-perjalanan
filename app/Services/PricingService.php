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
     * @return array{total: int, days: int, items: list<array{unit: string, days: int, quantity: int, unit_price: int}>}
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

        $costs = array_fill(0, $days + 1, PHP_INT_MAX);
        $previous = array_fill(0, $days + 1, null);
        $costs[0] = 0;

        for ($coveredDays = 1; $coveredDays <= $days; $coveredDays++) {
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

        $items = [];
        $remainingDays = $days;
        while ($remainingDays > 0) {
            $selection = $previous[$remainingDays];
            $unitDays = $selection['unit_days'];
            $unit = $rates[$unitDays]['unit'];

            if (isset($items[$unit])) {
                $items[$unit]['quantity']++;
            } else {
                $items[$unit] = [
                    'unit' => $unit,
                    'days' => $unitDays,
                    'quantity' => 1,
                    'unit_price' => $rates[$unitDays]['price'],
                ];
            }

            $remainingDays = $selection['prior_days'];
        }

        return [
            'total' => $costs[$days],
            'days' => $days,
            'items' => array_values($items),
        ];
    }
}
