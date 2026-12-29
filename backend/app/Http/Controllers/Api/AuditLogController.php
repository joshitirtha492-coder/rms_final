<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $logs = AuditLog::query()->with('user:id,name,email,staff_code')
            ->when($q !== '', fn ($w) => $w->where('description', 'like', "%{$q}%"))
            ->when($request->query('action'), fn ($w, $a) => $w->where('action', $a))
            ->when($request->query('user_id'), fn ($w, $u) => $w->where('user_id', (int) $u))
            ->latest('id')->paginate($this->perPage());

        return $this->paginated($logs);
    }
}
