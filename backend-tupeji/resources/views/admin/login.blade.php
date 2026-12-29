<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Acceso administrador — Tupeji</title>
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
<body class="login-body">
    <div class="login-card">
        <div class="login-theme-toggle">@include('admin.partials.theme-switch')</div>
        <div class="login-brand"><img src="{{ asset('favicon_io/android-chrome-192x192.png') }}?v={{ $faviconVersion }}" alt="Tupeji" class="brand-icon" width="64" height="64"></div>
        <h1 class="mb-1 text-xl font-semibold">Panel de administración</h1>
        <p class="mb-6 text-sm text-slate-600">Acceso restringido a usuarios con rol admin.</p>

        @if ($errors->any())
            <div class="alert alert-error" role="alert">
                @foreach ($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        <form method="POST" action="{{ route('web.login.store') }}" class="space-y-4">
            @csrf
            <div>
                <label for="username" class="field-label">Usuario</label>
                <input id="username" name="username" type="text" value="{{ old('username') }}" required autofocus>
            </div>
            <div>
                <label for="password" class="field-label">Contraseña</label>
                <input id="password" name="password" type="password" required>
            </div>
            <button type="submit" class="btn btn-primary btn-block">Ingresar</button>
        </form>
    </div>
    <script src="{{ asset('js/admin.js') }}?v={{ filemtime(public_path('js/admin.js')) ?: 1 }}" defer></script>
</body>
</html>
