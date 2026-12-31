<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\CustomerDocument;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class CustomerController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $searchDigits = preg_replace('/\D+/', '', $search);
        $searchNormalized = $searchDigits !== '' ? Customer::normalizeWhatsapp($searchDigits) : '';
        $searchLocal = str_starts_with($searchNormalized, '62') ? '0'.substr($searchNormalized, 2) : $searchNormalized;
        $matchesSearch = function ($w) use ($search, $searchNormalized, $searchLocal, $searchDigits) {
            $w->where('name', 'like', "%{$search}%");
            if ($searchDigits !== '') {
                $w->orWhere('whatsapp', 'like', "%{$searchDigits}%")
                    ->orWhere('whatsapp', 'like', "%{$searchNormalized}%")
                    ->orWhere('whatsapp', 'like', "%{$searchLocal}%");
            } else {
                $w->orWhere('whatsapp', 'like', "%{$search}%");
            }
        };
        $customers = Customer::query()
            ->when($search !== '', fn ($q) => $q->where($matchesSearch))
            ->with('documents:id,customer_id,document_type')
            ->withCount('bookings')
            ->latest()->paginate(20)->withQueryString();
        $savedWhatsapp = Customer::query()->pluck('whatsapp')->map(fn ($w) => Customer::normalizeWhatsapp($w))->all();
        // Sosmed/kontak darurat diambil dari booking TERBARU orang itu,
        // bukan MAX per kolom yang bisa mencampur antar-booking.
        $derivedCustomers = Booking::query()
            ->when($search !== '', fn ($q) => $q->where(function ($w) use ($search, $searchDigits, $searchNormalized, $searchLocal) {
                $w->where('customer_name', 'like', "%{$search}%");
                if ($searchDigits !== '') {
                    $w->orWhere('customer_whatsapp', 'like', "%{$searchDigits}%")
                        ->orWhere('customer_whatsapp', 'like', "%{$searchNormalized}%")
                        ->orWhere('customer_whatsapp', 'like', "%{$searchLocal}%");
                } else {
                    $w->orWhere('customer_whatsapp', 'like', "%{$search}%");
                }
            }))
            ->latest()->limit(500)->get()
            ->groupBy(fn ($b) => Customer::normalizeWhatsapp($b->customer_whatsapp))
            ->map(function ($group) {
                $latest = $group->first();
                $latest->bookings_count = $group->count();
                $latest->last_booking_at = $latest->created_at;
                return $latest;
            })
            ->reject(fn ($b) => in_array(Customer::normalizeWhatsapp($b->customer_whatsapp), $savedWhatsapp, true))
            ->take(20)->values();
        return view('admin.customers.index', compact('customers', 'derivedCustomers', 'search'));
    }

    public function create(Request $request): View
    {
        // Data pribadi tidak dibawa lewat URL: link hanya membawa booking_id,
        // server mengambil data penyewa dari booking itu.
        $booking = $request->filled('booking_id')
            ? Booking::query()->find($request->integer('booking_id'))
            : null;

        return view('admin.customers.create', ['customer' => new Customer([
            'name' => $booking?->customer_name,
            'whatsapp' => $booking?->customer_whatsapp,
            'email' => $booking?->customer_email,
            'instagram' => $booking?->customer_instagram,
            'tiktok' => $booking?->customer_tiktok,
            'emergency_contact_name' => $booking?->emergency_contact_name,
            'emergency_contact_relation' => $booking?->emergency_contact_relation,
            'emergency_contact_phone' => $booking?->emergency_contact_phone,
        ])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validated($request);
        $documentFiles = $this->validatedDocumentFiles($request);
        $storedPaths = [];
        $replacedPaths = [];

        try {
            $customer = DB::transaction(function () use ($validated, $documentFiles, &$storedPaths, &$replacedPaths): Customer {
                $customer = Customer::create($validated);
                foreach ($documentFiles as $type => $file) {
                    $this->saveDocumentSlot($customer, $type, $file, true, $storedPaths, $replacedPaths);
                }
                $this->linkBookings($customer);

                return $customer;
            });
        } catch (Throwable $exception) {
            Storage::disk('private')->delete($storedPaths);
            throw $exception;
        }
        Storage::disk('private')->delete($replacedPaths);

        return redirect()->route('admin.customers.show', $customer)->with('status', 'Data pelanggan berhasil ditambahkan.');
    }

    public function show(Customer $customer): View
    {
        $customer->load('documents');
        $bookings = Booking::query()->with('car')
            ->where(fn ($q) => $q->where('customer_id', $customer->id)
                ->orWhere(fn ($unlinked) => $unlinked->whereNull('customer_id')
                    ->whereIn('customer_whatsapp', $customer->whatsappVariants())))
            ->latest()->paginate(20);
        return view('admin.customers.show', compact('customer', 'bookings'));
    }

    public function edit(Customer $customer): View
    {
        $customer->load('documents');
        return view('admin.customers.edit', compact('customer'));
    }

    public function update(Request $request, Customer $customer): RedirectResponse
    {
        $validated = $this->validated($request, $customer);

        DB::transaction(function () use ($customer, $validated): void {
            $locked = Customer::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail();
            $locked->update($validated);
            // Ganti nomor WhatsApp: booking lama yang nomornya tidak cocok
            // lagi dilepas tautannya supaya riwayat tidak campur antar orang.
            $newWhatsapp = Customer::normalizeWhatsapp($locked->whatsapp);
            $mismatchedIds = Booking::query()
                ->where('customer_id', $locked->id)
                ->get(['id', 'customer_whatsapp'])
                ->filter(fn ($booking): bool => Customer::normalizeWhatsapp($booking->customer_whatsapp) !== $newWhatsapp)
                ->pluck('id');
            if ($mismatchedIds->isNotEmpty()) {
                Booking::query()->whereIn('id', $mismatchedIds)->update(['customer_id' => null]);
            }
            $this->linkBookings($locked);
            $customer->refresh();
        });

        return redirect()->route('admin.customers.show', $customer)->with('status', 'Data pelanggan berhasil diperbarui.');
    }

    public function storeDocument(Request $request, Customer $customer): RedirectResponse
    {
        // Slot terpisah KTP/SIM/KK mengirim satu file di field "document";
        // field lama "documents[]" tetap diterima agar form lama tidak rusak.
        $validated = $request->validate([
            'document_type' => ['required', Rule::in(['KTP', 'KK', 'SIM', 'Lainnya'])],
            'document' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240'],
            'documents' => ['nullable', 'array', 'min:1', 'max:10'],
            'documents.*' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240'],
        ]);
        $files = $request->hasFile('document')
            ? [$request->file('document')]
            : ($request->file('documents') ?? []);
        if ($files === []) {
            return back()->withErrors(['document' => 'Pilih file dokumen terlebih dahulu.'])->withInput();
        }
        $storedPaths = [];
        $replacedPaths = [];
        try {
            DB::transaction(function () use ($customer, $validated, $files, $request, &$storedPaths, &$replacedPaths): void {
                $locked = Customer::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail();
                foreach ($files as $file) {
                    $this->saveDocumentSlot($locked, $validated['document_type'], $file, $request->hasFile('document'), $storedPaths, $replacedPaths);
                }
            });
        } catch (Throwable $exception) {
            Storage::disk('private')->delete($storedPaths);
            throw $exception;
        }
        Storage::disk('private')->delete($replacedPaths);

        return back()->with('status', 'Dokumen '.$validated['document_type'].' berhasil diunggah.');
    }

    public function showDocument(Customer $customer, CustomerDocument $document): StreamedResponse
    {
        abort_unless($document->customer_id === $customer->id, 404);
        abort_unless(Storage::disk('private')->exists($document->path), 404);
        $mime = Storage::disk('private')->mimeType($document->path) ?: 'application/octet-stream';
        return Storage::disk('private')->response($document->path, $document->original_name, [
            'Content-Type' => $mime,
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroyDocument(Customer $customer, CustomerDocument $document): RedirectResponse
    {
        abort_unless($document->customer_id === $customer->id, 404);
        $path = DB::transaction(function () use ($customer, $document): string {
            $locked = CustomerDocument::query()->whereKey($document->id)
                ->where('customer_id', $customer->id)->lockForUpdate()->firstOrFail();
            $path = $locked->path;
            $locked->delete();

            return $path;
        });
        Storage::disk('private')->delete($path);

        return back()->with('status', 'Dokumen pelanggan berhasil dihapus.');
    }


    /** File dokumen dari form Tambah Pelanggan: documents[KTP|SIM|KK], semua opsional. */
    private function validatedDocumentFiles(Request $request): array
    {
        $request->validate([
            'documents' => ['nullable', 'array'],
            'documents.KTP' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240'],
            'documents.SIM' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240'],
            'documents.KK' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240'],
        ], [
            'documents.KTP.mimes' => 'Foto KTP harus berupa JPG, PNG, WebP, atau PDF maksimal 10 MB.',
            'documents.SIM.mimes' => 'Foto SIM harus berupa JPG, PNG, WebP, atau PDF maksimal 10 MB.',
            'documents.KK.mimes' => 'Foto KK harus berupa JPG, PNG, WebP, atau PDF maksimal 10 MB.',
        ]);

        $files = [];
        foreach (['KTP', 'SIM', 'KK'] as $type) {
            if ($request->hasFile("documents.{$type}")) {
                $files[$type] = $request->file("documents.{$type}");
            }
        }

        return $files;
    }

    /**
     * Simpan satu file ke slot dokumen privat; slot KTP/SIM/KK satu file
     * aktif. Path baru dicatat ke $storedPaths (dihapus bila transaksi
     * gagal) dan path lama ke $replacedPaths (dihapus setelah commit).
     *
     * @param  list<string>  $storedPaths
     * @param  list<string>  $replacedPaths
     */
    private function saveDocumentSlot(Customer $customer, string $type, $file, bool $replaceSlot = true, array &$storedPaths = [], array &$replacedPaths = []): void
    {
        $path = $file->store("customer-documents/{$customer->id}", 'private');
        if (! is_string($path) || $path === '') {
            throw new \RuntimeException('Dokumen pelanggan gagal disimpan.');
        }
        $storedPaths[] = $path;
        $customer->documents()->create([
            'document_type' => $type,
            'original_name' => $file->getClientOriginalName(),
            'path' => $path,
            'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
            'size' => $file->getSize(),
        ]);
        if ($replaceSlot && in_array($type, ['KTP', 'SIM', 'KK'], true)) {
            $replaced = $customer->documents()
                ->where('document_type', $type)
                ->reorder('id', 'desc')->skip(1)->take(100)->get();
            foreach ($replaced as $old) {
                $replacedPaths[] = $old->path;
                $old->delete();
            }
        }
    }

    private function validated(Request $request, ?Customer $customer = null): array
    {
        $request->merge([
            'whatsapp' => Customer::normalizeWhatsapp($request->input('whatsapp')),
            'instagram' => Customer::normalizeSocialUsername($request->input('instagram')),
            'tiktok' => Customer::normalizeSocialUsername($request->input('tiktok')),
            'emergency_contact_phone' => $request->filled('emergency_contact_phone')
                ? Customer::normalizeWhatsapp($request->input('emergency_contact_phone')) : null,
        ]);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'whatsapp' => ['required', 'string', 'max:15', 'regex:/^628\d{8,11}$/', Rule::unique('customers', 'whatsapp')->ignore($customer?->id)],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:1000'],
            'admin_notes' => ['nullable', 'string', 'max:2000'],
            'instagram' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9._]+$/'],
            'tiktok' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9._]+$/'],
            'emergency_contact_name' => ['required', 'string', 'max:255'],
            'emergency_contact_relation' => ['required', Rule::in(['Saudara kandung', 'Ayah', 'Ibu', 'Suami/Istri', 'Keluarga lainnya'])],
            'emergency_contact_phone' => ['required', 'string', 'max:15', 'regex:/^628\d{8,11}$/', 'different:whatsapp'],
        ], [
            'whatsapp.regex' => 'Masukkan nomor WhatsApp Indonesia yang valid.',
            'whatsapp.unique' => 'Nomor WhatsApp ini sudah dipakai data pelanggan lain.',
            'emergency_contact_name.required' => 'Nama kontak darurat wajib diisi.',
            'emergency_contact_relation.required' => 'Hubungan kontak darurat wajib dipilih.',
            'emergency_contact_phone.required' => 'Nomor WhatsApp/HP kontak darurat wajib diisi.',
            'emergency_contact_phone.regex' => 'Masukkan nomor WhatsApp kontak darurat yang valid.',
            'emergency_contact_phone.different' => 'Nomor kontak darurat tidak boleh sama dengan nomor WhatsApp penyewa.',
        ]);
        $duplicate = Customer::query()
            ->when($customer, fn ($q) => $q->whereKeyNot($customer->id))
            ->pluck('whatsapp')
            ->contains(fn ($w) => Customer::normalizeWhatsapp($w) === $validated['whatsapp']);
        if ($duplicate) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'whatsapp' => 'Nomor WhatsApp ini sudah dipakai data pelanggan lain.',
            ]);
        }

        return $validated;
    }

    private function linkBookings(Customer $customer): void
    {
        Booking::query()->whereIn('customer_whatsapp', $customer->whatsappVariants())
            ->whereNull('customer_id')->update(['customer_id' => $customer->id]);
    }
    public function destroy(Customer $customer): RedirectResponse
    {
        $documentPaths = DB::transaction(function () use ($customer): array {
            $locked = Customer::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail();
            $documentPaths = $locked->documents()->pluck('path')->all();

            Booking::query()->where('customer_id', $locked->id)->update(['customer_id' => null]);
            $locked->documents()->delete();
            $locked->delete();

            return $documentPaths;
        });
        Storage::disk('private')->delete($documentPaths);

        return redirect()->route('admin.customers.index')
            ->with('status', 'Pelanggan berhasil dihapus. Booking terkait tetap tersimpan tanpa tautan pelanggan.');
    }
}
