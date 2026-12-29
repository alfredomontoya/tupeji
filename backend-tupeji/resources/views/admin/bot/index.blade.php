@extends('admin.layout')

@section('title', 'Token del bot')

@section('content')
    @php
        $lastSeen = is_array($runtime) && !empty($runtime['last_seen_at']) ? \Carbon\Carbon::parse($runtime['last_seen_at']) : null;
        $online = $lastSeen !== null && $lastSeen->gt(now()->subSeconds(45));
        $logEnabled = $online && (($runtime['log_enabled'] ?? true) !== false);
    @endphp

    <div class="page-header">
        <div>
            <h1 class="page-title">Token del bot de Telegram</h1>
            <p class="page-subtitle">El token se guarda <b>cifrado en la base de datos</b> y se entrega únicamente al bot mediante <code>GET /api/bot/config/token</code> con <code>X-Bot-Secret</code>. Al cambiarlo, el bot en modo polling lo adopta automáticamente en menos de 15 segundos sin reiniciar el proceso.</p>
        </div>
    </div>

    <div class="card stat-grid stat-grid-3 mb-6">
        <div>
            <p class="stat-label">Estado del bot</p>
            @if ($online)
                <p class="status-online">● En línea</p>
                <p class="text-xs text-slate-500">Visto hace {{ $lastSeen->diffForHumans(now(), ['short' => true]) }}</p>
            @elseif ($lastSeen)
                <p class="status-warning">○ Sin señal</p>
                <p class="text-xs text-slate-500">Último registro: {{ $lastSeen->format('d/m/y H:i:s') }}</p>
            @else
                <p class="mt-1 text-sm font-semibold text-slate-500">Sin registrar</p>
                <p class="text-xs text-slate-500">Esperando el primer reporte del bot</p>
            @endif
        </div>
        <div>
            <p class="stat-label">Usuario de Telegram</p>
            <p class="mt-1 text-sm font-semibold">{{ ($runtime['username'] ?? $botUsername) ? '@' . ltrim((string) ($runtime['username'] ?? $botUsername), '@') : 'No verificado' }}</p>
            <p class="text-xs text-slate-500">Origen del token: {{ $runtime['token_source'] ?? ($configured ? 'database' : 'env') }}</p>
        </div>
        <div>
            <p class="stat-label">Token en BD</p>
            @if ($configured)
                <p class="mt-1 text-sm font-semibold">{{ $masked }}</p>
                <p class="text-xs text-slate-500">Actualizado: {{ $updatedAt?->format('d/m/y H:i:s') }}</p>
            @else
                <p class="status-warning">No configurado</p>
                <p class="text-xs text-slate-500">El bot usa <code>BOT_TOKEN</code> de .env o cache local</p>
            @endif
        </div>
    </div>

    <div class="alert {{ $logEnabled ? 'alert-success' : 'alert-warning' }}">
        @if ($logEnabled)
            <strong>● Bitácora activa</strong> · El bot está conectado y registra las consultas públicas de deuda en el backend.
        @else
            <strong>○ Bitácora inactiva</strong> · Sin conexión reciente del bot: las consultas públicas de deuda siguen funcionando en RUAT, pero no se registran en el servidor.
        @endif
        <span class="ml-2 text-xs">Modo público: <code>offline_first</code></span>
    </div>

    <div class="card form-card">
        <h2 class="mb-4 text-lg font-semibold">Actualizar BOT_TOKEN</h2>
        <form method="POST" action="{{ route('web.bot.store') }}" class="space-y-4">
            @csrf
            <div class="field">
                <label for="bot_token" class="field-label">Token de @BotFather</label>
                <input id="bot_token" name="bot_token" type="password" required autocomplete="off" placeholder="123456789:AAF..." value="{{ old('bot_token') }}" class="font-mono">
                <label class="checkbox-label">
                    <input type="checkbox" onchange="document.getElementById('bot_token').type = this.checked ? 'text' : 'password'">
                    Mostrar token
                </label>
                <p class="mt-2 text-xs text-slate-500">Se valida con <code>getMe</code> de Telegram antes de guardarse. Nunca se muestra completo ni se versiona en git.</p>
            </div>
            <button type="submit" class="btn btn-primary">Guardar token cifrado</button>
        </form>

        @if ($configured)
            <form method="POST" action="{{ route('web.bot.destroy') }}" class="mt-4 divider-top pt-4" onsubmit="return confirm('¿Eliminar el token de la base de datos? El bot volverá a usar BOT_TOKEN de .env.');">
                @csrf
                @method('DELETE')
                <button type="submit" class="link-danger">Eliminar token de BD y usar .env</button>
            </form>
        @endif
    </div>
@endsection
