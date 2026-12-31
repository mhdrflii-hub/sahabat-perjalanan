<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\CustomerDocument;
use App\Models\DerivedCustomerDismissal;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class CustomerController extends Controller
{
    /** @var list<string> */
    private const AUDIT_FIELDS = [
        'name', 'whatsapp', 'email', 'address', 'admin_notes', 'instagram',
        'tiktok', 'emergency_contact_name', 'emergency_contact_relation',
        'emergency_contact_phone',
    ];

    public function index(Request $request): View
    {
        $searchInput = $request->query('q', '');
        $search = is_string($searchInput) ? trim($searchInput) : '';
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
        $dismissals = DerivedCustomerDismissal::query()->pluck('dismissed_through_booking_id', 'whatsapp');
        $duplicateWhatsapp = Customer::query()->select('whatsapp')->groupBy('whatsapp')
            ->havingRaw('COUNT(*) > 1')->pluck('whatsapp');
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
            ->map(function ($group) use ($dismissals) {
                $latest = $group->first();
                $dismissedThrough = (int) ($dismissals[Customer::normalizeWhatsapp($latest->customer_whatsapp)] ?? 0);
                $latest->bookings_count = $dismissedThrough > 0
                    ? $group->filter(fn ($b): bool => (int) $b->id > $dismissedThrough)->count()
                    : $group->count();
                $latest->last_booking_at = $latest->created_at;
                return $latest;
            })
            ->reject(fn ($b) => in_array(Customer::normalizeWhatsapp($b->customer_whatsapp), $savedWhatsapp, true))
            ->reject(function ($b) use ($dismissals): bool {
                $whatsapp = Customer::normalizeWhatsapp($b->customer_whatsapp);
                return isset($dismissals[$whatsapp]) && (int) $b->id <= (int) $dismissals[$whatsapp];
            })
            ->take(20)->values();
        return view('admin.customers.index', compact('customers', 'derivedCustomers', 'search', 'duplicateWhatsapp'));
    }

    public function dismissDerived(Request $request, ActivityLogger $activity): RedirectResponse
    {
        $validated = $request->validate(['booking_id' => ['required', 'integer', 'min:1']]);
        $booking = Booking::query()->findOrFail($validated['booking_id']);
        $whatsapp = Customer::normalizeWhatsapp($booking->customer_whatsapp);
        abort_if($whatsapp === '', 422);
        $matching = Booking::query()->get(['id', 'customer_whatsapp'])
            ->filter(fn ($item): bool => Customer::normalizeWhatsapp($item->customer_whatsapp) === $whatsapp);
        $throughId = (int) $matching->max('id');
        DerivedCustomerDismissal::query()->updateOrCreate(
            ['whatsapp' => $whatsapp],
            ['dismissed_through_booking_id' => $throughId, 'dismissed_by_user_id' => $request->user()?->id],
        );
        $activity->record('customer.derived_dismissed', 'Pelanggan dari booking disembunyikan dari daftar belum tersimpan.', null, [
            'booking_id' => $booking->id,
            'dismissed_through_booking_id' => $throughId,
            'booking_count' => $matching->count(),
        ]);
        return back()->with('status', 'Pelanggan dari booking disembunyikan. Riwayat booking tetap tersimpan dan akan muncul lagi bila ada booking baru.');
    }

    public function create(Request $request): View
    {
        // Data pribadi tidak dibawa lewat URL: link hanya membawa booking_id,
        // server mengambil data penyewa dari booking itu.
        $bookingId = $request->query('booking_id');
        $booking = is_string($bookingId) && ctype_digit($bookingId)
            ? Booking::query()->find((int) $bookingId)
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

    public function store(Request $request, ActivityLogger $activity): RedirectResponse
    {
        $validated = $this->validated($request);
        $documentFiles = $this->validatedDocumentFiles($request);
        $storedPaths = [];
        $replacedPaths = [];

        try {
            $customer = DB::transaction(function () use ($validated, $documentFiles, $activity, &$storedPaths, &$replacedPaths): Customer {
                $this->ensureWhatsappAvailable($validated['whatsapp']);
                $customer = Customer::create($validated);
                $savedDocuments = [];
                foreach ($documentFiles as $type => $file) {
                    $savedDocuments[] = $this->saveDocumentSlot($customer, $type, $file, true, $storedPaths, $replacedPaths);
                }
                $this->linkBookings($customer);
                $activity->record('customer.created', 'Data pelanggan #'.$customer->id.' ditambahkan.', $customer, [
                    'before' => [],
                    'after' => $this->auditSnapshot($customer->only(self::AUDIT_FIELDS)),
                    'document_types' => array_keys($documentFiles),
                ]);
                foreach ($savedDocuments as $saved) {
                    $this->recordDocumentActivity($activity, $customer, $saved);
                }

                return $customer;
            });
        } catch (QueryException $exception) {
            Storage::disk('private')->delete($storedPaths);
            // Balapan dua submit nomor sama: unique index yang menang,
            // tampilkan sebagai error validasi, bukan 500.
            if ($this->isWhatsappUniqueViolation($exception)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'whatsapp' => 'Nomor WhatsApp ini sudah dipakai data pelanggan lain.',
                ]);
            }
            throw $exception;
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

    public function update(Request $request, Customer $customer, ActivityLogger $activity): RedirectResponse
    {
        $validated = $this->validated($request, $customer);

        try {
            DB::transaction(function () use ($customer, $validated, $activity): void {
                $locked = Customer::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail();
                $this->ensureWhatsappAvailable($validated['whatsapp'], $locked->id);
                $before = $locked->only(self::AUDIT_FIELDS);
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
                $after = $locked->fresh()->only(self::AUDIT_FIELDS);
                $changedFields = array_values(array_filter(
                    self::AUDIT_FIELDS,
                    fn (string $field): bool => ($before[$field] ?? null) !== ($after[$field] ?? null),
                ));
                $activity->record('customer.updated', 'Data pelanggan #'.$locked->id.' diperbarui.', $locked, [
                    'before' => $this->auditSnapshot($before),
                    'after' => $this->auditSnapshot($after),
                    'changed_fields' => $changedFields,
                ]);
                $customer->refresh();
            });
        } catch (QueryException $exception) {
            if ($this->isWhatsappUniqueViolation($exception)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'whatsapp' => 'Nomor WhatsApp ini sudah dipakai data pelanggan lain.',
                ]);
            }
            throw $exception;
        }

        return redirect()->route('admin.customers.show', $customer)->with('status', 'Data pelanggan berhasil diperbarui.');
    }

    public function storeDocument(Request $request, Customer $customer, ActivityLogger $activity): RedirectResponse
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
            DB::transaction(function () use ($customer, $validated, $files, $request, $activity, &$storedPaths, &$replacedPaths): void {
                $locked = Customer::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail();
                foreach ($files as $file) {
                    $saved = $this->saveDocumentSlot($locked, $validated['document_type'], $file, $request->hasFile('document'), $storedPaths, $replacedPaths);
                    $this->recordDocumentActivity($activity, $locked, $saved);
                }
            });
        } catch (Throwable $exception) {
            Storage::disk('private')->delete($storedPaths);
            throw $exception;
        }
        Storage::disk('private')->delete($replacedPaths);

        return back()->with('status', 'Dokumen '.$validated['document_type'].' berhasil diunggah.');
    }

    public function showDocument(Customer $customer, CustomerDocument $document, ActivityLogger $activity): StreamedResponse
    {
        abort_unless($document->customer_id === $customer->id, 404);
        abort_unless(Storage::disk('private')->exists($document->path), 404);
        $activity->record(
            'customer.document_viewed',
            'Dokumen '.$document->document_type.' pelanggan #'.$customer->id.' dibuka.',
            $customer,
            ['customer_id' => $customer->id, 'document_type' => $document->document_type, 'document_id' => $document->id],
        );
        $mime = Storage::disk('private')->mimeType($document->path) ?: 'application/octet-stream';
        return Storage::disk('private')->response($document->path, $document->original_name, [
            'Content-Type' => $mime,
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroyDocument(Customer $customer, CustomerDocument $document, ActivityLogger $activity): RedirectResponse
    {
        abort_unless($document->customer_id === $customer->id, 404);
        $path = DB::transaction(function () use ($customer, $document, $activity): string {
            $locked = CustomerDocument::query()->whereKey($document->id)
                ->where('customer_id', $customer->id)->lockForUpdate()->firstOrFail();
            $path = $locked->path;
            $documentType = $locked->document_type;
            $documentId = $locked->id;
            $locked->delete();
            $activity->record(
                'customer.document_deleted',
                'Dokumen '.$documentType.' pelanggan #'.$customer->id.' dihapus.',
                $customer,
                [
                    'before' => ['document_type' => $documentType, 'document_id' => $documentId],
                    'after' => [],
                    'customer_id' => $customer->id,
                    'document_type' => $documentType,
                    'document_id' => $documentId,
                ],
            );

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
     * @return array{document: CustomerDocument, replaced_count: int}
     */
    private function saveDocumentSlot(Customer $customer, string $type, $file, bool $replaceSlot = true, array &$storedPaths = [], array &$replacedPaths = []): array
    {
        $path = $file->store("customer-documents/{$customer->id}", 'private');
        if (! is_string($path) || $path === '') {
            throw new \RuntimeException('Dokumen pelanggan gagal disimpan.');
        }
        $storedPaths[] = $path;
        $document = $customer->documents()->create([
            'document_type' => $type,
            'original_name' => $file->getClientOriginalName(),
            'path' => $path,
            'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
            'size' => $file->getSize(),
        ]);
        $replacedCount = 0;
        if ($replaceSlot && in_array($type, ['KTP', 'SIM', 'KK'], true)) {
            $replaced = $customer->documents()
                ->where('document_type', $type)
                ->reorder('id', 'desc')->skip(1)->take(100)->get();
            foreach ($replaced as $old) {
                $replacedPaths[] = $old->path;
                $old->delete();
                $replacedCount++;
            }
        }

        return ['document' => $document, 'replaced_count' => $replacedCount];
    }

    /**
     * Snapshot audit pelanggan: hanya menandai field terisi/kosong.
     * Nilai PII mentah (nama, WhatsApp, email, alamat, sosmed, kontak
     * darurat, catatan admin) tidak pernah masuk activity log.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, ?string>
     */
    private function auditSnapshot(array $values): array
    {
        $snapshot = [];
        foreach (self::AUDIT_FIELDS as $field) {
            $value = $values[$field] ?? null;
            $snapshot[$field] = $value === null || $value === '' ? null : '[disembunyikan]';
        }

        return $snapshot;
    }

    /** @param array{document: CustomerDocument, replaced_count: int} $saved */
    private function recordDocumentActivity(ActivityLogger $activity, Customer $customer, array $saved): void
    {
        $document = $saved['document'];
        $replaced = $saved['replaced_count'] > 0;
        // Nama file asli dan path privat sengaja tidak dicatat.
        $activity->record(
            $replaced ? 'customer.document_replaced' : 'customer.document_uploaded',
            'Dokumen '.$document->document_type.' pelanggan #'.$customer->id.($replaced ? ' diganti.' : ' diunggah.'),
            $customer,
            [
                'before' => $replaced ? ['document_type' => $document->document_type] : [],
                'after' => ['document_type' => $document->document_type, 'document_id' => $document->id],
                'customer_id' => $customer->id,
                'document_type' => $document->document_type,
                'document_id' => $document->id,
                'replaced_count' => $saved['replaced_count'],
            ],
        );
    }

    /**
     * Cek ulang di dalam transaksi dengan baris terkunci: dua submit
     * bersamaan nomor sama (format apa pun) tidak sama-sama lolos.
     */
    private function ensureWhatsappAvailable(string $whatsapp, ?int $ignoreId = null): void
    {
        $normalized = Customer::normalizeWhatsapp($whatsapp);
        $duplicate = Customer::query()
            ->when($ignoreId !== null, fn ($q) => $q->whereKeyNot($ignoreId))
            ->orderBy('id')
            ->lockForUpdate()
            ->pluck('whatsapp')
            ->contains(fn ($stored): bool => Customer::normalizeWhatsapp($stored) === $normalized);

        if ($duplicate) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'whatsapp' => 'Nomor WhatsApp ini sudah dipakai data pelanggan lain.',
            ]);
        }
    }

    private function isWhatsappUniqueViolation(QueryException $exception): bool
    {
        return str_contains($exception->getMessage(), 'customers_whatsapp_unique')
            || str_contains($exception->getMessage(), 'customers.whatsapp');
    }

    private function validated(Request $request, ?Customer $customer = null): array
    {
        // Input array dibiarkan gagal aturan string, bukan 500.
        $merge = [];
        if (is_string($request->input('whatsapp'))
            && preg_match('/^\+?[0-9\s().-]+$/', trim($request->input('whatsapp'))) === 1) {
            $merge['whatsapp'] = Customer::normalizeWhatsapp($request->input('whatsapp'));
        }
        if (is_string($request->input('instagram')) || $request->input('instagram') === null) {
            $merge['instagram'] = Customer::normalizeSocialUsername($request->input('instagram'), 'instagram');
        }
        if (is_string($request->input('tiktok')) || $request->input('tiktok') === null) {
            $merge['tiktok'] = Customer::normalizeSocialUsername($request->input('tiktok'), 'tiktok');
        }
        if (is_string($request->input('emergency_contact_phone'))) {
            $merge['emergency_contact_phone'] = $request->filled('emergency_contact_phone')
                && preg_match('/^\+?[0-9\s().-]+$/', trim($request->input('emergency_contact_phone'))) === 1
                ? Customer::normalizeWhatsapp($request->input('emergency_contact_phone'))
                : ($request->filled('emergency_contact_phone') ? $request->input('emergency_contact_phone') : null);
        } elseif ($request->input('emergency_contact_phone') === null) {
            $merge['emergency_contact_phone'] = null;
        }
        $request->merge($merge);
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
    public function destroy(Customer $customer, ActivityLogger $activity): RedirectResponse
    {
        $documentPaths = DB::transaction(function () use ($customer, $activity): array {
            $locked = Customer::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail();
            $before = $this->auditSnapshot($locked->only(self::AUDIT_FIELDS));
            $documents = $locked->documents()->get(['id', 'document_type', 'path']);
            $documentPaths = $documents->pluck('path')->all();
            $linkedBookingCount = Booking::query()->where('customer_id', $locked->id)->count();
            $customerId = $locked->id;

            Booking::query()->where('customer_id', $locked->id)->update(['customer_id' => null]);
            $locked->documents()->delete();
            $locked->delete();
            $activity->record('customer.deleted', 'Data pelanggan #'.$customerId.' dihapus.', $locked, [
                'before' => $before,
                'after' => [],
                'document_types' => $documents->pluck('document_type')->unique()->values()->all(),
                'document_count' => $documents->count(),
                'unlinked_booking_count' => $linkedBookingCount,
            ]);

            return $documentPaths;
        });
        Storage::disk('private')->delete($documentPaths);

        return redirect()->route('admin.customers.index')
            ->with('status', 'Pelanggan berhasil dihapus. Booking terkait tetap tersimpan tanpa tautan pelanggan.');
    }
}
