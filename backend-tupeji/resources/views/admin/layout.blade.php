<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Administración') - {{ config('app.name', 'Tupeji') }}</title>
    @php($faviconVersion = filemtime(public_path('favicon_io/favicon.ico')) ?: 1)
    <link rel="icon" href="{{ asset('favicon_io/favicon.ico') }}?v={{ $faviconVersion }}" sizes="any">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('favicon_io/favicon-16x16.png') }}?v={{ $faviconVersion }}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon_io/favicon-32x32.png') }}?v={{ $faviconVersion }}">
    <link rel="icon" type="image/png" sizes="192x192" href="{{ asset('favicon_io/android-chrome-192x192.png') }}?v={{ $faviconVersion }}">
    <link rel="icon" type="image/png" sizes="512x512" href="{{ asset('favicon_io/android-chrome-512x512.png') }}?v={{ $faviconVersion }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('favicon_io/apple-touch-icon.png') }}?v={{ $faviconVersion }}">
    <link rel="manifest" href="{{ asset('favicon_io/site.webmanifest') }}?v={{ $faviconVersion }}">
    <meta name="theme-color" content="#20283b">
    @include('admin.partials.theme-init')
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}?v={{ filemtime(public_path('css/admin.css')) ?: 1 }}">
</head>
<body class="min-h-screen bg-slate-100 text-slate-900"
      data-search-delay="{{ config('tupeji.search_debounce_ms', 350) }}"
      data-search-min-interval="{{ config('tupeji.search_min_interval_ms', 400) }}">
    <nav class="admin-nav" aria-label="Navegación principal">
        <div class="nav-inner">
            <div class="nav-brand">
                <img src="{{ asset('favicon_io/android-chrome-192x192.png') }}?v={{ $faviconVersion }}" alt="Tupeji" class="brand-icon" width="34" height="34">
                <span class="brand-title">Tupeji <span class="brand-sub">Panel Admin</span></span>
            </div>

            <div id="nav-menu" class="nav-menu">
                <div class="nav-links">
                    <a href="{{ route('web.usuarios.index') }}" class="nav-link @if(request()->routeIs('web.usuarios.*')) is-active @endif">Usuarios y roles</a>
                    <a href="{{ route('web.aplicaciones.index') }}" class="nav-link @if(request()->routeIs('web.aplicaciones.*')) is-active @endif">Aplicaciones</a>
                    <a href="{{ route('web.vehiculos.index') }}" class="nav-link @if(request()->routeIs('web.vehiculos.*')) is-active @endif">Vehículos</a>
                    <a href="{{ route('web.deudas.index') }}" class="nav-link @if(request()->routeIs('web.deudas.*')) is-active @endif">Deudas</a>
                    <a href="{{ route('web.bitacora.index') }}" class="nav-link @if(request()->routeIs('web.bitacora.*')) is-active @endif">Bitácora</a>
                    <a href="{{ route('web.bot.index') }}" class="nav-link @if(request()->routeIs('web.bot.*')) is-active @endif">Token del bot</a>
                </div>
                <form method="POST" action="{{ route('web.logout') }}" class="nav-logout">
                    @csrf
                    <button type="submit" class="btn-logout">Salir ({{ auth()->user()?->username }})</button>
                </form>
            </div>

            <div class="nav-actions">
                @include('admin.partials.theme-switch')
                <button type="button" class="nav-toggle" aria-label="Abrir menú" aria-expanded="false" aria-controls="nav-menu">
                    <span></span><span></span><span></span>
                </button>
            </div>
        </div>
    </nav>

    <main class="admin-main">
        @if (session('status'))
            <div class="alert alert-success" role="status">{{ session('status') }}</div>
        @endif

        @if ($errors->any())
            <div class="alert alert-error" role="alert">
                <ul class="list-disc pl-5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @yield('content')
    </main>

    <script src="{{ asset('js/admin.js') }}?v={{ filemtime(public_path('js/admin.js')) ?: 1 }}" defer></script>
</body>
</html>
