<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        self::applyTo($request, $response);

        return $response;
    }

    /**
     * Dipakai juga dari callback exception di bootstrap/app.php, karena
     * response validasi/404/403 dibuat handler exception di luar
     * middleware biasa.
     */
    public static function applyTo(Request $request, Response $response): void
    {
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
        $response->headers->set('X-Permitted-Cross-Domain-Policies', 'none');
        // CSP sengaja sempit: hanya membatasi framing/base/form/object,
        // tanpa default-src, supaya embed Google Maps dan aset yang ada
        // tidak ikut terblokir.
        if (! $response->headers->has('Content-Security-Policy')) {
            $response->headers->set(
                'Content-Security-Policy',
                "frame-ancestors 'self'; base-uri 'self'; form-action 'self'; object-src 'none'",
            );
        }
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        // Halaman admin (termasuk login dan ekspor CSV) memuat data
        // pelanggan/pembayaran: jangan pernah disimpan cache browser
        // atau proxy, supaya tombol Back di perangkat bersama tidak
        // menampilkan data setelah logout.
        if ($request->is('admin') || $request->is('admin/*')) {
            $response->headers->set('Cache-Control', 'no-store, private, max-age=0');
            $response->headers->set('Pragma', 'no-cache');
            $response->headers->set('Expires', '0');
        }

        self::sanitizeOldInput($request);
    }

    /**
     * Input array dari klien (mis. customer_name[]=x) yang ter-flash
     * sebagai old input akan meledak saat view mencetak old('...').
     * Buang nilai non-skalar dari old input; error validasinya tetap
     * tampil, form berikutnya tidak 500.
     */
    private static function sanitizeOldInput(Request $request): void
    {
        if (! $request->hasSession()) {
            return;
        }
        $session = $request->session();
        $oldInput = $session->get('_old_input');
        if (! is_array($oldInput)) {
            return;
        }
        $clean = array_filter(
            $oldInput,
            fn ($value): bool => is_scalar($value) || $value === null,
        );
        if ($clean !== $oldInput) {
            $session->put('_old_input', $clean);
        }
    }
}
