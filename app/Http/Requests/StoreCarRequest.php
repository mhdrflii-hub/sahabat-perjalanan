<?php

namespace App\Http\Requests;

use App\Models\Car;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StoreCarRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    protected function prepareForValidation(): void
    {
        $name = $this->input('name');
        $slug = $this->input('slug');
        if (! is_string($name) && ! is_string($slug)) {
            return;
        }
        // Kanonikkan sebelum aturan unik slug, supaya varian huruf
        // besar/kecil tidak lolos lalu bertabrakan saat disimpan.
        if (Car::isAlphardIdentity(is_string($name) ? $name : null, is_string($slug) ? $slug : null)) {
            $this->merge(['name' => 'Alphard G', 'slug' => 'alphard-g']);
        } elseif (Car::isHiaceIdentity(is_string($name) ? $name : null, is_string($slug) ? $slug : null)) {
            $this->merge(['name' => 'Hiace', 'slug' => 'hiace']);
        } elseif (is_string($slug)) {
            $this->merge(['slug' => Str::lower(trim($slug))]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', 'alpha_dash', Rule::unique('cars', 'slug')->ignore($this->route('car'))],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'make' => ['nullable', 'string', 'max:100'],
            'model' => ['nullable', 'string', 'max:100'],
            'year' => ['nullable', 'integer', 'min:1900', 'max:'.(now()->year + 1)],
            'transmission' => ['nullable', 'string', 'max:30'],
            'fuel_type' => ['nullable', 'string', 'max:30'],
            'passenger_capacity' => ['nullable', 'integer', 'min:1', 'max:50'],
            'luggage_capacity' => ['nullable', 'integer', 'min:0', 'max:50'],
            'unit_count' => ['sometimes', 'required', 'integer', 'min:1', 'max:100'],
            'description' => ['nullable', 'string', 'max:5000'],
            'features' => ['nullable', 'string', 'max:3000'],
            'is_active' => ['sometimes', 'boolean'],
            'images' => ['sometimes', 'array', 'max:10'],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];
    }
}
