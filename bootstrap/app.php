<?php

use App\Http\Middleware\EnsureUserIsAdmin;
use App\Http\Middleware\SecurityHeaders;
use App\Models\Car;
use App\Services\BookingDraftService;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Hanya proxy yang dinyatakan eksplisit yang dipercaya. Kosong =
        // tidak percaya header X-Forwarded-* dari klien (aman untuk
        // throttle). Di Railway/Hostinger isi TRUSTED_PROXIES dengan
        // IP/CIDR proxy platform bila tersedia.
        $trustedProxies = array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('TRUSTED_PROXIES', '')),
        )));
        if ($trustedProxies !== []) {
            $middleware->trustProxies(at: $trustedProxies);
        }

        $middleware->web(append: [
            SecurityHeaders::class,
        ]);

        $middleware->alias([
            'admin' => EnsureUserIsAdmin::class,
        ]);

        $middleware->redirectGuestsTo(fn (Request $request): string => route('admin.login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Throttle (429) dan sesi kedaluwarsa (419) pada submit booking
        // tidak boleh menghanguskan isian pelanggan sah: selamatkan ke
        // draft mobil terkait lalu kembalikan ke form yang sama dengan
        // isian utuh dan pesan jelas. Booking belum tercatat.
        $preserveBookingInput = function (Request $request, string $message) {
            if (! $request->isMethod('POST') || ! $request->is('booking') || ! $request->hasSession()) {
                return null;
            }
            $carId = $request->input('car_id');
            $car = is_numeric($carId) ? Car::query()->find((int) $carId) : null;
            if ($car === null) {
                return null;
            }
            $drafts = app(BookingDraftService::class);
            $drafts->remember($request->session(), $car->id, $request->all());
            $input = $drafts->sanitize($request->all());

            return redirect()->route('bookings.create', $car)
                ->withInput($input)
                ->with('booking_error', $message);
        };
        $exceptions->render(fn (TokenMismatchException $e, Request $request) => $preserveBookingInput(
            $request,
            'Sesi halaman kedaluwarsa, jadi booking belum terkirim. Isian Anda tetap tersimpan di form ini — periksa kembali, lalu kirim lagi.',
        ));
        $exceptions->render(fn (ThrottleRequestsException $e, Request $request) => $preserveBookingInput(
            $request,
            'Pengiriman terlalu sering dalam waktu singkat, jadi booking belum terkirim. Isian Anda tetap tersimpan di form ini — tunggu sebentar, lalu kirim lagi.',
        ));
        // Response exception (validasi, 404, 403, 419, 429) dibuat di
        // luar middleware web: pasang header keamanan/no-store dan
        // sanitasi old input array di sini juga.
        $exceptions->respond(function (\Symfony\Component\HttpFoundation\Response $response) {
            $request = request();
            if ($request instanceof Request) {
                SecurityHeaders::applyTo($request, $response);
            }

            return $response;
        });
    })->create();
