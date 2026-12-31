<?php

namespace Tests\Feature;

use App\Models\Car;
use App\Models\CarImage;
use App\Models\Category;
use App\Models\Pricing;
use Database\Seeders\CarSeeder;
use Database\Seeders\CategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class VehicleControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_homepage_explains_services_and_shows_official_featured_prices(): void
    {
        $this->seed(CarSeeder::class);
        Pricing::query()
            ->whereHas('car', fn ($query) => $query->where('slug', 'pajero-new-at'))
            ->update(['daily_price' => 1350000]);

        $response = $this->get(route('home'));

        $response
            ->assertOk()
            ->assertViewIs('welcome')
            ->assertSee('<link rel="canonical" href="'.route('home').'">', false)
            ->assertSee('<meta property="og:site_name" content="Sahabat Perjalanan">', false)
            ->assertSee('RENTAL MOBIL')
            ->assertSee('Perjalanan Lebih Seru.')
            ->assertSee('Mulai dari Sini.')
            ->assertSee('Dari city ride sampai perjalanan jauh, temukan mobil yang pas untuk setiap rencana. Lepas kunci atau dengan Driver, semua lebih mudah bersama Sahabat Perjalanan.')
            ->assertSee('Chat via WhatsApp')
            ->assertSee('Pilihan Mobil Lengkap')
            ->assertSee('Lepas Kunci')
            ->assertSee('Dengan Driver')
            ->assertSee('Harian')
            ->assertSee('Mingguan')
            ->assertSee('Bulanan')
            ->assertSee('DRIVE YOUR WAY')
            ->assertSee('SIT BACK')
            ->assertSee('BOOKING MUDAH')
            ->assertSee('Tentukan Jadwal')
            ->assertSee('Semua yang Perlu Kamu Siapkan.')
            ->assertSee('Mobil dikembalikan dengan keadaan yang sama ketika pengambilan')
            ->assertSee('Your Next Journey Starts Here.')
            ->assertSee('Temukan Mobilmu')
            ->assertSee('Rp1.350.000')
            ->assertSeeInOrder(['<h3>Alphard G</h3>', '<h3>Pajero New AT</h3>', '<h3>Fortuner GR AT</h3>'], false)
            ->assertSee('src="'.asset('images/hero/hero.png').'"', false)
            ->assertSee('alt="Toyota Alphard, Mitsubishi Pajero, dan Toyota Fortuner"', false)
            ->assertDontSee('ILUSTRASI AI')
            ->assertDontSee('ILUSTRASI SEMENTARA')
            ->assertDontSee('vehicle-image-badge', false)
            ->assertDontSee('service-illustration-label', false)
            ->assertSee('vehicle-media-alphard', false)
            ->assertSee('src="'.asset('images/armada/alphard g.png').'"', false)
            ->assertSee('src="'.asset('images/armada/pajero new at.png').'"', false)
            ->assertSee('src="'.asset('images/armada/fortuner gr at.png').'"', false)
            ->assertSee('href="'.route('bookings.create', Car::query()->where('slug', 'alphard-g')->firstOrFail()).'"', false)
            ->assertSee('href="'.route('bookings.create', Car::query()->where('slug', 'pajero-new-at')->firstOrFail()).'"', false)
            ->assertDontSee('href="'.route('admin.login').'"', false);
    }

    public function test_fleet_page_renders_matching_local_photos_for_every_vehicle(): void
    {
        $this->seed(CarSeeder::class);

        $response = $this->get(route('vehicles.index'));
        $expectedVehicleImages = [
            'avanza-grand-at' => 'images/armada/avanza grand at.png',
            'yaris-at' => 'images/armada/yaris at.png',
            'brio-at' => 'images/armada/new-brio.png',
            'hrv-at' => 'images/armada/hrv at.png',
            'raize-at' => 'images/armada/raize at.png',
            'avanza-e-new-at' => 'images/armada/avanza E new at.png',
            'avanza-g-new-at' => 'images/armada/avanza G new at.png',
            'brv-at' => 'images/armada/brv at.png',
            'expander-at' => 'images/armada/Expander AT.png',
            'rush-at' => 'images/armada/rush at.png',
            'stargaizer-at' => 'images/armada/stargaizer at.png',
            'reeborn-at' => 'images/armada/reeborn-at.png',
            'fortuner-trd-at' => 'images/armada/fortuner trd at.png',
            'fortuner-gr-at' => 'images/armada/fortuner gr at.png',
            'pajero-new-at' => 'images/armada/pajero new at.png',
            'alphard-g' => 'images/armada/alphard g.png',
            'sigra' => 'images/armada/sigra.jpg',
            'new-agya' => 'images/armada/new-agya.jpg',
            'ertiga-hybrid' => 'images/armada/ertiga-hybrid.jpg',
            'honda-mobilio' => 'images/armada/honda-mobilio.jpg',
            'veloz' => 'images/armada/veloz.jpg',
            'innova-zenix' => 'images/armada/innova-zenix.jpg',
            'camry' => 'images/armada/camry.jpg',
            'hiace' => 'images/armada/hiace.jpg',
        ];

        $response
            ->assertOk()
            ->assertSee('Avanza Grand AT')
            ->assertSee('Alphard G')
            ->assertSee('Rp400.000')
            ->assertSee('Kursi')
            ->assertSee('BBM')
            ->assertSee('Transmisi')
            ->assertSee('Innova Zenix')
            ->assertSee('Hiace')
            ->assertDontSee('ILUSTRASI AI')
            ->assertDontSee('ILUSTRASI SEMENTARA')
            ->assertDontSee('vehicle-image-badge', false)
            ->assertSee('Lihat Detail');

        $this->assertSame(count($expectedVehicleImages), Car::query()->count());

        foreach ($expectedVehicleImages as $slug => $imagePath) {
            $car = Car::query()->where('slug', $slug)->firstOrFail();

            $this->assertSame($imagePath, config('vehicle-images.vehicles.'.$slug));
            $this->assertFileExists(public_path($imagePath));
            $response->assertSeeInOrder([
                'src="'.asset($imagePath).'"',
                'alt="'.$car->name.'"',
                '<h3>'.$car->name.'</h3>',
            ], false);
        }
    }

    public function test_vehicle_detail_shows_official_rates_for_all_rental_durations(): void
    {
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();

        $this->get(route('vehicles.show', $car))
            ->assertOk()
            ->assertSee('Avanza Grand AT')
            ->assertSee('Rp400.000')
            ->assertSee('Rp2.500.000')
            ->assertSee('Rp7.000.000')
            ->assertSee('DENGAN DRIVER')
            ->assertSee('Hubungi Admin untuk Informasi Harga')
            ->assertSee('src="'.asset('images/armada/avanza grand at.png').'"', false)
            ->assertDontSee('ILUSTRASI AI')
            ->assertDontSee('ILUSTRASI SEMENTARA')
            ->assertDontSee('vehicle-image-badge', false)
            ->assertDontSee('Rp500.000');
    }

    public function test_public_category_filter_only_shows_categories_with_active_cars(): void
    {
        $this->seed(CarSeeder::class);
        $activeCategory = Category::query()->create(['name' => 'Kategori Aktif Uji', 'slug' => 'kategori-aktif-uji']);
        Category::query()->create(['name' => 'Tes Konfirmasi Hapus', 'slug' => 'tes-konfirmasi-hapus']);
        $inactiveCategory = Category::query()->create(['name' => 'Kategori Nonaktif Uji', 'slug' => 'kategori-nonaktif-uji']);
        Car::query()->where('slug', 'avanza-grand-at')->update(['category_id' => $activeCategory->id]);
        Car::query()->where('slug', 'yaris-at')->update(['category_id' => $inactiveCategory->id, 'is_active' => false]);

        $this->get(route('vehicles.index'))
            ->assertOk()
            ->assertSee('Kategori Aktif Uji')
            ->assertDontSee('Tes Konfirmasi Hapus')
            ->assertDontSee('Kategori Nonaktif Uji');
    }

    public function test_category_seeder_does_not_crash_when_name_exists_with_different_slug(): void
    {
        $this->seed(CarSeeder::class);
        // Simulasi data lama: nama sama, slug berbeda dari slug bawaan.
        Category::query()->where('name', 'City Car')->update(['slug' => 'city-car-lama']);
        $existing = Category::query()->where('name', 'City Car')->firstOrFail();

        $this->seed(CategorySeeder::class);

        $this->assertSame(1, Category::query()->where('name', 'City Car')->count());
        $this->assertSame($existing->id, Car::query()->where('slug', 'yaris-at')->value('category_id'));
    }

    public function test_vehicle_detail_renders_available_category_and_specifications(): void
    {
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $category = Category::query()->create([
            'name' => 'MPV',
            'slug' => 'mpv',
        ]);
        $car->update([
            'category_id' => $category->id,
            'make' => 'Toyota',
            'model' => 'Avanza',
            'year' => 2024,
            'transmission' => 'Automatic',
            'passenger_capacity' => 7,
            'luggage_capacity' => 3,
            'description' => 'Keterangan kendaraan dari data armada.',
            'features' => ['AC', 'Audio'],
        ]);

        $this->get(route('vehicles.show', $car))
            ->assertOk()
            ->assertSee('MPV')
            ->assertSee('Toyota')
            ->assertSee('Avanza')
            ->assertSee('2024')
            ->assertSee('Automatic')
            ->assertSee('Kapasitas Kursi')
            ->assertSee('7 Kursi')
            ->assertSee('Jenis Bahan Bakar')
            ->assertSee('Bensin')
            ->assertSee('Bagasi')
            ->assertSee('Keterangan kendaraan dari data armada.')
            ->assertSee('AC')
            ->assertSee('Audio');
    }

    public function test_vehicle_detail_explains_when_vehicle_details_are_not_provided(): void
    {
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();

        $this->get(route('vehicles.show', $car))
            ->assertOk()
            ->assertDontSee('Informasi teknis kendaraan ini belum tersedia.')
            ->assertSee('Kapasitas Kursi')
            ->assertSee('Jenis Bahan Bakar')
            ->assertSee('Transmisi');
    }

    public function test_vehicle_detail_links_to_selected_booking_form_and_whatsapp(): void
    {
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();

        $this->get(route('vehicles.show', $car))
            ->assertOk()
            ->assertSee('Booking Sekarang')
            ->assertSee('href="'.route('bookings.create', $car).'"', false)
            ->assertSee('href="https://wa.me/6289680620385?text=Halo%20Sahabat%20Perjalanan%2C%20saya%20ingin%20bertanya%20tentang%20Avanza%20Grand%20AT." target="_blank" rel="noopener"', false)
            ->assertSee('Pengajuan booking menahan tanggal sementara maksimal 24 jam');

        $this->get(route('bookings.create', $car))
            ->assertOk()
            ->assertSee('<h1>Avanza Grand AT</h1>', false)
            ->assertSee('name="car_id" value="'.$car->id.'"', false);
    }

    public function test_alphard_detail_uses_the_matching_white_photo_without_a_placeholder_or_badge(): void
    {
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'alphard-g')->firstOrFail();

        $this->get(route('vehicles.show', $car))
            ->assertOk()
            ->assertSee('Alphard G')
            ->assertSee('Rp45.000.000')
            ->assertSee('Hubungi Admin untuk Informasi Harga')
            ->assertSee('vehicle-gallery-main-alphard', false)
            ->assertSee('src="'.asset('images/armada/alphard g.png').'"', false)
            ->assertDontSee('alphard-g-placeholder.svg')
            ->assertDontSee('ILUSTRASI AI')
            ->assertDontSee('ILUSTRASI SEMENTARA')
            ->assertDontSee('vehicle-image-badge', false)
            ->assertSee('href="'.route('bookings.create', $car).'"', false)
            ->assertDontSee('Rp0');
    }

    public function test_admin_uploaded_gallery_images_override_catalog_illustrations_and_show_thumbnails(): void
    {
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'alphard-g')->firstOrFail();
        $firstImage = 'vehicles/alphard-first.jpg';
        $secondImage = 'vehicles/alphard-second.jpg';
        CarImage::query()->create([
            'car_id' => $car->id,
            'image_path' => $firstImage,
            'alt_text' => 'Gambar Alphard dari admin',
            'sort_order' => 1,
        ]);
        CarImage::query()->create([
            'car_id' => $car->id,
            'image_path' => $secondImage,
            'alt_text' => null,
            'sort_order' => 2,
        ]);

        $this->get(route('vehicles.show', $car))
            ->assertOk()
            ->assertSee(Storage::disk('public')->url($firstImage))
            ->assertSee(Storage::disk('public')->url($secondImage))
            ->assertSee('Gambar Alphard dari admin')
            ->assertSee('data-gallery-thumbnail')
            ->assertSee('data-gallery-main')
            ->assertDontSee('ILUSTRASI AI')
            ->assertDontSee('ILUSTRASI SEMENTARA')
            ->assertDontSee('vehicle-image-badge', false);
    }

    public function test_single_admin_uploaded_image_does_not_create_duplicate_gallery_thumbnails(): void
    {
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'alphard-g')->firstOrFail();
        CarImage::query()->create([
            'car_id' => $car->id,
            'image_path' => 'vehicles/alphard.jpg',
            'alt_text' => null,
            'sort_order' => 1,
        ]);

        $this->get(route('vehicles.show', $car))
            ->assertOk()
            ->assertSee(Storage::disk('public')->url('vehicles/alphard.jpg'))
            ->assertDontSee('data-gallery-thumbnail')
            ->assertDontSee('ILUSTRASI AI')
            ->assertDontSee('ILUSTRASI SEMENTARA')
            ->assertDontSee('vehicle-image-badge', false);
    }
}
