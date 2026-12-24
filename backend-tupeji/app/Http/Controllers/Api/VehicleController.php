<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\VehicleSearchRequest;
use App\Http\Resources\VehicleResource;
use App\Services\VehicleSearchService;
use Illuminate\Http\JsonResponse;

class VehicleController extends Controller
{
    public function __construct(private readonly VehicleSearchService $searchService) {}

    public function buscar(VehicleSearchRequest $request): JsonResponse
    {
        $query = (string) $request->input('query', '');
        $perPage = $request->filled('per_page') ? (int) $request->integer('per_page') : null;
        $page = $request->filled('page') ? (int) $request->integer('page') : 1;

        $result = $this->searchService->search($query, $perPage !== null ? $page : null, $perPage);

        $payload = [
            'status' => 'ok',
            'query' => $query,
            'total' => $result['total'],
            'data' => VehicleResource::collection($result['vehicles']),
        ];

        if ($result['meta'] !== null) {
            $payload['meta'] = $result['meta'];
        }

        return response()->json($payload);
    }
}
