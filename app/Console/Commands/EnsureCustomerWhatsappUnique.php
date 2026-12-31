<?php

namespace App\Console\Commands;

use App\Models\Customer;
use Illuminate\Console\Command;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migration hanya berjalan sekali; bila saat itu masih ada duplikat,
 * index unik terlewat permanen. Perintah ini bisa dijalankan ulang
 * kapan pun setelah admin menggabungkan/menghapus duplikat: nomor
 * dinormalisasi, lalu index unik dipasang bila data sudah bersih.
 */
class EnsureCustomerWhatsappUnique extends Command
{
    protected $signature = 'customers:ensure-whatsapp-unique';

    protected $description = 'Normalisasi WhatsApp pelanggan dan pasang index unik bila tidak ada duplikat';

    public function handle(): int
    {
        if (! Schema::hasTable('customers')) {
            $this->error('Tabel customers belum ada. Jalankan migration terlebih dahulu.');

            return self::FAILURE;
        }

        $rows = DB::table('customers')->orderBy('id')->get(['id', 'whatsapp']);
        $groups = [];
        $invalidIds = [];
        foreach ($rows as $row) {
            $normalized = Customer::normalizeWhatsapp($row->whatsapp);
            if (preg_match('/^628\d{8,11}$/', $normalized) === 1) {
                $groups[$normalized][] = (int) $row->id;
            } elseif ($row->whatsapp !== null) {
                // Kosong, spasi, tanda baca, huruf, atau nomor yang tidak
                // mungkin nomor WhatsApp Indonesia: jangan membuat index
                // unik/deploy gagal. Nilai invalid dikosongkan (null),
                // data pelanggan dan dokumennya tidak dihapus.
                $invalidIds[] = (int) $row->id;
            }
        }
        $duplicates = array_filter($groups, fn (array $ids): bool => count($ids) > 1);

        if ($duplicates !== []) {
            foreach ($duplicates as $whatsapp => $ids) {
                $this->error(
                    'Duplikat WhatsApp '.$whatsapp.' pada data pelanggan #'.implode(', #', $ids)
                    .'. Gabungkan/hapus duplikatnya di menu Data Pelanggan, lalu jalankan perintah ini lagi.'
                );
            }

            return self::FAILURE;
        }

        $this->ensureWhatsappColumnNullable();

        DB::transaction(function () use ($rows, $invalidIds): void {
            foreach ($rows as $row) {
                $normalized = Customer::normalizeWhatsapp($row->whatsapp);
                if (in_array((int) $row->id, $invalidIds, true)) {
                    DB::table('customers')->where('id', $row->id)->update(['whatsapp' => null]);
                } elseif ($row->whatsapp !== null
                    && preg_match('/^628\d{8,11}$/', $normalized) === 1
                    && $normalized !== $row->whatsapp) {
                    // Null tetap null: tanpa penjaga ini null berubah
                    // menjadi '' pada jalan pertama lalu kembali null
                    // pada jalan berikutnya (tidak idempoten dan dua ''
                    // bisa menggagalkan index unik).
                    DB::table('customers')->where('id', $row->id)->update(['whatsapp' => $normalized]);
                }
            }
        });
        if ($invalidIds !== []) {
            $this->warn(
                'WhatsApp kosong/tidak valid pada data pelanggan #'.implode(', #', $invalidIds)
                .' dikosongkan agar tidak menghalangi index unik. Lengkapi nomornya di menu Data Pelanggan.'
            );
        }

        if ($this->hasUniqueIndex()) {
            $this->info('Index unik WhatsApp pelanggan sudah terpasang; nomor sudah ternormalisasi.');

            return self::SUCCESS;
        }

        Schema::table('customers', function (Blueprint $table): void {
            $table->unique('whatsapp', 'customers_whatsapp_unique');
        });
        $this->info('Index unik WhatsApp pelanggan berhasil dipasang.');

        return self::SUCCESS;
    }

    private function ensureWhatsappColumnNullable(): void
    {
        foreach (Schema::getColumns('customers') as $column) {
            if (($column['name'] ?? null) === 'whatsapp' && ! ($column['nullable'] ?? false)) {
                if ($this->hasUniqueIndex()) {
                    Schema::table('customers', function (Blueprint $table): void {
                        $table->dropUnique('customers_whatsapp_unique');
                    });
                }
                Schema::table('customers', function (Blueprint $table): void {
                    $table->string('whatsapp', 30)->nullable()->change();
                });
                break;
            }
        }
    }

    private function hasUniqueIndex(): bool
    {
        foreach (Schema::getIndexes('customers') as $index) {
            if (($index['name'] ?? null) === 'customers_whatsapp_unique') {
                return true;
            }
        }

        return false;
    }
}
