<?php

namespace Tests\Feature\Admin;

use App\Models\RentalRequirement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RequirementControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_manage_requirements_used_by_public_terms(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->post(route('admin.requirements.store'), [
                'slug' => 'dokumen-tambahan',
                'category' => 'self_drive',
                'title' => 'Dokumen tambahan',
                'content' => 'Konfirmasikan dokumen tambahan kepada Admin.',
                'sort_order' => 20,
                'is_active' => 1,
            ])
            ->assertRedirect();

        $requirement = RentalRequirement::query()->where('slug', 'dokumen-tambahan')->firstOrFail();
        $this->get(route('terms'))
            ->assertOk()
            ->assertSee('Dokumen tambahan')
            ->assertSee('Konfirmasikan dokumen tambahan kepada Admin.');

        $this->actingAs($admin)
            ->put(route('admin.requirements.update', $requirement), [
                'slug' => 'dokumen-tambahan',
                'category' => 'self_drive',
                'title' => 'Dokumen baru',
                'content' => 'Konten baru untuk persyaratan.',
                'sort_order' => 25,
                'is_active' => 0,
            ])
            ->assertRedirect(route('admin.requirements.edit', $requirement));

        $this->assertDatabaseHas('rental_requirements', [
            'id' => $requirement->id,
            'title' => 'Dokumen baru',
            'is_active' => false,
        ]);
        $this->get(route('terms'))->assertDontSee('Konten baru untuk persyaratan.');

        $this->actingAs($admin)
            ->delete(route('admin.requirements.destroy', $requirement))
            ->assertRedirect(route('admin.requirements.index'));
        $this->assertDatabaseMissing('rental_requirements', ['id' => $requirement->id]);
    }

    public function test_requirement_category_is_validated(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->from(route('admin.requirements.create'))
            ->post(route('admin.requirements.store'), [
                'slug' => 'kategori-tidak-valid',
                'category' => 'private',
                'title' => 'Persyaratan',
                'content' => 'Konten.',
                'is_active' => 1,
            ])
            ->assertRedirect(route('admin.requirements.create'))
            ->assertSessionHasErrors('category');

        $this->assertDatabaseMissing('rental_requirements', ['slug' => 'kategori-tidak-valid']);
    }
}
