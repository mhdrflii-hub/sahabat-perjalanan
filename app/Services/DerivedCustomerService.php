<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Customer;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;

class DerivedCustomerService
{
    /**
     * Pelanggan turunan dihitung di database per nomor ternormalisasi:
     * booking terbaru ditentukan MAX(id) (deterministik, bukan urutan
     * created_at), jumlah booking hanya yang sesudah titik sembunyi,
     * dan hasilnya dipaginasi. Booking baru sesudah disembunyikan pasti
     * muncul lagi karena id-nya lebih besar dari titik sembunyi.
     */
    public function paginate(string $search = '', int $perPage = 20): LengthAwarePaginator
    {
        return $this->query($search)
            ->paginate($perPage, ['*'], 'derived_page')
            ->withQueryString();
    }

    /** @return LazyCollection<int, Booking> */
    public function cursor(string $search = ''): LazyCollection
    {
        return $this->query($search)->cursor();
    }

    /** @return Builder<Booking> */
    private function query(string $search): Builder
    {
        $aggregate = DB::table('bookings')
            ->selectRaw('bookings.customer_whatsapp_normalized as whatsapp_normalized')
            ->selectRaw('MAX(bookings.id) as latest_booking_id')
            ->selectRaw('COUNT(*) as bookings_count')
            ->leftJoin(
                'derived_customer_dismissals',
                'derived_customer_dismissals.whatsapp',
                '=',
                'bookings.customer_whatsapp_normalized',
            )
            ->whereNotNull('bookings.customer_whatsapp_normalized')
            ->where('bookings.customer_whatsapp_normalized', '!=', '')
            ->whereRaw('bookings.id > COALESCE(derived_customer_dismissals.dismissed_through_booking_id, 0)')
            ->whereNotExists(function ($query): void {
                $query->select(DB::raw(1))
                    ->from('customers')
                    ->whereColumn('customers.whatsapp', 'bookings.customer_whatsapp_normalized');
            })
            ->groupBy('bookings.customer_whatsapp_normalized');

        return Booking::query()
            ->joinSub($aggregate, 'derived', 'derived.latest_booking_id', '=', 'bookings.id')
            ->select('bookings.*')
            ->addSelect('derived.bookings_count')
            ->addSelect('derived.whatsapp_normalized')
            ->when($search !== '', function (Builder $query) use ($search): void {
                $variants = Customer::whatsappSearchVariants($search);
                $query->where(function (Builder $where) use ($search, $variants): void {
                    $where->where('bookings.customer_name', 'like', "%{$search}%");
                    foreach ($variants as $variant) {
                        $where->orWhere('derived.whatsapp_normalized', 'like', "%{$variant}%")
                            ->orWhere('bookings.customer_whatsapp', 'like', "%{$variant}%");
                    }
                    if ($variants === []) {
                        $where->orWhere('bookings.customer_whatsapp', 'like', "%{$search}%");
                    }
                });
            })
            ->orderByDesc('bookings.id');
    }
}
