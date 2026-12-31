<?php

namespace Tests\Feature;

use App\Models\Car;
use App\Services\PushNotificationService;
use Database\Seeders\CarSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AuditRoundThirteenTest extends TestCase
{
    use RefreshDatabase;

    public function test_migration_190000_cleans_invalid_whatsapp_before_unique_index(): void
    {
        $migration = file_get_contents(database_path(
            'migrations/2026_12_31_190000_booking_whatsapp_normalized_and_fleet_identity.php'
        ));
        // Pembersihan invalid/null dan kolom nullable harus ada di
        // migration ini sendiri, sebelum unique index dipasang, bukan
        // menunggu migration 200000.
        $this->assertStringContainsString('ensureWhatsappColumnNullable', $migration);
        $this->assertStringContainsString('isValidWhatsapp', $migration);
        $this->assertLessThan(
            strpos($migration, "->unique('whatsapp', 'customers_whatsapp_unique')"),
            strpos($migration, "update(['whatsapp' => null])"),
        );
    }

    public function test_ensure_whatsapp_unique_is_idempotent_and_null_stays_null(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->dropUnique('customers_whatsapp_unique');
        });
        $base = [
            'email' => null, 'address' => null, 'admin_notes' => null,
            'instagram' => null, 'tiktok' => null,
            'emergency_contact_name' => 'Keluarga',
            'emergency_contact_relation' => 'Ayah',
            'emergency_contact_phone' => '6281300000000',
            'created_at' => now(), 'updated_at' => now(),
        ];
        DB::table('customers')->insert([
            [...$base, 'name' => 'Null Satu', 'whatsapp' => null],
            [...$base, 'name' => 'Null Dua', 'whatsapp' => null],
            [...$base, 'name' => 'Kosong', 'whatsapp' => ''],
            [...$base, 'name' => 'Non Digit', 'whatsapp' => '---'],
            [...$base, 'name' => 'Valid', 'whatsapp' => '081234567890'],
        ]);

        foreach ([1, 2, 3] as $run) {
            $this->assertSame(0, Artisan::call('customers:ensure-whatsapp-unique'), "Jalan ke-{$run}");
            $this->assertSame(4, DB::table('customers')->whereNull('whatsapp')->count());
            $this->assertSame(0, DB::table('customers')->where('whatsapp', '')->count());
            $this->assertDatabaseHas('customers', ['name' => 'Valid', 'whatsapp' => '6281234567890']);
        }
        $this->assertContains(
            'customers_whatsapp_unique',
            collect(Schema::getIndexes('customers'))->pluck('name'),
        );
    }

    public function test_push_sync_has_global_cap_time_budget_and_limited_test(): void
    {
        $this->assertSame(30, PushNotificationService::MAX_TOTAL_SUBSCRIPTIONS);
        $this->assertSame(8, PushNotificationService::TIME_BUDGET_SECONDS);
        $this->assertSame(3, PushNotificationService::MAX_TEST_SUBSCRIPTIONS);
        $this->assertSame(30, config('webpush.max_total_subscriptions'));
        $this->assertSame(8, config('webpush.time_budget_seconds'));
        $this->assertSame(3, config('webpush.max_test_subscriptions'));

        $service = file_get_contents(app_path('Services/PushNotificationService.php'));
        $this->assertStringContainsString('take($this->maxTotalSubscriptions())', $service);
        $this->assertStringContainsString('$deadline = microtime(true) + $this->timeBudgetSeconds()', $service);
        $this->assertStringContainsString('limit($this->maxTestSubscriptions())', $service);
        $this->assertStringContainsString("'timeout' => min(5, max(0.5, \$remaining))", $service);
    }

    public function test_stale_autosave_does_not_overwrite_success_session(): void
    {
        $this->seed(CarSeeder::class);
        $car = Car::query()->where('slug', 'avanza-grand-at')->firstOrFail();
        $key = 'kunci-form-sudah-terkirim';
        $this->withSession([
            'booking_idempotency_keys' => [],
            'booking_idempotency_results' => [
                $key => ['reference' => 'SP-20261231-001-AB12', 'tracking_token' => 'token-sukses'],
            ],
            'booking_tracking_tokens' => ['SP-20261231-001-AB12' => 'token-sukses'],
        ])->postJson(route('bookings.draft', $car), [
            'idempotency_key' => $key,
            'customer_name' => 'Autosave Lama',
            'customer_whatsapp' => '081234567890',
        ])->assertOk()->assertJson(['saved' => false, 'stale' => true]);

        $this->assertSame('token-sukses', session('booking_tracking_tokens.SP-20261231-001-AB12'));
        $this->assertEmpty(session('booking_drafts', []));

        $js = file_get_contents(resource_path('js/app.js'));
        $this->assertStringContainsString('draftAbortController?.abort()', $js);
        $this->assertStringContainsString('bookingSubmitting = true', $js);
    }

    public function test_backup_guide_covers_mariadb_and_visible_failure(): void
    {
        $backup = file_get_contents(base_path('PANDUAN_BACKUP_RESTORE.md'));
        foreach ([
            'set -euo pipefail',
            'mariadb-dump',
            'tidak mendukung opsi GTID MySQL',
            'gzip -t "$backup_tmp"',
            'backup hari itu wajib dianggap dan dilaporkan gagal',
            'command -v mariadb || command -v mysql',
        ] as $expected) {
            $this->assertStringContainsString($expected, $backup);
        }
    }

    public function test_trusted_proxies_survive_config_cache(): void
    {
        $bootstrap = file_get_contents(base_path('bootstrap/app.php'));
        $this->assertStringContainsString("env('TRUSTED_PROXIES', '')", $bootstrap);
        $this->assertStringContainsString("dirname(__DIR__).'/.env'", $bootstrap);
        $this->assertStringContainsString("config:cache", $bootstrap);
        $this->assertStringContainsString("\$proxy !== '*'", $bootstrap);
        $this->assertArrayHasKey('trusted_proxies', config('app'));
    }

    public function test_fleet_price_error_keeps_other_filters_and_single_error_message(): void
    {
        $this->seed(CarSeeder::class);
        $categoryId = Car::query()->where('slug', 'avanza-grand-at')->value('category_id');

        $response = $this->get(route('vehicles.index', [
            'search' => 'Avanza',
            'category_id' => $categoryId,
            'max_price' => 'abc',
            'sort' => 'price_asc',
        ]));
        $response->assertRedirect();
        $location = $response->headers->get('Location');
        $this->assertStringContainsString('search=Avanza', $location);
        $this->assertStringContainsString('category_id='.$categoryId, $location);
        $this->assertStringContainsString('sort=price_asc', $location);
        $this->assertStringNotContainsString('max_price', $location);
        $response->assertSessionHasErrors('max_price');
        $response->assertSessionHasInput('max_price', 'abc');

        $view = file_get_contents(resource_path('views/vehicles/index.blade.php'));
        $this->assertStringContainsString('Filter lain yang valid tetap diterapkan', $view);
        $this->assertStringNotContainsString('@foreach ($errors->all() as $error)', $view);
    }
}
