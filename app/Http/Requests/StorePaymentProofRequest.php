<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StorePaymentProofRequest extends FormRequest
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
            'tracking_token' => ['required', 'string', 'size:64'],
            'proof' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'tracking_token.required' => 'Token pelacakan privat wajib diisi.',
            'tracking_token.string' => 'Token pelacakan privat tidak valid.',
            'tracking_token.size' => 'Token pelacakan privat harus terdiri dari 64 karakter.',
            'proof.required' => 'Bukti transfer wajib diunggah.',
            'proof.image' => 'Bukti transfer harus berupa gambar.',
            'proof.mimes' => 'Bukti transfer harus berformat JPG, PNG, atau WebP.',
            'proof.max' => 'Ukuran bukti transfer maksimal 5 MB.',
        ];
    }
}
