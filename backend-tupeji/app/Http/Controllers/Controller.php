<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

abstract class Controller
{
    /** Tamaños de página permitidos (por defecto siempre se incluye el configurado). */
    protected function perPageOptions(): array
    {
        $default = (int) config('tupeji.pagination_per_page', 10);
        $options = config('tupeji.pagination_per_page_options', [10, 20, 50, 100]);
        $options = is_array($options) ? $options : [10, 20, 50, 100];

        $sizes = array_values(array_unique(array_merge([$default], array_map('intval', $options))));
        sort($sizes);

        return $sizes;
    }

    /** Resuelve el tamaño de página desde la petición o la configuración. */
    protected function resolvePerPage(Request $request): int
    {
        $default = (int) config('tupeji.pagination_per_page', 10);
        $perPage = (int) $request->query('per_page', $default);

        return in_array($perPage, $this->perPageOptions(), true) ? $perPage : $default;
    }
}
