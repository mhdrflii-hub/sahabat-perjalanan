<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PushSubscription;
use App\Services\ActivityLogger;
use App\Services\PushNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class PushSubscriptionController extends Controller
{
    private const ALLOWED_ENDPOINT_HOSTS = [
        'fcm.googleapis.com',
        'updates.push.services.mozilla.com',
        'web.push.apple.com',
        'notify.windows.com',
    ];

    // Edge (WNS) dan Apple menerbitkan endpoint di subdomain sah mereka,
    // mis. *.notify.windows.com dan *.push.apple.com. Sufiks diawali titik
    // agar host mirip seperti evilnotify.windows.com tidak ikut lolos.
    private const ALLOWED_ENDPOINT_HOST_SUFFIXES = [
        '.notify.windows.com',
        '.push.apple.com',
    ];

    public function store(Request $request, ActivityLogger $activity): JsonResponse
    {
        $validated = $request->validate([
            'endpoint' => [
                'required',
                'string',
                'url',
                'max:2048',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! $this->isTrustedEndpoint($value)) {
                        $fail('Endpoint notifikasi browser tidak didukung.');
                    }
                },
            ],
            'keys' => ['required', 'array'],
            'keys.p256dh' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9_-]+={0,2}$/'],
            'keys.auth' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9_-]+={0,2}$/'],
            'contentEncoding' => ['nullable', Rule::in(['aes128gcm', 'aesgcm'])],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);
        $endpointHash = hash('sha256', $validated['endpoint']);

        // Audit trail enrollment: hanya id subscription dan statusnya.
        // Endpoint, kunci, token, dan nama perangkat tidak dicatat.
        DB::transaction(function () use ($request, $validated, $endpointHash, $activity): void {
            $existing = $request->user()->pushSubscriptions()
                ->where('endpoint_hash', $endpointHash)
                ->lockForUpdate()
                ->first();
            $evictedCount = 0;
            if ($existing === null) {
                $excess = $request->user()->pushSubscriptions()->count() - PushNotificationService::MAX_SUBSCRIPTIONS_PER_USER + 1;
                if ($excess > 0) {
                    $evicted = $request->user()->pushSubscriptions()->oldest('updated_at')->limit($excess)->get();
                    foreach ($evicted as $old) {
                        $old->delete();
                        $activity->record('push_subscription.deleted', 'Subscription notifikasi browser dihapus karena batas perangkat tercapai.', $old, [
                            'subscription_id' => $old->id,
                            'owner_user_id' => $request->user()->id,
                            'reason' => 'capacity_limit',
                        ]);
                    }
                    $evictedCount = $evicted->count();
                }
            }
            $subscription = $request->user()->pushSubscriptions()->updateOrCreate(
                ['endpoint_hash' => $endpointHash],
                [
                    'endpoint' => $validated['endpoint'],
                    'public_key' => $validated['keys']['p256dh'],
                    'auth_token' => $validated['keys']['auth'],
                    'content_encoding' => $validated['contentEncoding'] ?? 'aes128gcm',
                    'device_name' => $validated['device_name'] ?? 'Perangkat ini',
                ],
            );
            $activity->record('push_subscription.enrolled', 'Perangkat admin didaftarkan untuk notifikasi browser.', $subscription, [
                'subscription_id' => $subscription->id,
                'owner_user_id' => $request->user()->id,
                'enrollment' => $existing === null ? 'created' : 'refreshed',
                'evicted_count' => $evictedCount,
            ]);
        });

        return response()->json(['status' => 'subscribed'], 201);
    }

    public function destroy(Request $request, PushSubscription $subscription, ActivityLogger $activity): JsonResponse
    {
        DB::transaction(function () use ($request, $subscription, $activity): void {
            $ownedSubscription = $request->user()
                ->pushSubscriptions()
                ->whereKey($subscription->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $ownedSubscription->delete();
            $activity->record('push_subscription.deleted', 'Subscription notifikasi browser dihapus oleh admin.', $ownedSubscription, [
                'subscription_id' => $ownedSubscription->id,
                'owner_user_id' => $request->user()->id,
                'reason' => 'admin_request',
            ]);
        });

        return response()->json(['status' => 'unsubscribed']);
    }

    public function sendTest(Request $request, PushNotificationService $push, ActivityLogger $activity): JsonResponse
    {
        if (! $push->isConfigured()) {
            $activity->record('push_subscription.test_sent', 'Uji notifikasi browser gagal karena server belum dikonfigurasi.', $request->user(), [
                'result' => 'not_configured',
                'delivered_count' => 0,
            ]);

            return response()->json([
                'message' => 'Notifikasi browser belum dikonfigurasi pada server.',
            ], 503);
        }

        $delivered = $push->sendTestTo($request->user());
        Log::info('Admin requested a Web Push test.', [
            'admin_id' => $request->user()->getKey(),
            'delivered_count' => $delivered,
        ]);
        $activity->record('push_subscription.test_sent', 'Uji notifikasi browser dikirim oleh admin.', $request->user(), [
            'result' => 'sent',
            'delivered_count' => $delivered,
        ]);

        return response()->json(['delivered_count' => $delivered]);
    }

    private function isTrustedEndpoint(mixed $endpoint): bool
    {
        if (! is_string($endpoint)) {
            return false;
        }

        $parts = parse_url($endpoint);

        if (! is_array($parts)) {
            return false;
        }

        $host = strtolower(rtrim((string) ($parts['host'] ?? ''), '.'));

        $trustedHost = in_array($host, self::ALLOWED_ENDPOINT_HOSTS, true)
            || collect(self::ALLOWED_ENDPOINT_HOST_SUFFIXES)
                ->contains(fn (string $suffix): bool => str_ends_with($host, $suffix));

        return ($parts['scheme'] ?? null) === 'https'
            && isset($parts['host'])
            && $trustedHost
            && (! isset($parts['port']) || $parts['port'] === 443)
            && ! isset($parts['user'])
            && ! isset($parts['pass']);
    }
}
