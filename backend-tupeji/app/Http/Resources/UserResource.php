<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class UserResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $this->resource;

        return [
            'id' => $user->id,
            'nombres' => $user->nombres,
            'grado' => $user->grado,
            'ci' => $user->ci,
            'fecha_nacimiento' => $user->fecha_nacimiento?->toDateString(),
            'direccion' => $user->direccion,
            'telefono' => $user->telefono,
            'username' => $user->username,
            'estado' => $user->estado,
            'rol' => $user->rol,
            'roles' => $user->roleSlugs(),
            'is_admin' => $user->isAdmin(),
            'device_id' => $user->device_id,
            'motivo_rechazo' => $user->motivo_rechazo,
            'created_at' => $user->created_at?->toISOString(),
            'approved_at' => $user->approved_at?->toISOString(),
        ];
    }
}
