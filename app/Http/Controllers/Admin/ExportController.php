<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Customer;
use App\Services\ActivityLogger;
use App\Services\DerivedCustomerService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportController extends Controller
{
    public function bookings(Request $request, ActivityLogger $activity): StreamedResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:80'],
            'status' => ['nullable', 'string', 'in:'.implode(',', array_column(BookingStatus::cases(), 'value'))],
        ]);
        $query = Booking::query()->with('car')->latest('id')
            ->when(! empty($filters['search']), function ($q) use ($filters): void {
                // Sama persis dengan pencarian halaman Booking, termasuk
                // nomor format lokal 08... untuk nomor tersimpan 628...
                $search = trim($filters['search']);
                $q->where(function ($w) use ($search): void {
                    $w->where('reference', 'like', "%{$search}%")
                        ->orWhere('customer_name', 'like', "%{$search}%");
                    foreach (Customer::whatsappSearchVariants($search) as $variant) {
                        $w->orWhere('customer_whatsapp', 'like', "%{$variant}%")
                            ->orWhere('customer_whatsapp_normalized', 'like', "%{$variant}%");
                    }
                });
            })
            ->when(! empty($filters['status']), fn ($q) => $q->whereEffectiveStatusIn([BookingStatus::from($filters['status'])]));
        $activity->record('booking.exported', 'Data booking diekspor ke CSV.', null, [
            'row_count' => (clone $query)->count(),
            'status' => $filters['status'] ?? null,
            'has_search' => ! empty($filters['search']),
        ]);

        return $this->csv('data-booking.csv', [
            'Kode Booking', 'Tanggal Dibuat', 'Kendaraan', 'Pelanggan', 'WhatsApp', 'Email',
            'Jenis Layanan', 'Tanggal Ambil', 'Tanggal Kembali', 'Lokasi Ambil', 'Lokasi Kembali',
            'Total', 'Status', 'Kontak Darurat', 'Hubungan Darurat', 'Nomor Darurat',
        ], function () use ($query): iterable {
            foreach ($query->lazy(500) as $booking) {
                yield [
                    $booking->reference, $booking->created_at?->format('Y-m-d H:i:s'), $booking->car?->name,
                    $booking->customer_name, $booking->customer_whatsapp, $booking->customer_email,
                    $booking->service_type === 'with_driver' ? 'Dengan Driver' : 'Lepas Kunci',
                    $booking->pickup_date?->format('Y-m-d'), $booking->return_date?->format('Y-m-d'),
                    $booking->pickup_location, $booking->return_location, (string) $booking->total_price,
                    $booking->effectiveStatus()->label(), $booking->emergency_contact_name,
                    $booking->emergency_contact_relation, $booking->emergency_contact_phone,
                ];
            }
        });
    }

    public function customers(Request $request, ActivityLogger $activity, DerivedCustomerService $derived): StreamedResponse
    {
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $search = trim((string) ($filters['q'] ?? ''));
        $variants = Customer::whatsappSearchVariants($search);
        $query = Customer::query()->with('documents:id,customer_id,document_type')
            ->withCount('bookings')->latest('id')
            ->when($search !== '', function ($q) use ($search, $variants): void {
                // Sama persis dengan pencarian halaman Data Pelanggan.
                $q->where(function ($w) use ($search, $variants): void {
                    $w->where('name', 'like', "%{$search}%");
                    foreach ($variants as $variant) {
                        $w->orWhere('whatsapp', 'like', "%{$variant}%");
                    }
                    if ($variants === []) {
                        $w->orWhere('whatsapp', 'like', "%{$search}%");
                    }
                });
            });
        $derivedCount = $derived->paginate($search, 1)->total();
        $activity->record('customer.exported', 'Data pelanggan diekspor ke CSV.', null, [
            'row_count' => (clone $query)->count() + $derivedCount,
            'derived_row_count' => $derivedCount,
            'has_search' => $search !== '',
        ]);

        return $this->csv('data-pelanggan.csv', [
            'Nama', 'WhatsApp', 'Email', 'Alamat', 'Instagram', 'TikTok', 'Kontak Darurat',
            'Hubungan Darurat', 'Nomor Darurat', 'Jumlah Booking', 'Dokumen KTP', 'Dokumen SIM', 'Dokumen KK',
            'Sumber',
        ], function () use ($query, $derived, $search): iterable {
            foreach ($query->lazy(500) as $customer) {
                $types = $customer->documents->pluck('document_type');
                yield [
                    $customer->name, $customer->whatsapp, $customer->email, $customer->address,
                    $customer->instagram, $customer->tiktok, $customer->emergency_contact_name,
                    $customer->emergency_contact_relation, $customer->emergency_contact_phone,
                    (string) $customer->bookings_count,
                    $types->contains('KTP') ? 'Ada' : 'Belum ada',
                    $types->contains('SIM') ? 'Ada' : 'Belum ada',
                    $types->contains('KK') ? 'Ada' : 'Belum ada',
                    'Data pelanggan tersimpan',
                ];
            }
            // Pelanggan dari booking yang tampil di halaman tidak hilang
            // diam-diam dari CSV; yang sudah disembunyikan tetap tidak ikut.
            foreach ($derived->cursor($search) as $booking) {
                yield [
                    $booking->customer_name, $booking->customer_whatsapp, $booking->customer_email, null,
                    $booking->customer_instagram, $booking->customer_tiktok,
                    $booking->emergency_contact_name, $booking->emergency_contact_relation,
                    $booking->emergency_contact_phone, (string) $booking->bookings_count,
                    'Belum ada', 'Belum ada', 'Belum ada',
                    'Pelanggan dari booking (belum tersimpan)',
                ];
            }
        });
    }

    /** @param list<string> $headers */
    private function csv(string $filename, array $headers, callable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($headers, $rows): void {
            $stream = fopen('php://output', 'w');
            if ($stream === false) {
                throw new \RuntimeException('Tidak dapat membuka aliran ekspor CSV.');
            }
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, $this->safe($headers));
            foreach ($rows() as $row) {
                fputcsv($stream, $this->safe(array_map(fn ($v): string => (string) ($v ?? ''), $row)));
            }
            fclose($stream);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, private, max-age=0',
            'Pragma' => 'no-cache',
            'Expires' => '0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** @param list<string> $values @return list<string> */
    private function safe(array $values): array
    {
        return array_map(function (string $value): string {
            $formula = preg_match('/^[\s\p{Z}\p{C}]*[=+\-@]/u', $value) === 1
                || preg_match('/^[\x00-\x20\x7F-\x9F]*[=+\-@]/', $value) === 1;
            return $formula ? "'".$value : $value;
        }, $values);
    }
}
