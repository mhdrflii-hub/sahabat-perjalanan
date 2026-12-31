<?php

namespace App\Providers;

use App\Models\Faq;
use App\Models\RentalRequirement;
use App\Models\Setting;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\URL;use Illuminate\Support\ServiceProvider;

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
        if ($this->app->environment('production')) { URL::forceScheme('https'); } View::composer([
            'layouts.app',
            'welcome',
            'vehicles.*',
            'services',
            'terms',
            'about',
            'contact',
            'privacy',
            'bookings.*',
        ], function ($view): void {
            $settings = Setting::query()
                ->where('is_public', true)
                ->pluck('value', 'key')
                ->all();

            $settings['whatsapp'] = ($settings['whatsapp'] ?? null) ?: config('business.whatsapp');
            $settings['business_address'] = ($settings['business_address'] ?? null) ?: config('business.address');
            $settings['business_email'] = ($settings['business_email'] ?? null) ?: config('business.email');
            $settings['business_hours'] = ($settings['business_hours'] ?? null) ?: config('business.hours');
            $whatsapp = preg_replace('/\D+/', '', (string) $settings['whatsapp']);
            if (is_string($whatsapp) && str_starts_with($whatsapp, '0')) {
                $whatsapp = '62'.substr($whatsapp, 1);
            } elseif (is_string($whatsapp) && str_starts_with($whatsapp, '8')) {
                $whatsapp = '62'.$whatsapp;
            }
            if (! is_string($whatsapp) || preg_match('/^628\d{8,11}$/', $whatsapp) !== 1) {
                $whatsapp = preg_replace('/\D+/', '', (string) config('business.whatsapp'));
                if (is_string($whatsapp) && str_starts_with($whatsapp, '0')) {
                    $whatsapp = '62'.substr($whatsapp, 1);
                }
            }

            $view->with('businessSettings', $settings)
                ->with('businessWhatsappUrl', 'https://wa.me/'.$whatsapp);
        });

        View::composer('layouts.admin', function ($view): void {
            $user = auth()->user();

            $view->with('adminNotifications', $user?->unreadNotifications()->latest()->limit(8)->get() ?? collect())
                ->with('unreadAdminNotificationCount', $user?->unreadNotifications()->count() ?? 0);
        });

        View::composer('welcome', function ($view): void {
            $view->with('faqs', Faq::query()
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get());
        });

        View::composer(['welcome', 'terms', 'vehicles.show', 'bookings.create'], function ($view): void {
            $view->with('rentalRequirements', RentalRequirement::query()
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
                ->groupBy('category'));
        });
    }
}
