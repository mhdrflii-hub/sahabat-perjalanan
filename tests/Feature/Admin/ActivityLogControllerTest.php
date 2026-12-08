<?php

namespace Tests\Feature\Admin;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ActivityLogControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_activity_page_renders_before_and_after_change_details(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        ActivityLog::query()->create([
            'user_id' => $admin->id,
            'event' => 'car.updated',
            'description' => 'Informasi kendaraan diperbarui.',
            'properties' => [
                'before' => ['name' => 'Nama lama', 'daily_price' => 300000],
                'after' => ['name' => 'Nama baru', 'daily_price' => 350000],
            ],
            'ip_address' => '127.0.0.1',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.activity-logs.index'))
            ->assertOk()
            ->assertSee('Rincian perubahan')
            ->assertSee('Sebelum')
            ->assertSee('Sesudah')
            ->assertSee('Nama lama')
            ->assertSee('Nama baru')
            ->assertSee('300000')
            ->assertSee('350000');
    }

    public function test_activity_page_distinguishes_a_missing_legacy_snapshot_from_an_empty_snapshot(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        ActivityLog::query()->create([
            'user_id' => $admin->id,
            'event' => 'car.updated',
            'description' => 'Informasi kendaraan diperbarui.',
            'properties' => [
                'before' => ['name' => 'Nama lama'],
            ],
            'ip_address' => '127.0.0.1',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.activity-logs.index'))
            ->assertOk()
            ->assertSee('Snapshot sesudah tidak tersedia.')
            ->assertDontSee('[]');
    }
}
