<?php

namespace Tests\Feature\Admin;

use App\Models\ActivityLog;
use App\Models\Setting;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class SettingsControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_change_public_contact_and_bank_settings(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)->put(route('admin.settings.update'), [
            'whatsapp' => '+62 (896) 8062-0385',
            'business_address' => 'Alamat operasional terverifikasi',
            'business_email' => 'admin@example.test',
            'business_hours' => 'Senin-Jumat 09.00-17.00',
            'bank_name' => 'Bank Terverifikasi',
            'bank_account_number' => '1234567890',
            'bank_account_holder' => 'Nama Pemilik',
        ]);

        $response->assertRedirectBack();
        $this->assertDatabaseHas('settings', [
            'key' => 'whatsapp',
            'value' => '6289680620385',
        ]);
        $this->assertDatabaseHas('settings', [
            'key' => 'business_address',
            'value' => 'Alamat operasional terverifikasi',
            'is_public' => 1,
        ]);
        $this->assertDatabaseHas('settings', [
            'key' => 'bank_account_number',
            'value' => '1234567890',
            'group' => 'payment',
            'is_public' => 0,
        ]);
        $this->assertSame('Bank Terverifikasi', Setting::query()->where('key', 'bank_name')->value('value'));

        $this->get(route('contact'))
            ->assertOk()
            ->assertSee('Alamat operasional terverifikasi')
            ->assertSee('https://wa.me/6289680620385', false);

        $activity = ActivityLog::query()->where('event', 'settings.updated')->firstOrFail();
        $this->assertNull($activity->properties['before']['whatsapp']);
        $this->assertSame('6289680620385', $activity->properties['after']['whatsapp']);
        // Nilai rekening tidak dicatat ke activity log.
        $this->assertSame('[disembunyikan]', $activity->properties['after']['bank_account_number']);
        $this->assertStringNotContainsString('1234567890', json_encode($activity->properties));
    }

    public function test_invalid_whatsapp_format_is_rejected_with_an_indonesian_message(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->followingRedirects()
            ->actingAs($admin)
            ->from(route('admin.settings.index'))
            ->put(route('admin.settings.update'), $this->settingsPayload('08123abc'))
            ->assertOk()
            ->assertSee('Format nomor WhatsApp harus berisi 9 sampai 15 digit dan menggunakan format nomor yang valid.');
        $this->assertDatabaseCount('settings', 2);
    }

    public function test_whatsapp_array_input_is_rejected_without_causing_a_server_error(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $payload = $this->settingsPayload('+62 812-3456-7890');
        $payload['whatsapp'] = ['+62', '81234567890'];

        $this->followingRedirects()
            ->actingAs($admin)
            ->from(route('admin.settings.index'))
            ->put(route('admin.settings.update'), $payload)
            ->assertOk()
            ->assertSee('Kolom nomor WhatsApp harus berupa teks.');

        $this->assertDatabaseCount('settings', 2);
    }

    public function test_settings_updates_roll_back_together_if_activity_logging_fails(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Setting::query()->create([
            'key' => 'whatsapp',
            'value' => '081111111111',
            'group' => 'contact',
            'is_public' => true,
        ]);
        $activity = Mockery::mock(ActivityLogger::class);
        $activity->shouldReceive('record')->once()->andThrow(new RuntimeException('Activity log failed.'));
        $this->app->instance(ActivityLogger::class, $activity);

        $response = $this->actingAs($admin)
            ->put(route('admin.settings.update'), $this->settingsPayload('+62 812-3456-7890'));

        $response->assertServerError();
        $this->assertDatabaseCount('settings', 3);
        $this->assertDatabaseHas('settings', [
            'key' => 'whatsapp',
            'value' => '081111111111',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function settingsPayload(string $whatsapp): array
    {
        return [
            'whatsapp' => $whatsapp,
            'business_address' => 'Alamat baru',
            'business_email' => 'admin@example.test',
            'business_hours' => 'Senin-Jumat 09.00-17.00',
            'bank_name' => 'Bank Terverifikasi',
            'bank_account_number' => '1234567890',
            'bank_account_holder' => 'Nama Pemilik',
        ];
    }
}
