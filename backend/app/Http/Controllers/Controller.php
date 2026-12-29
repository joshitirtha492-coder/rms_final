<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

/** Every API response uses one envelope: { success, message, data, meta? }. */
abstract class Controller
{
    protected function ok(mixed $data = null, string $message = 'OK', int $status = 200, ?array $meta = null): JsonResponse
    {
        $body = ['success' => true, 'message' => $message, 'data' => $data];
        if ($meta !== null) {
            $body['meta'] = $meta;
        }

        return response()->json($body, $status);
    }

    protected function created(mixed $data = null, string $message = 'Created'): JsonResponse
    {
        return $this->ok($data, $message, 201);
    }

    protected function fail(string $message, int $status = 422, array $errors = []): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $message, 'errors' => (object) $errors], $status);
    }

    /** Paginator → { data: items, meta: {...} } */
    protected function paginated($paginator, callable $map = null, string $message = 'OK'): JsonResponse
    {
        $items = collect($paginator->items());
        if ($map) {
            $items = $items->map($map);
        }

        return $this->ok($items->values(), $message, 200, [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ]);
    }

    protected function perPage(): int
    {
        return max(5, min(100, (int) request('per_page', 15)));
    }
}
