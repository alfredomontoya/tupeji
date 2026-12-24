<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RuatSearchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'identificador' => ['required', 'string', 'max:30'],
            'tipo' => ['nullable', 'string', 'max:10'],
            'raw' => ['nullable', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'identificador' => 'identificador',
            'tipo' => 'tipo de búsqueda',
        ];
    }
}
