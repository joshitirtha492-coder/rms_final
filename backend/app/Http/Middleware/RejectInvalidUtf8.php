<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rejects request text that is not valid UTF-8 (e.g. pasted from a badly encoded file or sent by a broken client)
 * with a clear 422, instead of letting it reach the database and fail with a server error.
 */
class RejectInvalidUtf8
{
    public function handle(Request $request, Closure $next): Response
    {
        $bad = false;
        $input = array_merge($request->query->all(), $request->request->all(), $request->isJson() ? (array) $request->json()->all() : []);
        array_walk_recursive($input, function ($v) use (&$bad) {
            if (is_string($v) && ! mb_check_encoding($v, 'UTF-8')) {
                $bad = true;
            }
        });
        if ($bad) {
            return response()->json(['success' => false, 'message' => 'Some text has characters that cannot be saved. Please retype it and try again.', 'errors' => (object) []], 422);
        }

        return $next($request);
    }
}
