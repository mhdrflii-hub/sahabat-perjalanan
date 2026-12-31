<?php

namespace Tests\Feature\Admin;

use App\Models\Car;
use App\Models\Customer;
use App\Models\User;
use App\Services\BookingService;
use Database\Seeders\CarSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CustomerControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_sees_one_customer_with_all_booking_history(): void
    {
        $this->travelTo(now()->startOfDay());
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $customer = [
            'pickup_location' => 'Sawangan, Depok',
            'return_location' => 'Sawangan, Depok',
            'customer_name' => 'Pelanggan Lama',
            'customer_whatsapp' => '081234567890',
            'customer_email' => 'pelanggan@example.test',
        ];
        $previousBooking = app(BookingService::class)->create([
            ...$customer,
            'car_id' => $car->id,
            'service_type' => 'self_drive',
            'pickup_date' => today()->toDateString(),
            'return_date' => today()->toDateString(),
        ]);
        $latestBooking = app(BookingService::class)->create([
            ...$customer,
            'car_id' => $car->id,
            'service_type' => 'self_drive',
            'pickup_date' => today()->addDays(2)->toDateString(),
            'return_date' => today()->addDays(2)->toDateString(),
            'customer_name' => 'Nama Terbaru',
        ])['booking'];
        $admin = User::factory()->create(['role' => 'admin']);

        $this->get(route('admin.customers.index'))
            ->assertRedirect(route('admin.login'));

        $this->actingAs($admin)
            ->get(route('admin.customers.index'))
            ->assertOk()
            ->assertViewHas('customers', fn ($customers): bool => $customers->total() === 0)
            ->assertViewHas('derivedCustomers', function ($derived): bool {
                return $derived->count() === 2
                    && $derived->contains(fn ($row): bool => (int) $row->bookings_count === 1);
            })
            ->assertSee('Pelanggan Lama')
            ->assertSee('Nama Terbaru');
    }

    public function test_admin_can_save_customer_social_and_emergency_contact(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->post(route('admin.customers.store'), [
            'name' => 'Penyewa Uji',
            'whatsapp' => '081234567890',
            'instagram' => '@penyewa.uji',
            'tiktok' => '@penyewa_uji',
            'emergency_contact_name' => 'Ibu Penyewa',
            'emergency_contact_relation' => 'Ibu',
            'emergency_contact_phone' => '0813 9999 8888',
        ])->assertSessionHasNoErrors();

        $customer = Customer::query()->firstOrFail();
        $this->assertSame('penyewa.uji', $customer->instagram);
        $this->assertSame('penyewa_uji', $customer->tiktok);
        $this->assertSame('Ibu Penyewa', $customer->emergency_contact_name);
        $this->assertSame('Ibu', $customer->emergency_contact_relation);
        $this->assertSame('6281399998888', $customer->emergency_contact_phone);

        $this->actingAs($admin)->get(route('admin.customers.show', $customer))
            ->assertOk()
            ->assertSee('https://instagram.com/penyewa.uji')
            ->assertSee('https://tiktok.com/@penyewa_uji')
            ->assertSee('Ibu Penyewa');
    }

    public function test_admin_can_upload_ktp_sim_and_kk_in_separate_slots(): void
    {
        Storage::fake('private');
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = Customer::query()->create(['name' => 'Penyewa Dokumen', 'whatsapp' => '081234567890']);

        $this->actingAs($admin)->get(route('admin.customers.show', $customer))
            ->assertOk()
            ->assertSee('Foto KTP')
            ->assertSee('Foto SIM')
            ->assertSee('Foto KK')
            ->assertSee('Belum diunggah');

        foreach (['KTP', 'SIM', 'KK'] as $type) {
            $this->actingAs($admin)->post(route('admin.customers.documents.store', $customer), [
                'document_type' => $type,
                'document' => UploadedFile::fake()->image(strtolower($type).'.jpg'),
            ])->assertSessionHasNoErrors();
        }
        $this->assertSame(3, $customer->documents()->count());
        foreach (['KTP', 'SIM', 'KK'] as $type) {
            $document = $customer->documents()->where('document_type', $type)->firstOrFail();
            Storage::disk('private')->assertExists($document->path);
        }

        // Upload ulang slot KTP menggantikan file lama, slot lain utuh.
        $oldKtp = $customer->documents()->where('document_type', 'KTP')->firstOrFail();
        $this->actingAs($admin)->post(route('admin.customers.documents.store', $customer), [
            'document_type' => 'KTP',
            'document' => UploadedFile::fake()->image('ktp-baru.jpg'),
        ])->assertSessionHasNoErrors();
        $this->assertSame(3, $customer->documents()->count());
        $this->assertSame('ktp-baru.jpg', $customer->documents()->where('document_type', 'KTP')->firstOrFail()->original_name);
        Storage::disk('private')->assertMissing($oldKtp->path);

        // Dokumen privat: tamu tidak bisa membuka, admin bisa.
        $document = $customer->documents()->where('document_type', 'SIM')->firstOrFail();
        auth()->logout();
        $this->get(route('admin.customers.documents.show', [$customer, $document]))
            ->assertRedirect(route('admin.login'));
        $this->actingAs($admin)->get(route('admin.customers.documents.show', [$customer, $document]))
            ->assertOk();
    }

    public function test_document_upload_is_findable_from_list_create_and_edit(): void
    {
        Storage::fake('private');
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = Customer::query()->create(['name' => 'Penyewa Slot', 'whatsapp' => '081234567891']);
        $customer->documents()->create([
            'document_type' => 'KTP', 'original_name' => 'ktp.jpg',
            'path' => 'customer-documents/'.$customer->id.'/ktp.jpg',
            'mime_type' => 'image/jpeg', 'size' => 123,
        ]);

        // Daftar: status ringkas per jenis + aksi Dokumen menuju slot upload.
        $this->actingAs($admin)->get(route('admin.customers.index'))
            ->assertOk()
            ->assertSee('KTP ✓')
            ->assertSee('SIM –')
            ->assertSee('KK –')
            ->assertSee('Dokumen KTP/SIM/KK')
            ->assertSee(route('admin.customers.edit', $customer).'#dokumen', false);

        // Form Tambah: tiga input file KTP/SIM/KK langsung di form.
        $this->actingAs($admin)->get(route('admin.customers.create'))
            ->assertOk()
            ->assertSee('Dokumen Pelanggan (KTP, SIM, KK)')
            ->assertSee('name="documents[KTP]"', false)
            ->assertSee('name="documents[SIM]"', false)
            ->assertSee('name="documents[KK]"', false);

        // Form Edit: tiga slot upload/ganti/hapus tampil di halaman yang sama.
        $this->actingAs($admin)->get(route('admin.customers.edit', $customer))
            ->assertOk()
            ->assertSee('Dokumen Pelanggan (KTP, SIM, KK)')
            ->assertSee('Foto KTP')
            ->assertSee('Foto SIM')
            ->assertSee('Foto KK')
            ->assertSee('Upload Foto SIM')
            ->assertSee('Ganti Foto KTP');

        // Upload dari slot di halaman edit tersimpan per jenis.
        $this->actingAs($admin)->post(route('admin.customers.documents.store', $customer), [
            'document_type' => 'SIM',
            'document' => UploadedFile::fake()->image('sim-dari-edit.jpg'),
        ])->assertSessionHasNoErrors();
        $this->assertSame('sim-dari-edit.jpg', $customer->documents()->where('document_type', 'SIM')->firstOrFail()->original_name);
    }

    public function test_creating_customer_with_documents_saves_each_slot(): void
    {
        Storage::fake('private');
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->post(route('admin.customers.store'), [
            'name' => 'Penyewa Baru',
            'whatsapp' => '081234567892',
            'emergency_contact_name' => 'Ayah Penyewa Baru',
            'emergency_contact_relation' => 'Ayah',
            'emergency_contact_phone' => '081398765431',
            'documents' => [
                'KTP' => UploadedFile::fake()->image('ktp-baru.jpg'),
                'KK' => UploadedFile::fake()->create('kk-baru.pdf', 100, 'application/pdf'),
            ],
        ])->assertSessionHasNoErrors();

        $customer = Customer::query()->where('name', 'Penyewa Baru')->firstOrFail();
        $this->assertSame(2, $customer->documents()->count());
        foreach (['KTP', 'KK'] as $type) {
            $document = $customer->documents()->where('document_type', $type)->firstOrFail();
            Storage::disk('private')->assertExists($document->path);
        }
        $this->assertSame(0, $customer->documents()->where('document_type', 'SIM')->count());
    }

    public function test_admin_customer_without_emergency_contact_is_rejected(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->from(route('admin.customers.create'))
            ->post(route('admin.customers.store'), [
                'name' => 'Penyewa Tanpa Kontak Darurat',
                'whatsapp' => '081234567893',
            ])
            ->assertRedirectBackWithErrors(['emergency_contact_name', 'emergency_contact_relation', 'emergency_contact_phone']);

        $this->assertDatabaseMissing('customers', ['name' => 'Penyewa Tanpa Kontak Darurat']);
    }
}
