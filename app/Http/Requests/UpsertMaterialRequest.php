<?php

namespace App\Http\Requests;

use App\Models\MasterMaterial;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpsertMaterialRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() === true;
    }

    public function rules(): array
    {
        $id = $this->route('id');

        return [
            'material_code' => ['required', 'string', 'max:10', Rule::unique('master_materials', 'material_code')->ignore($id)],
            'material_name' => ['required', 'string', 'max:100'],
            'density_profile' => ['required', 'string', Rule::in(MasterMaterial::DENSITY_PROFILE_OPTIONS)],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
