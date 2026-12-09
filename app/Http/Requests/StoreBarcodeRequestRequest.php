<?php

namespace App\Http\Requests;

use App\Support\StoCategory;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBarcodeRequestRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() !== null
            && ($this->user()->isAdmin() || $this->user()->isScanner());
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'material_code' => [
                'required',
                'string',
                Rule::exists('master_materials', 'material_code')->where('is_active', true),
            ],
            'shape_code' => ['required', 'string', Rule::in(['RF', 'RR', 'RH'])],

            // RF (Flat) dimensions
            'thickness' => ['required_if:shape_code,RF', 'nullable', 'integer', 'min:1', 'max:999'],
            'width' => ['required_if:shape_code,RF', 'nullable', 'integer', 'min:1', 'max:9999'],

            // RH (Hollow) dimensions
            'd_outer' => ['required_if:shape_code,RH', 'nullable', 'integer', 'min:1', 'max:999'],
            'd_inner' => ['required_if:shape_code,RH', 'nullable', 'integer', 'min:1', 'max:9999', 'lt:d_outer'],

            // RR (Round) dimensions (diameter)
            'diameter' => ['required_if:shape_code,RR', 'nullable', 'integer', 'min:1', 'max:999'],

            // Length is required for all
            'length' => ['required', 'integer', 'min:1', 'max:9999'],

            'lot_number' => ['required', 'string', 'max:255'],
            'plant_id' => [
                'required',
                Rule::exists('plants', 'id')->where('is_active', true),
            ],
            'location_id' => [
                'required',
                Rule::exists('locations', 'id')->where(fn ($query) => $query
                    ->where('plant_id', $this->input('plant_id'))
                    ->where('category', StoCategory::RAW_MATERIAL)
                    ->where('is_active', true)),
            ],
            'print_count' => ['required', 'integer', 'min:1'],
        ];
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        // Nullify irrelevant dimensions based on shape code
        if ($this->shape_code === 'RF') {
            $this->merge([
                'diameter' => null,
                'd_inner' => null,
                'd_outer' => null,
            ]);
        } elseif ($this->shape_code === 'RH') {
            $this->merge([
                'thickness' => null,
                'width' => null,
                'diameter' => null,
            ]);
        } elseif ($this->shape_code === 'RR') {
            $this->merge([
                'thickness' => null,
                'width' => null,
                'd_inner' => null,
                'd_outer' => null,
            ]);
        }

        if ($this->has('lot_number')) {
            $this->merge([
                'lot_number' => trim((string) $this->input('lot_number')),
            ]);
        }
    }

    /**
     * Get custom messages for validator errors.
     */
    public function messages(): array
    {
        return [
            'material_code.required' => 'Nama Material wajib diisi.',
            'material_code.exists' => 'Material tidak ditemukan atau tidak aktif.',
            'shape_code.required' => 'Jenis wajib dipilih.',
            'shape_code.in' => 'Jenis harus flat, round, atau hollow.',
            'thickness.required_if' => 'Thickness wajib diisi untuk jenis flat.',
            'thickness.min' => 'Thickness harus lebih dari 0.',
            'thickness.max' => 'Thickness maksimal 999.',
            'width.required_if' => 'Width wajib diisi untuk jenis flat.',
            'width.min' => 'Width harus lebih dari 0.',
            'width.max' => 'Width maksimal 9999.',
            'd_outer.required_if' => 'Diameter luar (d_outer) wajib diisi untuk jenis hollow.',
            'd_outer.min' => 'Diameter luar (d_outer) harus lebih dari 0.',
            'd_outer.max' => 'Diameter luar (d_outer) maksimal 999.',
            'd_inner.required_if' => 'Diameter dalam (d_inner) wajib diisi untuk jenis hollow.',
            'd_inner.min' => 'Diameter dalam (d_inner) harus lebih dari 0.',
            'd_inner.max' => 'Diameter dalam (d_inner) maksimal 9999.',
            'd_inner.lt' => 'Diameter dalam (d_inner) harus lebih kecil dari diameter luar (d_outer).',
            'diameter.required_if' => 'Diameter wajib diisi untuk jenis round.',
            'diameter.min' => 'Diameter harus lebih dari 0.',
            'diameter.max' => 'Diameter maksimal 999.',
            'length.required' => 'Length wajib diisi.',
            'length.min' => 'Length harus lebih dari 0.',
            'length.max' => 'Length maksimal 9999.',
            'lot_number.required' => 'Lot Number wajib diisi.',
            'plant_id.required' => 'Plant wajib dipilih.',
            'plant_id.exists' => 'Plant tidak valid atau tidak aktif.',
            'location_id.required' => 'Lokasi wajib dipilih.',
            'location_id.exists' => 'Lokasi tidak valid atau tidak sesuai dengan Plant yang dipilih.',
            'print_count.required' => 'Jumlah barcode dicetak wajib diisi.',
            'print_count.integer' => 'Jumlah barcode dicetak harus berupa angka bulat.',
            'print_count.min' => 'Jumlah barcode dicetak minimal 1.',
        ];
    }
}
