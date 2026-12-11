<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureIngestSecret
{
    public function handle(Request $request, Closure $next): Response
    {
        $configured = (string) config('subscriptions.ingest_secret');
        $provided = (string) $request->bearerToken();

        if ($configured === '' || $provided === '' || strlen($configured) !== strlen($provided) || ! hash_equals($configured, $provided)) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        return $next($request);
    }
}
