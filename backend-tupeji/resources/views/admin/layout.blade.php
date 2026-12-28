<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Administración') - Tupeji</title>
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}?v={{ filemtime(public_path('css/admin.css')) ?: 1 }}">
</head>
<body class="min-h-screen bg-slate-100 text-slate-900">
    <nav class="bg-slate-900 text-white">
        <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-4 px-4 py-3">
            <div class="flex items-center gap-6">
                <span class="font-semibold">Tupeji · Panel Admin</span>
                <div class="flex flex-wrap gap-3 text-sm">
                    <a href="{{ route('web.usuarios.index') }}" class="hover:text-slate-300 @if(request()->routeIs('web.usuarios.*')) underline @endif">Usuarios y roles</a>
                    <a href="{{ route('web.aplicaciones.index') }}" class="hover:text-slate-300 @if(request()->routeIs('web.aplicaciones.*')) underline @endif">Aplicaciones</a>
                    <a href="{{ route('web.vehiculos.index') }}" class="hover:text-slate-300 @if(request()->routeIs('web.vehiculos.*')) underline @endif">Vehículos</a>
                    <a href="{{ route('web.deudas.index') }}" class="hover:text-slate-300 @if(request()->routeIs('web.deudas.*')) underline @endif">Deudas</a>
                    <a href="{{ route('web.bitacora.index') }}" class="hover:text-slate-300 @if(request()->routeIs('web.bitacora.*')) underline @endif">Bitácora</a>
                    <a href="{{ route('web.bot.index') }}" class="hover:text-slate-300 @if(request()->routeIs('web.bot.*')) underline @endif">Token del bot</a>
                </div>
            </div>
            <form method="POST" action="{{ route('web.logout') }}">
                @csrf
                <button type="submit" class="rounded bg-slate-700 px-3 py-1 text-sm hover:bg-slate-600">Salir ({{ auth()->user()?->username }})</button>
            </form>
        </div>
    </nav>

    <main class="mx-auto max-w-7xl px-4 py-6">
        @if (session('status'))
            <div class="mb-4 rounded border border-emerald-300 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">{{ session('status') }}</div>
        @endif

        @if ($errors->any())
            <div class="mb-4 rounded border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800">
                <ul class="list-disc pl-5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @yield('content')
    </main>
</body>
</html>
