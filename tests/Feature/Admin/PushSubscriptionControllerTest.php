<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

        $this->postJson(route('admin.notifications.push-subscriptions.store'), $payload)
            ->assertCreated();
        $this->assertSame(1, $admin->pushSubscriptions()->count());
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

        $this->actingAs($otherAdmin)
            ->deleteJson(route('admin.notifications.push-subscriptions.destroy', $subscription))
            ->assertOk()
            ->assertJsonPath('status', 'unsubscribed');

        $this->assertDatabaseMissing('push_subscriptions', ['id' => $subscription->id]);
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
    }
}
