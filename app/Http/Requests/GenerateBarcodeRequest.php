<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class GenerateBarcodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null
            && ($this->user()->isAdmin() || ($this->user()->isScanner() && $this->user()->is_validator));
    }

    public function rules(): array
    {
        return [
            'print_count' => ['sometimes', 'required', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'print_count.required' => 'Jumlah label dicetak wajib diisi.',
            'print_count.integer' => 'Jumlah label dicetak harus berupa angka bulat.',
            'print_count.min' => 'Jumlah label dicetak minimal 1.',
        ];
    }
}
