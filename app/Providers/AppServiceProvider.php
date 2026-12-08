<?php

namespace App\Providers;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\Setting;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        View::composer([
            'layouts.app',
            'welcome',
            'vehicles.*',
            'services',
            'terms',
            'about',
            'contact',
            'bookings.*',
        ], function ($view): void {
            $settings = Setting::query()
                ->where('is_public', true)
                ->pluck('value', 'key')
                ->all();

            $settings['whatsapp'] = ($settings['whatsapp'] ?? null) ?: config('business.whatsapp');
            $settings['business_address'] = ($settings['business_address'] ?? null) ?: config('business.address');
            $whatsapp = preg_replace('/\D+/', '', $settings['whatsapp']);
            if (is_string($whatsapp) && str_starts_with($whatsapp, '0')) {
                $whatsapp = '62'.substr($whatsapp, 1);
            }

            $view->with('businessSettings', $settings)
                ->with('businessWhatsappUrl', 'https://wa.me/'.$whatsapp);
        });

        View::composer('layouts.admin', function ($view): void {
            $view->with('adminNotificationCounts', [
                'bookings' => Booking::query()
                    ->where('status', BookingStatus::PendingReview)
                    ->count(),
                'payments' => Payment::query()
                    ->where('status', PaymentStatus::Pending)
                    ->count(),
            ]);
        });
    }
}
