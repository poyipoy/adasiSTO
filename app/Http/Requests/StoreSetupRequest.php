<?php

namespace App\Http\Requests;

use App\Models\Location;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSetupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isOperator() === true;
    }

    public function rules(): array
    {
        return [
            'plant_id' => ['required', 'integer', Rule::exists('plants', 'id')->where('is_active', true)],
            'location_id' => ['required', 'integer', 'exists:locations,id'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if (! $this->filled(['plant_id', 'location_id']) || ! $this->user()) {
                return;
            }

            $locationBelongsToPlant = Location::query()
                ->where('id', $this->integer('location_id'))
                ->where('plant_id', $this->integer('plant_id'))
                ->where('category', $this->user()->stoCategory())
                ->where('is_active', true)
                ->exists();

            if (! $locationBelongsToPlant) {
                $validator->errors()->add('location_id', 'Location tidak valid untuk plant atau kategori yang dipilih.');
            }
        });
    }
}
