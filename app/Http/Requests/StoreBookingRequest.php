<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBookingRequest extends FormRequest
{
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
            'pickup_date' => ['required', 'date', 'after_or_equal:today'],
            'return_date' => ['required', 'date', 'after_or_equal:pickup_date'],
            'pickup_location' => ['required', 'string', 'max:255'],
            'return_location' => ['required', 'string', 'max:255'],
            'customer_name' => ['required', 'string', 'max:255'],
            'customer_whatsapp' => ['required', 'string', 'max:25', 'regex:/^(?=(?:\D*\d){9,15}\D*$)\+?[0-9\s()-]+$/'],
            'customer_email' => ['nullable', 'email', 'max:255'],
            'customer_notes' => ['nullable', 'string', 'max:2000'],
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
            'requirements_confirmed.required' => 'Anda harus menyetujui persyaratan lepas kunci sebelum konfirmasi.',
            'requirements_confirmed.accepted' => 'Anda harus menyetujui persyaratan lepas kunci sebelum konfirmasi.',
        ];
    }
}
