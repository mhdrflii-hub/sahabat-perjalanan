<?php

namespace App\Http\Controllers;

use App\Models\Car;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    public function __invoke(): Response
    {
        return response()
            ->view('sitemap', [
                'staticUrls' => [
                    route('home'),
                    route('vehicles.index'),
                    route('services'),
                    route('terms'),
                    route('about'),
                    route('contact'),
                    route('privacy'),
                ],
                'cars' => Car::query()
                    // Semua mobil aktif harus masuk sitemap, tanpa filter kategori/tarif.
                    ->where('is_active', true)
                    ->whereNotNull('slug')
                    ->where('slug', '!=', '')
                    ->select(['slug', 'updated_at'])
                    ->orderBy('slug')
                    ->get(),
            ])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }
}
