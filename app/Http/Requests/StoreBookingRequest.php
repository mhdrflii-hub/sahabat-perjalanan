<?php

namespace App\Http\Requests;

use App\Models\Customer;
use App\Services\BookingDraftService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBookingRequest extends FormRequest
{
    /** Error validasi mendarat tepat di kotak error form (penting di HP). */
    protected $redirectFragment = 'booking-form-errors';

    protected function prepareForValidation(): void
    {
        // Input array dibiarkan apa adanya supaya gagal aturan string
        // dengan pesan validasi, bukan 500 karena cast/normalisasi.
        $whatsappInput = $this->input('customer_whatsapp', '');
        $whatsapp = is_string($whatsappInput) ? $whatsappInput : '';

        $merge = [];
        if (is_string($this->input('customer_instagram')) || $this->input('customer_instagram') === null) {
            $merge['customer_instagram'] = Customer::normalizeSocialUsername($this->input('customer_instagram'), 'instagram');
        }
        if (is_string($this->input('customer_tiktok')) || $this->input('customer_tiktok') === null) {
            $merge['customer_tiktok'] = Customer::normalizeSocialUsername($this->input('customer_tiktok'), 'tiktok');
        }
        if (is_string($this->input('emergency_contact_phone'))) {
            $merge['emergency_contact_phone'] = $this->filled('emergency_contact_phone')
                && preg_match('/^\+?[0-9\s().-]+$/', trim($this->input('emergency_contact_phone'))) === 1
                ? Customer::normalizeWhatsapp($this->input('emergency_contact_phone'))
                : ($this->filled('emergency_contact_phone') ? $this->input('emergency_contact_phone') : null);
        } elseif ($this->input('emergency_contact_phone') === null) {
            $merge['emergency_contact_phone'] = null;
        }
        $this->merge($merge);

        // Titik diterima sebagai pemisah, sama seperti kontak darurat,
        // data pelanggan admin, dan pengaturan WhatsApp bisnis.
        if (! is_string($whatsappInput) || preg_match('/^\+?[0-9\s().-]+$/', $whatsapp) !== 1) {
            return;
        }

        $normalizedWhatsapp = preg_replace('/\D+/', '', $whatsapp);

        if (str_starts_with($normalizedWhatsapp, '0')) {
            $normalizedWhatsapp = '62'.substr($normalizedWhatsapp, 1);
        } elseif (str_starts_with($normalizedWhatsapp, '8')) {
            $normalizedWhatsapp = '62'.$normalizedWhatsapp;
        }

        $this->merge(['customer_whatsapp' => $normalizedWhatsapp]);
    }

    protected function failedValidation(Validator $validator): void
    {
        // Perbarui draft mobil ini dengan isian terakhir sebelum kembali
        // ke form, supaya refresh sesudah error tidak mengosongkan form.
        app(BookingDraftService::class)->rememberFromRequest($this);
        parent::failedValidation($validator);
    }

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'car_id' => ['required', 'integer', 'exists:cars,id'],
            'service_type' => ['required', Rule::in(['self_drive', 'with_driver'])],
            'pickup_date' => ['required', 'date', 'after_or_equal:today', 'before_or_equal:'.now()->addYear()->toDateString()],
            'return_date' => ['required', 'date', 'after_or_equal:pickup_date'],
            'pickup_location' => ['required', 'string', 'max:255'],
            'return_location' => ['required', 'string', 'max:255'],
            'customer_name' => ['required', 'string', 'max:255'],
            'customer_whatsapp' => ['required', 'string', 'max:15', 'regex:/^628\d{8,11}$/'],
            'customer_email' => ['nullable', 'email', 'max:255'],
            'customer_notes' => ['nullable', 'string', 'max:2000'],
            'customer_instagram' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9._]+$/'],
            'customer_tiktok' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9._]+$/'],
            'emergency_contact_name' => ['required', 'string', 'max:255'],
            'emergency_contact_relation' => ['required', Rule::in(['Saudara kandung', 'Ayah', 'Ibu', 'Suami/Istri', 'Keluarga lainnya'])],
            'emergency_contact_phone' => ['required', 'string', 'max:15', 'regex:/^628\d{8,11}$/', 'different:customer_whatsapp'],
            'idempotency_key' => ['nullable', 'string', 'max:80'],
            'requirements_confirmed' => ['exclude_unless:service_type,self_drive', 'required', 'accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'car_id.required' => 'Kendaraan wajib dipilih.',
            'car_id.integer' => 'Pilihan kendaraan tidak valid.',
            'car_id.exists' => 'Kendaraan yang dipilih tidak tersedia.',
            'service_type.required' => 'Jenis layanan wajib dipilih.',
            'service_type.in' => 'Jenis layanan yang dipilih tidak valid.',
            'pickup_date.required' => 'Tanggal pengambilan wajib diisi.',
            'pickup_date.date' => 'Tanggal pengambilan tidak valid.',
            'pickup_date.after_or_equal' => 'Tanggal pengambilan tidak boleh sebelum hari ini.',
            'pickup_date.before_or_equal' => 'Tanggal pengambilan maksimal 1 tahun dari hari ini. Untuk jadwal lebih jauh, silakan hubungi admin.',
            'return_date.required' => 'Tanggal pengembalian wajib diisi.',
            'return_date.date' => 'Tanggal pengembalian tidak valid.',
            'return_date.after_or_equal' => 'Tanggal pengembalian tidak boleh sebelum tanggal pengambilan.',
            'pickup_location.required' => 'Lokasi pengambilan wajib diisi.',
            'pickup_location.string' => 'Lokasi pengambilan harus berupa teks.',
            'pickup_location.max' => 'Lokasi pengambilan maksimal 255 karakter.',
            'return_location.required' => 'Lokasi pengembalian wajib diisi.',
            'return_location.string' => 'Lokasi pengembalian harus berupa teks.',
            'return_location.max' => 'Lokasi pengembalian maksimal 255 karakter.',
            'customer_name.required' => 'Nama lengkap wajib diisi.',
            'customer_name.string' => 'Nama lengkap harus berupa teks.',
            'customer_name.max' => 'Nama lengkap maksimal 255 karakter.',
            'customer_whatsapp.required' => 'Nomor WhatsApp wajib diisi.',
            'customer_whatsapp.string' => 'Nomor WhatsApp harus berupa teks.',
            'customer_whatsapp.regex' => 'Masukkan nomor WhatsApp yang valid.',
            'customer_email.email' => 'Masukkan alamat email yang valid.',
            'customer_email.max' => 'Email maksimal 255 karakter.',
            'customer_notes.string' => 'Catatan tambahan harus berupa teks.',
            'customer_notes.max' => 'Catatan tambahan maksimal 2.000 karakter.',
            'customer_instagram.regex' => 'Username Instagram tidak valid.',
            'customer_tiktok.regex' => 'Username TikTok tidak valid.',
            'emergency_contact_name.required' => 'Nama kontak darurat wajib diisi.',
            'emergency_contact_relation.required' => 'Hubungan kontak darurat wajib dipilih.',
            'emergency_contact_phone.required' => 'Nomor WhatsApp/HP kontak darurat wajib diisi.',
            'emergency_contact_phone.regex' => 'Masukkan nomor WhatsApp kontak darurat yang valid.',
            'emergency_contact_phone.different' => 'Nomor kontak darurat tidak boleh sama dengan nomor WhatsApp penyewa.',
            'requirements_confirmed.required' => 'Anda harus menyetujui persyaratan lepas kunci sebelum konfirmasi.',
            'requirements_confirmed.accepted' => 'Anda harus menyetujui persyaratan lepas kunci sebelum konfirmasi.',
        ];
    }
}
