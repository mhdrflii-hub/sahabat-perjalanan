<?php

namespace Tests\Feature\Admin;

use App\Models\ActivityLog;
use App\Models\User;
use App\Services\PushNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

class PushSubscriptionControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_subscription_is_stored_encrypted_and_updated_idempotently(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $payload = [
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/subscription-token',
            'keys' => [
                'p256dh' => 'BAbcdefghijklmnopqrstuvwxyz_0123456789-abcdefghijk',
                'auth' => 'abcdefghijk0123456789-_',
            ],
            'contentEncoding' => 'aes128gcm',
            'device_name' => 'Browser pada perangkat ini',
        ];

        $this->actingAs($admin)
            ->postJson(route('admin.notifications.push-subscriptions.store'), $payload)
            ->assertCreated()
            ->assertJsonPath('status', 'subscribed');

        $subscription = $admin->pushSubscriptions()->firstOrFail();
        $storedEndpoint = DB::table('push_subscriptions')
            ->where('id', $subscription->id)
            ->value('endpoint');
        $this->assertNotSame($payload['endpoint'], $storedEndpoint);
        $this->assertSame($payload['endpoint'], $subscription->endpoint);

        $enrolled = ActivityLog::query()
            ->where('event', 'push_subscription.enrolled')
            ->where('subject_id', $subscription->id)
            ->firstOrFail();
        $this->assertSame($admin->id, $enrolled->user_id);
        $this->assertSame([
            'subscription_id' => $subscription->id,
            'owner_user_id' => $admin->id,
            'enrollment' => 'created',
            'evicted_count' => 0,
        ], $enrolled->properties);
        // Audit trail tidak boleh membawa endpoint, kunci, token,
        // atau nama perangkat.
        $auditJson = json_encode($enrolled->properties, JSON_THROW_ON_ERROR);
        foreach ([$payload['endpoint'], $payload['keys']['p256dh'], $payload['keys']['auth'], $payload['device_name']] as $secret) {
            $this->assertStringNotContainsString($secret, $auditJson);
        }

        $this->postJson(route('admin.notifications.push-subscriptions.store'), $payload)
            ->assertCreated();
        $this->assertSame(1, $admin->pushSubscriptions()->count());
        $refreshed = ActivityLog::query()
            ->where('event', 'push_subscription.enrolled')
            ->latest('id')
            ->firstOrFail();
        $this->assertSame('refreshed', $refreshed->properties['enrollment']);
        $this->assertSame(2, ActivityLog::query()->where('event', 'push_subscription.enrolled')->count());
    }

    public function test_enrollment_beyond_device_limit_audits_evicted_subscription(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $oldest = null;
        for ($i = 0; $i < PushNotificationService::MAX_SUBSCRIPTIONS_PER_USER; $i++) {
            $subscription = $admin->pushSubscriptions()->create([
                'endpoint_hash' => hash('sha256', 'https://fcm.googleapis.com/fcm/send/old-'.$i),
                'endpoint' => 'https://fcm.googleapis.com/fcm/send/old-'.$i,
                'public_key' => 'p256dh-'.$i,
                'auth_token' => 'auth-'.$i,
                'content_encoding' => 'aes128gcm',
                'device_name' => 'Perangkat '.$i,
            ]);
            $oldest ??= $subscription;
        }
        DB::table('push_subscriptions')->where('id', $oldest->id)
            ->update(['updated_at' => now()->subDay()]);

        $this->actingAs($admin)
            ->postJson(route('admin.notifications.push-subscriptions.store'), [
                'endpoint' => 'https://fcm.googleapis.com/fcm/send/new-device',
                'keys' => [
                    'p256dh' => 'BAbcdefghijklmnopqrstuvwxyz_0123456789-abcdefghijk',
                    'auth' => 'abcdefghijk0123456789-_',
                ],
            ])
            ->assertCreated();

        $this->assertSame(PushNotificationService::MAX_SUBSCRIPTIONS_PER_USER, $admin->pushSubscriptions()->count());
        $this->assertDatabaseMissing('push_subscriptions', ['id' => $oldest->id]);
        $evicted = ActivityLog::query()
            ->where('event', 'push_subscription.deleted')
            ->where('subject_id', $oldest->id)
            ->firstOrFail();
        $this->assertSame([
            'subscription_id' => $oldest->id,
            'owner_user_id' => $admin->id,
            'reason' => 'capacity_limit',
        ], $evicted->properties);
        $enrolled = ActivityLog::query()
            ->where('event', 'push_subscription.enrolled')
            ->firstOrFail();
        $this->assertSame(1, $enrolled->properties['evicted_count']);
    }

    public function test_untrusted_or_non_https_push_endpoints_are_rejected(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $payload = [
            'endpoint' => 'http://127.0.0.1/admin',
            'keys' => [
                'p256dh' => 'BAbcdefghijklmnopqrstuvwxyz_0123456789-abcdefghijk',
                'auth' => 'abcdefghijk0123456789-_',
            ],
        ];

        $this->actingAs($admin)
            ->postJson(route('admin.notifications.push-subscriptions.store'), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('endpoint');

        $this->assertDatabaseCount('push_subscriptions', 0);
    }

    public function test_admin_can_only_remove_their_own_push_subscription(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $otherAdmin = User::factory()->create(['role' => 'admin']);
        $subscription = $otherAdmin->pushSubscriptions()->create([
            'endpoint_hash' => hash('sha256', 'https://fcm.googleapis.com/fcm/send/other'),
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/other',
            'public_key' => 'p256dh',
            'auth_token' => 'auth',
            'content_encoding' => 'aes128gcm',
            'device_name' => 'Perangkat lain',
        ]);

        $this->actingAs($admin)
            ->deleteJson(route('admin.notifications.push-subscriptions.destroy', $subscription))
            ->assertNotFound();

        $this->assertModelExists($subscription);
        $this->assertSame(0, ActivityLog::query()->where('event', 'push_subscription.deleted')->count());

        $this->actingAs($otherAdmin)
            ->deleteJson(route('admin.notifications.push-subscriptions.destroy', $subscription))
            ->assertOk()
            ->assertJsonPath('status', 'unsubscribed');

        $this->assertDatabaseMissing('push_subscriptions', ['id' => $subscription->id]);
        $deleted = ActivityLog::query()
            ->where('event', 'push_subscription.deleted')
            ->where('subject_id', $subscription->id)
            ->firstOrFail();
        $this->assertSame($otherAdmin->id, $deleted->user_id);
        $this->assertSame([
            'subscription_id' => $subscription->id,
            'owner_user_id' => $otherAdmin->id,
            'reason' => 'admin_request',
        ], $deleted->properties);
    }

    public function test_non_admin_cannot_register_a_push_subscription(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);

        $this->actingAs($customer)
            ->postJson(route('admin.notifications.push-subscriptions.store'), [])
            ->assertForbidden();

        $this->assertDatabaseCount('push_subscriptions', 0);
    }

    public function test_test_notification_reports_missing_vapid_configuration(): void
    {
        config([
            'webpush.public_key' => null,
            'webpush.private_key' => null,
            'webpush.subject' => null,
        ]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->postJson(route('admin.notifications.push-test'))
            ->assertServiceUnavailable()
            ->assertJsonPath('message', 'Notifikasi browser belum dikonfigurasi pada server.');

        $test = ActivityLog::query()
            ->where('event', 'push_subscription.test_sent')
            ->firstOrFail();
        $this->assertSame($admin->id, $test->user_id);
        $this->assertSame([
            'result' => 'not_configured',
            'delivered_count' => 0,
        ], $test->properties);
    }

    public function test_test_notification_is_audited_with_delivered_count(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $push = Mockery::mock(PushNotificationService::class);
        $push->shouldReceive('isConfigured')->once()->andReturnTrue();
        $push->shouldReceive('sendTestTo')
            ->once()
            ->with(Mockery::on(fn ($user): bool => $user->id === $admin->id))
            ->andReturn(2);
        $this->app->instance(PushNotificationService::class, $push);

        $this->actingAs($admin)
            ->postJson(route('admin.notifications.push-test'))
            ->assertOk()
            ->assertJsonPath('delivered_count', 2);

        $test = ActivityLog::query()
            ->where('event', 'push_subscription.test_sent')
            ->firstOrFail();
        $this->assertSame($admin->id, $test->user_id);
        $this->assertSame([
            'result' => 'sent',
            'delivered_count' => 2,
        ], $test->properties);
    }

    public function test_pruning_stale_subscriptions_is_audited_without_pii(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $stale = $admin->pushSubscriptions()->create([
            'endpoint_hash' => hash('sha256', 'https://fcm.googleapis.com/fcm/send/stale'),
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/stale',
            'public_key' => 'p256dh-stale',
            'auth_token' => 'auth-stale',
            'content_encoding' => 'aes128gcm',
            'device_name' => 'Perangkat lama',
            'last_used_at' => now()->subDays(181),
        ]);
        $fresh = $admin->pushSubscriptions()->create([
            'endpoint_hash' => hash('sha256', 'https://fcm.googleapis.com/fcm/send/fresh'),
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/fresh',
            'public_key' => 'p256dh-fresh',
            'auth_token' => 'auth-fresh',
            'content_encoding' => 'aes128gcm',
            'device_name' => 'Perangkat baru',
            'last_used_at' => now(),
        ]);

        $deleted = app(PushNotificationService::class)->pruneStale();

        $this->assertSame(1, $deleted);
        $this->assertDatabaseMissing('push_subscriptions', ['id' => $stale->id]);
        $this->assertModelExists($fresh);
        $log = ActivityLog::query()
            ->where('event', 'push_subscription.deleted')
            ->where('subject_id', $stale->id)
            ->firstOrFail();
        $this->assertSame([
            'subscription_id' => $stale->id,
            'owner_user_id' => $admin->id,
            'reason' => 'stale_pruned',
        ], $log->properties);
    }
}
