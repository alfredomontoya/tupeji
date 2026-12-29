<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\BotSourceSnapshot;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class WebDeudaController extends Controller
{
    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $perPage = $this->resolvePerPage($request);

        $query = BotSourceSnapshot::query()
            ->with(['user:id,username'])
            ->where('source', 'deuda')
            ->select(['id', 'user_id', 'telegram_user_id', 'identificador', 'result', 'payload', 'fetched_at', 'created_at'])
            ->when($q !== '', function (Builder $builder) use ($q): void {
                $like = '%'.addcslashes(mb_strtoupper($q), '%_\\').'%';
                $builder->where(function (Builder $inner) use ($q, $like): void {
                    $inner->where('identificador', 'like', $like);
                    if (ctype_digit($q)) {
                        $inner->orWhere('telegram_user_id', (int) $q)
                            ->orWhere('id', (int) $q);
                    }
                });
            })
            ->latest('fetched_at')
            ->latest('id');

        $snapshots = $query->paginate($perPage)->withQueryString();
        $total = $q === ''
            ? $snapshots->total()
            : (clone $query)->toBase()->reorder()->count();

        $data = [
            'snapshots' => $snapshots,
            'q' => $q,
            'perPage' => $perPage,
            'perPageOptions' => $this->perPageOptions(),
            'total' => $total,
        ];

        if ($request->ajax()) {
            return view('admin.partials.lists.deudas', $data);
        }

        return view('admin.deudas.index', $data);
    }

    public function show(BotSourceSnapshot $deuda): View
    {
        abort_unless($deuda->source === 'deuda', 404);
        $deuda->loadMissing('user:id,username');

        $payload = is_array($deuda->payload)
            ? $deuda->payload
            : (json_decode((string) $deuda->payload, true) ?: []);
        $vehiculo = is_array($payload['vehiculo'] ?? null) ? $payload['vehiculo'] : [];
        $deudas = is_array($payload['deudas'] ?? null) ? $payload['deudas'] : [];

        return view('admin.deudas.show', [
            'snapshot' => $deuda,
            'payload' => $payload,
            'vehiculo' => $vehiculo,
            'deudas' => $deudas,
        ]);
    }
}
