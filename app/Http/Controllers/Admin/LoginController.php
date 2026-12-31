<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    /** Gagal login per akun sebelum dikunci sementara. */
    private const MAX_ACCOUNT_ATTEMPTS = 5;

    private const ACCOUNT_LOCKOUT_SECONDS = 300;

    public function create(): View
    {
        return view('admin.login');
    }

    public function store(Request $request, ActivityLogger $activity): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        // Limiter per akun/email, selain throttle per IP di route: serangan
        // dari banyak IP ke satu akun admin tetap tertahan.
        $email = Str::lower(trim($credentials['email']));
        $limiterKey = 'admin-login:'.hash('sha256', $email);

        if (RateLimiter::tooManyAttempts($limiterKey, self::MAX_ACCOUNT_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($limiterKey);
            $activity->record('auth.login_blocked', 'Login admin ditahan sementara karena terlalu banyak percobaan gagal.', null, [
                'account_email_hash' => hash('sha256', $email),
                'retry_after_seconds' => $seconds,
            ]);

            throw ValidationException::withMessages([
                'email' => 'Terlalu banyak percobaan login untuk akun ini. Coba lagi dalam '.$seconds.' detik.',
            ]);
        }

        if (! Auth::attempt($credentials)) {
            RateLimiter::hit($limiterKey, self::ACCOUNT_LOCKOUT_SECONDS);
            $activity->record('auth.login_failed', 'Percobaan login admin gagal.', User::query()->where('email', $email)->first(), [
                'account_email_hash' => hash('sha256', $email),
                'reason' => 'invalid_credentials',
            ]);

            throw ValidationException::withMessages([
                'email' => 'Email atau kata sandi tidak sesuai.',
            ]);
        }

        if (! $request->user()->isAdmin()) {
            $user = $request->user();
            RateLimiter::hit($limiterKey, self::ACCOUNT_LOCKOUT_SECONDS);
            $activity->record('auth.login_failed', 'Percobaan login admin ditolak karena akun bukan admin.', $user, [
                'account_email_hash' => hash('sha256', $email),
                'reason' => 'not_admin',
            ]);
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            throw ValidationException::withMessages([
                'email' => 'Akun ini tidak memiliki akses admin.',
            ]);
        }

        RateLimiter::clear($limiterKey);
        $request->session()->regenerate();
        $activity->record('auth.login', 'Admin berhasil login.', $request->user(), [
            'account_email_hash' => hash('sha256', $email),
        ]);

        // Login tanpa tujuan khusus mendarat di Ringkasan.
        return redirect()->intended(route('admin.dashboard'));
    }

    public function destroy(Request $request, ActivityLogger $activity): RedirectResponse
    {
        if ($request->user() !== null) {
            $activity->record('auth.logout', 'Admin logout.', $request->user());
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
}
