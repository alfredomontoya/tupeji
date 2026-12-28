@extends('admin.layout')

@section('title', 'Token del bot')

@section('content')
    @php
        $lastSeen = is_array($runtime) && !empty($runtime['last_seen_at']) ? \Carbon\Carbon::parse($runtime['last_seen_at']) : null;
        $online = $lastSeen !== null && $lastSeen->gt(now()->subSeconds(45));
        $logEnabled = $online && (($runtime['log_enabled'] ?? true) !== false);
    @endphp

    <div class="mb-6">
        <h1 class="text-2xl font-semibold">Token del bot de Telegram</h1>
        <p class="text-sm text-slate-600">El token se guarda <b>cifrado en la base de datos</b> y se entrega únicamente al bot mediante <code>GET /api/bot/config/token</code> con <code>X-Bot-Secret</code>. Al cambiarlo, el bot en modo polling lo adopta automáticamente en menos de 15 segundos sin reiniciar el proceso.</p>
    </div>

    <div class="mb-6 grid grid-cols-1 gap-4 rounded-lg bg-white p-5 shadow sm:grid-cols-3">
        <div>
            <p class="text-xs font-medium uppercase text-slate-500">Estado del bot</p>
            @if ($online)
                <p class="mt-1 text-sm font-semibold text-emerald-700">● En línea</p>
                <p class="text-xs text-slate-500">Visto hace {{ $lastSeen->diffForHumans(now(), ['short' => true]) }}</p>
            @elseif ($lastSeen)
                <p class="mt-1 text-sm font-semibold text-amber-700">○ Sin señal</p>
                <p class="text-xs text-slate-500">Último registro: {{ $lastSeen->format('d/m/y H:i:s') }}</p>
            @else
                <p class="mt-1 text-sm font-semibold text-slate-500">Sin registrar</p>
                <p class="text-xs text-slate-500">Esperando el primer reporte del bot</p>
            @endif
        </div>
        <div>
            <p class="text-xs font-medium uppercase text-slate-500">Usuario de Telegram</p>
            <p class="mt-1 text-sm font-semibold">{{ ($runtime['username'] ?? $botUsername) ? '@' . ltrim((string) ($runtime['username'] ?? $botUsername), '@') : 'No verificado' }}</p>
            <p class="text-xs text-slate-500">Origen del token: {{ $runtime['token_source'] ?? ($configured ? 'database' : 'env') }}</p>
        </div>
        <div>
            <p class="text-xs font-medium uppercase text-slate-500">Token en BD</p>
            @if ($configured)
                <p class="mt-1 text-sm font-semibold">{{ $masked }}</p>
                <p class="text-xs text-slate-500">Actualizado: {{ $updatedAt?->format('d/m/y H:i:s') }}</p>
            @else
                <p class="mt-1 text-sm font-semibold text-amber-700">No configurado</p>
                <p class="text-xs text-slate-500">El bot usa <code>BOT_TOKEN</code> de .env o cache local</p>
            @endif
        </div>
    </div>

    <div class="mb-6 rounded-lg border px-4 py-3 text-sm shadow {{ $logEnabled ? 'border-emerald-300 bg-emerald-50 text-emerald-900' : 'border-amber-300 bg-amber-100 text-amber-900' }}">
        @if ($logEnabled)
            <strong>● Bitácora activa</strong> · El bot está conectado y registra las consultas públicas de deuda en el backend.
        @else
            <strong>○ Bitácora inactiva</strong> · Sin conexión reciente del bot: las consultas públicas de deuda siguen funcionando en RUAT, pero no se registran en el servidor.
        @endif
        <span class="ml-2 text-xs">Modo público: <code>offline_first</code></span>
    </div>

    <div class="max-w-2xl rounded-lg bg-white p-6 shadow">
        <h2 class="mb-4 text-lg font-semibold">Actualizar BOT_TOKEN</h2>
        <form method="POST" action="{{ route('web.bot.store') }}" class="space-y-4">
            @csrf
            <div>
                <label for="bot_token" class="mb-1 block text-sm font-medium">Token de @BotFather</label>
                <input id="bot_token" name="bot_token" type="password" required autocomplete="off" placeholder="123456789:AAF..." value="{{ old('bot_token') }}" class="w-full rounded border border-slate-300 px-3 py-2 text-sm font-mono">
                <label class="mt-2 flex items-center gap-2 text-xs text-slate-600">
                    <input type="checkbox" onchange="document.getElementById('bot_token').type = this.checked ? 'text' : 'password'">
                    Mostrar token
                </label>
                <p class="mt-2 text-xs text-slate-500">Se valida con <code>getMe</code> de Telegram antes de guardarse. Nunca se muestra completo ni se versiona en git.</p>
            </div>
            <button type="submit" class="rounded bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">Guardar token cifrado</button>
        </form>

        @if ($configured)
            <form method="POST" action="{{ route('web.bot.destroy') }}" class="mt-4 border-t border-slate-200 pt-4" onsubmit="return confirm('¿Eliminar el token de la base de datos? El bot volverá a usar BOT_TOKEN de .env.');">
                @csrf
                @method('DELETE')
                <button type="submit" class="text-xs text-red-700 underline">Eliminar token de BD y usar .env</button>
            </form>
        @endif
    </div>
@endsection
