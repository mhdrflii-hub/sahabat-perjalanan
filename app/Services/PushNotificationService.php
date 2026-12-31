<?php

namespace App\Services;

use App\Models\PushSubscription as StoredPushSubscription;
use App\Models\User;
use GuzzleHttp\Client;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Throwable;

class PushNotificationService
{
    public function isConfigured(): bool
    {
        return filled(config('webpush.public_key'))
            && filled(config('webpush.private_key'))
            && filled(config('webpush.subject'));
    }

    public function publicKey(): ?string
    {
        return $this->isConfigured() ? (string) config('webpush.public_key') : null;
    }

    public const MAX_SUBSCRIPTIONS_PER_USER = 10;

    public function pruneStale(): int
    {
        return StoredPushSubscription::query()
            ->where(fn ($q) => $q->where('last_used_at', '<', now()->subDays(180))
                ->orWhere(fn ($unused) => $unused->whereNull('last_used_at')
                    ->where('created_at', '<', now()->subDays(180))))
            ->delete();
    }

    public function notifyAdminsOfBooking(): int
    {
        $this->pruneStale();
        if (! $this->isConfigured()) {
            return 0;
        }

        $subscriptions = StoredPushSubscription::query()
            ->whereHas('user', fn ($query) => $query->where('role', 'admin'))
            ->latest('updated_at')
            ->get()
            ->groupBy('user_id')
            ->flatMap(fn ($group) => $group->take(self::MAX_SUBSCRIPTIONS_PER_USER));

        return $this->deliver($subscriptions, [
            'title' => 'Booking Baru Masuk',
            'body' => 'Ada permintaan booking baru. Buka dashboard untuk meninjau.',
            'url' => route('admin.bookings.index'),
        ]);
    }

    public function sendTestTo(User $admin): int
    {
        if (! $this->isConfigured()) {
            return 0;
        }

        return $this->deliver(
            $admin->pushSubscriptions()->get(),
            [
                'title' => 'Uji notifikasi Sahabat Perjalanan',
                'body' => 'Notifikasi browser admin berhasil diterima.',
                'url' => route('admin.notifications.index'),
            ],
        );
    }

    /**
     * @param  Collection<int, StoredPushSubscription>  $subscriptions
     * @param  array{title: string, body: string, url: string}  $payload
     */
    private function deliver(Collection $subscriptions, array $payload): int
    {
        try {
            $webPush = new WebPush([
                'VAPID' => [
                    'subject' => config('webpush.subject'),
                    'publicKey' => config('webpush.public_key'),
                    'privateKey' => config('webpush.private_key'),
                ],
            ], [
                'TTL' => 60,
                'urgency' => 'normal',
            ], new Client([
                'allow_redirects' => false,
                'connect_timeout' => 2,
                'timeout' => 5,
            ]));
            $jsonPayload = json_encode($payload, JSON_THROW_ON_ERROR);
        } catch (Throwable $exception) {
            Log::error('Web Push could not be initialized.', [
                'exception_class' => $exception::class,
            ]);

            return 0;
        }

        $delivered = 0;

        foreach ($subscriptions as $storedSubscription) {
            try {
                $storedSubscription->update(['last_used_at' => now()]);
                $report = $webPush->sendOneNotification(Subscription::create([
                    'endpoint' => $storedSubscription->endpoint,
                    'keys' => [
                        'p256dh' => $storedSubscription->public_key,
                        'auth' => $storedSubscription->auth_token,
                    ],
                    'contentEncoding' => $storedSubscription->content_encoding ?: 'aes128gcm',
                ]), $jsonPayload);

                if ($report->isSubscriptionExpired()) {
                    $storedSubscription->delete();

                    continue;
                }

                if ($report->isSuccess()) {
                    $delivered++;

                    continue;
                }

                Log::warning('Web Push delivery was rejected by a push service.', [
                    'subscription_id' => $storedSubscription->getKey(),
                    'status_code' => $report->getResponse()?->getStatusCode(),
                ]);
            } catch (Throwable $exception) {
                Log::warning('Web Push delivery failed.', [
                    'subscription_id' => $storedSubscription->getKey(),
                    'exception_class' => $exception::class,
                ]);
            }
        }

        return $delivered;
    }
}
