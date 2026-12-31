<?php

namespace Tests\Feature\Admin;

use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class CategoryControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_update_a_category_without_changing_its_name(): void
    {
        $category = Category::query()->create(['name' => 'Kategori Uji SUV', 'slug' => 'kategori-uji-suv']);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->put(route('admin.categories.update', $category), [
                'name' => 'Kategori Uji SUV',
                'slug' => 'kategori-uji-suv',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('categories', [
            'id' => $category->id,
            'name' => 'Kategori Uji SUV',
            'slug' => 'kategori-uji-suv',
        ]);
    }

    public function test_admin_can_create_category_with_after_snapshot(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)
            ->from(route('admin.categories.index'))
            ->post(route('admin.categories.store'), [
                'name' => 'Kategori Uji MPV',
                'slug' => 'kategori-uji-mpv',
            ]);
        $category = Category::query()->where('slug', 'kategori-uji-mpv')->firstOrFail();
        $activity = ActivityLog::query()
            ->where('event', 'category.created')
            ->where('subject_id', $category->id)
            ->firstOrFail();

        $response->assertRedirect(route('admin.categories.index'));
        $this->assertSame(['name' => 'Kategori Uji MPV', 'slug' => 'kategori-uji-mpv'], $activity->properties['after']);
    }

    public function test_category_update_logs_persisted_before_and_after_snapshots(): void
    {
        $category = Category::query()->create(['name' => 'Kategori Uji SUV', 'slug' => 'kategori-uji-suv']);
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)
            ->put(route('admin.categories.update', $category), [
                'name' => 'Kategori Uji MPV',
                'slug' => 'kategori-uji-mpv',
            ]);
        $activity = ActivityLog::query()
            ->where('event', 'category.updated')
            ->where('subject_id', $category->id)
            ->firstOrFail();

        $response->assertRedirect();
        $this->assertSame(['name' => 'Kategori Uji SUV', 'slug' => 'kategori-uji-suv'], $activity->properties['before']);
        $this->assertSame(['name' => 'Kategori Uji MPV', 'slug' => 'kategori-uji-mpv'], $activity->properties['after']);
    }

    public function test_category_delete_records_before_snapshot_and_displays_deleted_state(): void
    {
        $category = Category::query()->create(['name' => 'Kategori Uji SUV', 'slug' => 'kategori-uji-suv']);
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)
            ->from(route('admin.categories.index'))
            ->delete(route('admin.categories.destroy', $category));
        $activity = ActivityLog::query()
            ->where('event', 'category.deleted')
            ->where('subject_id', $category->id)
            ->firstOrFail();

        $response->assertRedirect(route('admin.categories.index'));
        $this->assertDatabaseMissing('categories', ['id' => $category->id]);
        $this->assertSame(['name' => 'Kategori Uji SUV', 'slug' => 'kategori-uji-suv'], $activity->properties['before']);
        $this->assertSame([], $activity->properties['after']);

        $this->actingAs($admin)
            ->get(route('admin.activity-logs.index'))
            ->assertOk()
            ->assertSee('Data telah dihapus.')
            ->assertDontSee('[]');
    }

    public function test_category_update_rolls_back_when_activity_logging_fails(): void
    {
        $category = Category::query()->create(['name' => 'Kategori Uji SUV', 'slug' => 'kategori-uji-suv']);
        $admin = User::factory()->create(['role' => 'admin']);
        $activity = Mockery::mock(ActivityLogger::class);
        $activity->shouldReceive('record')->once()->andThrow(new RuntimeException('Activity log failed.'));
        $this->app->instance(ActivityLogger::class, $activity);

        $response = $this->actingAs($admin)
            ->put(route('admin.categories.update', $category), [
                'name' => 'Kategori Uji MPV',
                'slug' => 'kategori-uji-mpv',
            ]);

        $response->assertServerError();
        $this->assertDatabaseHas('categories', [
            'id' => $category->id,
            'name' => 'Kategori Uji SUV',
            'slug' => 'kategori-uji-suv',
        ]);
        $this->assertDatabaseCount('activity_logs', 0);
    }

    public function test_admin_cannot_create_a_category_with_a_derived_duplicate_slug(): void
    {
        Category::query()->create(['name' => 'Kategori Lama', 'slug' => 'kategori-baru']);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->followingRedirects()
            ->actingAs($admin)
            ->from(route('admin.categories.index'))
            ->post(route('admin.categories.store'), ['name' => 'Kategori Baru'])
            ->assertSee('Slug kategori sudah digunakan.');

        $this->assertSame(1, Category::query()->where('slug', 'kategori-baru')->count());
    }

    public function test_category_page_renders_every_validation_error_in_indonesian(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->followingRedirects()
            ->actingAs($admin)
            ->from(route('admin.categories.index'))
            ->post(route('admin.categories.store'), [
                'name' => '',
                'slug' => 'kategori tidak-valid',
            ])
            ->assertOk()
            ->assertSee('Kolom nama kategori wajib diisi.')
            ->assertSee('Kolom slug kategori hanya boleh berisi huruf, angka, tanda hubung, dan garis bawah.')
            ->assertDontSee('validation.required')
            ->assertDontSee('validation.alpha_dash');
    }
}
