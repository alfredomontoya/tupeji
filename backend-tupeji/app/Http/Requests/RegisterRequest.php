<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'nombres' => ['required', 'string', 'max:255'],
            'grado' => ['nullable', 'string', 'max:50'],
            'ci' => ['required', 'string', 'max:50'],
            'fecha_nacimiento' => ['required', 'date_format:Y-m-d'],
            'direccion' => ['required', 'string', 'max:255'],
            'telefono' => ['required', 'string', 'max:30'],
            'device_id' => ['required', 'string', 'max:255'],
            'username' => ['nullable', 'string', 'max:100', 'alpha_num'],
            'password' => ['nullable', 'string', 'min:6', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'required' => 'El campo :attribute es obligatorio.',
            'date_format' => 'El campo :attribute debe tener el formato Y-m-d.',
            'alpha_num' => 'El campo :attribute solo puede contener letras y números.',
            'min' => 'El campo :attribute debe tener al menos :min caracteres.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'nombres' => 'nombres',
            'grado' => 'grado',
            'ci' => 'cédula de identidad',
            'fecha_nacimiento' => 'fecha de nacimiento',
            'direccion' => 'dirección',
            'telefono' => 'teléfono',
            'device_id' => 'identificador de dispositivo',
            'username' => 'usuario',
            'password' => 'contraseña',
        ];
    }
}
