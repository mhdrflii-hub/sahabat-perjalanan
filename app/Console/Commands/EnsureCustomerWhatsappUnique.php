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
        foreach ($rows as $row) {
            $normalized = Customer::normalizeWhatsapp($row->whatsapp);
            if ($normalized !== '') {
                $groups[$normalized][] = (int) $row->id;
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

        DB::transaction(function () use ($rows): void {
            foreach ($rows as $row) {
                $normalized = Customer::normalizeWhatsapp($row->whatsapp);
                if ($normalized !== '' && $normalized !== $row->whatsapp) {
                    DB::table('customers')->where('id', $row->id)->update(['whatsapp' => $normalized]);
                }
            }
        });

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
