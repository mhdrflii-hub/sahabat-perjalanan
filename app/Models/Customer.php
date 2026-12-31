<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    protected $fillable = ['name', 'whatsapp', 'email', 'address', 'admin_notes', 'instagram', 'tiktok', 'emergency_contact_name', 'emergency_contact_relation', 'emergency_contact_phone'];

    /** Nomor WhatsApp selalu tersimpan ternormalisasi 628... . */
    protected function whatsapp(): Attribute
    {
        return Attribute::make(
            set: fn ($value): ?string => $value === null || $value === ''
                ? $value
                : (self::normalizeWhatsapp($value) ?: $value),
        );
    }

    public function documents(): HasMany
    {
        return $this->hasMany(CustomerDocument::class)->latest();
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class)->latest();
    }

    public static function normalizeWhatsapp(mixed $phone): string
    {
        if (! is_string($phone) && ! is_numeric($phone)) {
            return '';
        }
        $digits = preg_replace('/\D+/', '', (string) $phone);
        if (str_starts_with($digits, '0')) {
            return '62'.substr($digits, 1);
        }
        if (str_starts_with($digits, '8')) {
            return '62'.$digits;
        }
        return $digits;
    }

    /**
     * Terima username polos/@username atau tautan PROFIL platform yang
     * sesuai. Tautan non-profil (postingan, reel, video, explore, login,
     * domain lain, platform tertukar) dikembalikan sebagai nilai yang
     * pasti gagal regex username, supaya ditolak validasi — bukan
     * diam-diam berubah jadi username salah seperti "p" atau "reel".
     */
    public static function normalizeSocialUsername(mixed $username, ?string $platform = null): ?string
    {
        if ($username === null) {
            return null;
        }
        if (! is_string($username)) {
            return 'invalid/input';
        }
        $value = trim($username);
        if ($value === '') {
            return null;
        }

        if (preg_match('#^(?:https?://)?(?:www\.|m\.)?(instagram\.com|tiktok\.com)(/.*)?$#i', $value, $m) === 1) {
            $hostPlatform = strtolower($m[1]) === 'instagram.com' ? 'instagram' : 'tiktok';
            if ($platform !== null && $platform !== $hostPlatform) {
                return 'invalid/platform';
            }
            $path = strtok($m[2] ?? '', '?#');
            $segments = array_values(array_filter(
                explode('/', trim((string) $path, '/')),
                fn (string $segment): bool => $segment !== '',
            ));
            // Profil = tepat satu segmen. Lebih dari itu berarti
            // postingan/video/stories, bukan profil.
            if (count($segments) !== 1) {
                return 'invalid/profile';
            }
            $value = ltrim(urldecode($segments[0]), '@');
        } elseif (preg_match('#[/\\\\:?#\s]#', $value) === 1) {
            return 'invalid/profile';
        } else {
            $value = ltrim($value, '@');
        }

        $reserved = [
            'instagram' => ['p', 'reel', 'reels', 'explore', 'accounts', 'account', 'stories', 'story', 'direct', 'tv', 'about', 'developer', 'legal', 'privacy', 'terms', 'help', 'support', 'api', 'graphql', 'web', 'static', 'emails', 'challenge', 'login', 'signup', 'instagram'],
            'tiktok' => ['discover', 'following', 'followers', 'video', 'photo', 'live', 'search', 'upload', 'login', 'signup', 'about', 'legal', 'privacy', 'terms', 'help', 'support', 'api', 'embed', 'share', 'tag', 'music', 'effect', 'place', 'foryou', 'for-you', 'explore', 'creators', 'setting', 'settings', 'inbox', 'profile', 'shop', 'download', 'feedback', 'business', 'ads', 'developers', 'passport', 'sso', 'auth', 'account', 'accounts', 'user', 'users', 'channel', 'channels', 'home', 'tiktok'],
        ];
        $reservedForPlatform = $platform !== null
            ? ($reserved[$platform] ?? [])
            : array_merge($reserved['instagram'], $reserved['tiktok']);
        if (in_array(strtolower($value), $reservedForPlatform, true)
            || preg_match('/^\.|\.\.|\.$/', $value) === 1) {
            return 'invalid/profile';
        }

        return $value === '' ? null : $value;
    }

    /**
     * Varian potongan nomor untuk pencarian admin: ketikan 08..., 628...,
     * +62 8..., maupun 8... harus menemukan nomor tersimpan format apa pun.
     *
     * @return list<string>
     */
    public static function whatsappSearchVariants(string $search): array
    {
        $digits = preg_replace('/\D+/', '', $search) ?? '';
        if (strlen($digits) < 3) {
            return [];
        }
        $normalized = self::normalizeWhatsapp($digits);
        $local = str_starts_with($normalized, '62') ? '0'.substr($normalized, 2) : $normalized;

        return array_values(array_filter(array_unique([$digits, $normalized, $local])));
    }

    /** @return array<int, string> */
    public static function whatsappVariantsFor(?string $phone): array
    {
        $normalized = self::normalizeWhatsapp($phone);
        $local = str_starts_with($normalized, '62') ? '0'.substr($normalized, 2) : $normalized;

        return array_values(array_filter(array_unique([
            trim((string) $phone),
            $normalized,
            '+'.$normalized,
            $local,
        ]), fn (string $variant): bool => $variant !== ''));
    }

    /** @return array<int, string> */
    public function whatsappVariants(): array
    {
        return self::whatsappVariantsFor($this->whatsapp);
    }
}
