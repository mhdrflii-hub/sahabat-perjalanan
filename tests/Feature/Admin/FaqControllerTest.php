<?php

namespace Tests\Feature\Admin;

use App\Models\Faq;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FaqControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_manage_faq_and_active_items_are_visible_on_homepage(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->post(route('admin.faqs.store'), [
                'slug' => 'faq-baru',
                'question' => 'Bagaimana menghubungi Admin?',
                'answer' => 'Hubungi Admin melalui WhatsApp resmi.',
                'sort_order' => 20,
                'is_active' => 1,
            ])
            ->assertRedirect();

        $faq = Faq::query()->where('slug', 'faq-baru')->firstOrFail();
        $this->assertSame(20, $faq->sort_order);
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Bagaimana menghubungi Admin?')
            ->assertSee('Hubungi Admin melalui WhatsApp resmi.');

        $this->actingAs($admin)
            ->put(route('admin.faqs.update', $faq), [
                'slug' => 'faq-yang-diperbarui',
                'question' => 'Informasi pertanyaan terbaru?',
                'answer' => 'Jawaban yang sudah diperbarui.',
                'sort_order' => 10,
                'is_active' => 0,
            ])
            ->assertRedirect(route('admin.faqs.edit', $faq));

        $this->assertDatabaseHas('faqs', [
            'id' => $faq->id,
            'slug' => 'faq-yang-diperbarui',
            'is_active' => false,
        ]);
        $this->get(route('home'))->assertDontSee('Informasi pertanyaan terbaru?');

        $this->actingAs($admin)
            ->delete(route('admin.faqs.destroy', $faq))
            ->assertRedirect(route('admin.faqs.index'));
        $this->assertDatabaseMissing('faqs', ['id' => $faq->id]);
    }

    public function test_faq_management_is_forbidden_to_non_admins(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);

        $this->actingAs($customer)
            ->get(route('admin.faqs.index'))
            ->assertForbidden();
    }
}
