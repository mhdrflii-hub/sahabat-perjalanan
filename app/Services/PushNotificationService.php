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
    public function __construct(private readonly ActivityLogger $activity) {}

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

    public const MAX_TOTAL_SUBSCRIPTIONS = 30;

    public const TIME_BUDGET_SECONDS = 8;

    public const MAX_TEST_SUBSCRIPTIONS = 3;

    public function pruneStale(): int
    {
        // Hanya id yang diambil: endpoint/kunci terenkripsi tidak
        // perlu didekripsi untuk menghapus dan mengaudit subscription basi.
        $stale = StoredPushSubscription::query()
            ->select(['id', 'user_id'])
            ->where(fn ($q) => $q->where('last_used_at', '<', now()->subDays(180))
                ->orWhere(fn ($unused) => $unused->whereNull('last_used_at')
                    ->where('created_at', '<', now()->subDays(180))))
            ->get();
        foreach ($stale as $subscription) {
            $subscription->delete();
            $this->recordDeletion($subscription, 'stale_pruned');
        }

        return $stale->count();
    }

    private function recordDeletion(StoredPushSubscription $subscription, string $reason): void
    {
        $this->activity->record('push_subscription.deleted', 'Subscription notifikasi browser dihapus oleh sistem.', $subscription, [
            'subscription_id' => $subscription->id,
            'owner_user_id' => $subscription->user_id,
            'reason' => $reason,
        ]);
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
            ->flatMap(fn ($group) => $group->take(self::MAX_SUBSCRIPTIONS_PER_USER))
            ->sortByDesc('updated_at')
            ->take($this->maxTotalSubscriptions())
            ->values();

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
            $admin->pushSubscriptions()
                ->latest('updated_at')
                ->limit($this->maxTestSubscriptions())
                ->get(),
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
        // Cap global berlaku juga untuk pemanggil mana pun, bukan hanya
        // notifyAdminsOfBooking().
        $subscriptions = $subscriptions->take($this->maxTotalSubscriptions())->values();
        try {
            $jsonPayload = json_encode($payload, JSON_THROW_ON_ERROR);
        } catch (Throwable $exception) {
            Log::error('Web Push could not be initialized.', [
                'exception_class' => $exception::class,
            ]);

            return 0;
        }

        $delivered = 0;
        $deadline = microtime(true) + $this->timeBudgetSeconds();

        foreach ($subscriptions as $index => $storedSubscription) {
            $remaining = $deadline - microtime(true);
            if ($remaining <= 0) {
                Log::warning('Web Push time budget exhausted; remaining subscriptions skipped.', [
                    'skipped_count' => $subscriptions->count() - $index,
                ]);
                break;
            }
            try {
                // Timeout per endpoint tidak boleh melewati sisa anggaran
                // global, jadi client dibuat dengan sisa waktu saat ini.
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
                    'connect_timeout' => min(2, max(0.5, $remaining)),
                    'timeout' => min(5, max(0.5, $remaining)),
                ]));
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
                    $this->recordDeletion($storedSubscription, 'expired');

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

    private function maxTotalSubscriptions(): int
    {
        return max(1, min(100, (int) config('webpush.max_total_subscriptions', self::MAX_TOTAL_SUBSCRIPTIONS)));
    }

    private function maxTestSubscriptions(): int
    {
        return max(1, min(10, (int) config('webpush.max_test_subscriptions', self::MAX_TEST_SUBSCRIPTIONS)));
    }

    private function timeBudgetSeconds(): int
    {
        return max(1, min(30, (int) config('webpush.time_budget_seconds', self::TIME_BUDGET_SECONDS)));
    }
}
