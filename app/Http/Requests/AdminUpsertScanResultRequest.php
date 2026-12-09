<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Services\ShapeFormatter;
use App\Support\StoCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdminUpsertScanResultRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() === true;
    }

    public function rules(): array
    {
        $category = $this->stoCategory();
        $operatorRole = $category === StoCategory::FINISHED_GOOD
            ? User::ROLE_SCANNER_FG
            : User::ROLE_SCANNER;

        $shapeRule = $category === StoCategory::FINISHED_GOOD
            ? ['required', 'string', 'regex:/^[A-Z][FRH]$/']
            : ['required', 'string', Rule::in(['RF', 'RR', 'RH'])];

        return [
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')->where('role', $operatorRole)],
            'plant_id' => ['required', 'integer', Rule::exists('plants', 'id')->where('is_active', true)],
            'location_name' => ['required', 'string', 'max:100'],
            'barcode_raw' => ['required', 'string', 'max:150'],
            'barcode_material' => ['required', 'string', 'max:100'],
            'lot_number' => ['required', 'string', 'max:100'],
            'qty' => ['required', 'integer', 'min:1'],
            'material_code' => ['required', 'string', Rule::exists('master_materials', 'material_code')->where('is_active', true)],
            'material_name' => ['required', 'string', 'max:255'],
            'shape_code' => $shapeRule,
            'shape_name' => ['required', 'string', Rule::in(['flat', 'round', 'hollow'])],
            'thickness' => ['nullable', 'integer', 'min:1'],
            'width' => ['nullable', 'integer', 'min:1'],
            'diameter' => ['nullable', 'integer', 'min:1'],
            'd_inner' => ['nullable', 'integer', 'min:1'],
            'd_outer' => ['nullable', 'integer', 'min:1'],
            'length' => ['required', 'integer', 'min:1'],
            'keterangan' => ['required', 'string', Rule::exists('master_keterangan', 'name')->where('is_active', true)],
            'scan_source' => ['nullable', 'string', 'max:50'],
            'created_at' => ['required', 'date'],
            'force_save' => ['sometimes', 'boolean'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $shapeCode = $this->input('shape_code');
            $shapeName = $this->input('shape_name');
            $shapeKey = ShapeFormatter::shapeKey($shapeCode);

            if ($shapeKey === null) {
                return;
            }

            if ($shapeName !== $shapeKey) {
                $validator->errors()->add('shape_name', "Shape {$shapeCode} harus menggunakan nama {$shapeKey}.");
            }

            if ($shapeKey === 'flat') {
                if (! $this->filled('thickness')) {
                    $validator->errors()->add('thickness', "Thickness wajib diisi untuk shape {$shapeName}.");
                }

                if (! $this->filled('width')) {
                    $validator->errors()->add('width', "Width wajib diisi untuk shape {$shapeName}.");
                }

                if ($this->filled('diameter')) {
                    $validator->errors()->add('diameter', "Diameter harus kosong untuk shape {$shapeName}.");
                }

                if ($this->filled('d_inner') || $this->filled('d_outer')) {
                    $validator->errors()->add('d_outer', "Diameter luar/dalam harus kosong untuk shape {$shapeName}.");
                }
            }

            if ($shapeKey === 'hollow') {
                if (! $this->filled('d_outer')) {
                    $validator->errors()->add('d_outer', 'Diameter luar (d_outer) wajib diisi untuk shape hollow.');
                }

                if (! $this->filled('d_inner')) {
                    $validator->errors()->add('d_inner', 'Diameter dalam (d_inner) wajib diisi untuk shape hollow.');
                }

                if ($this->filled('d_inner') && $this->filled('d_outer') && (int) $this->input('d_inner') >= (int) $this->input('d_outer')) {
                    $validator->errors()->add('d_inner', 'Diameter dalam (d_inner) harus lebih kecil dari diameter luar (d_outer).');
                }

                if ($this->filled('thickness') || $this->filled('width') || $this->filled('diameter')) {
                    $validator->errors()->add('thickness', 'Thickness, width, dan diameter harus kosong untuk shape hollow.');
                }
            }

            if ($shapeKey === 'round') {
                if (! $this->filled('diameter')) {
                    $validator->errors()->add('diameter', 'Diameter wajib diisi untuk shape round.');
                }

                if ($this->filled('thickness')) {
                    $validator->errors()->add('thickness', 'Thickness harus kosong untuk shape round.');
                }

                if ($this->filled('width')) {
                    $validator->errors()->add('width', 'Width harus kosong untuk shape round.');
                }

                if ($this->filled('d_inner') || $this->filled('d_outer')) {
                    $validator->errors()->add('d_outer', 'Diameter luar/dalam hollow harus kosong untuk shape round.');
                }
            }
        });
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'location_name' => trim((string) $this->input('location_name')),
            'barcode_raw' => trim((string) $this->input('barcode_raw')),
            'barcode_material' => strtoupper(trim((string) $this->input('barcode_material'))),
            'lot_number' => trim((string) $this->input('lot_number')) !== '' ? trim((string) $this->input('lot_number')) : '-',
            'material_code' => strtoupper(trim((string) $this->input('material_code'))),
            'material_name' => trim((string) $this->input('material_name')),
            'shape_code' => strtoupper(trim((string) $this->input('shape_code'))),
            'shape_name' => strtolower(trim((string) $this->input('shape_name'))),
            'scan_source' => trim((string) ($this->input('scan_source') ?: 'admin')),
        ]);
    }

    private function stoCategory(): string
    {
        return StoCategory::fromRequest($this);
    }
}
