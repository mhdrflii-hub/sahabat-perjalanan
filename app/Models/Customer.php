<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    protected $fillable = ['name', 'whatsapp', 'email', 'address', 'admin_notes', 'instagram', 'tiktok', 'emergency_contact_name', 'emergency_contact_relation', 'emergency_contact_phone'];

    public function documents(): HasMany
    {
        return $this->hasMany(CustomerDocument::class)->latest();
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class)->latest();
    }

    public static function normalizeWhatsapp(?string $phone): string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        if (str_starts_with($digits, '0')) {
            return '62'.substr($digits, 1);
        }
        if (str_starts_with($digits, '8')) {
            return '62'.$digits;
        }
        return $digits;
    }

    public static function normalizeSocialUsername(?string $username): ?string
    {
        $value = trim((string) $username);
        if ($value === '') {
            return null;
        }
        if (preg_match('#(?:instagram\.com|tiktok\.com)/@?([A-Za-z0-9._]+)#i', $value, $m) === 1) {
            $value = $m[1];
        }
        $value = ltrim($value, '@');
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
