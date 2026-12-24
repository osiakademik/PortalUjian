<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyExamSyncSignature
{
    public function handle(Request $request, Closure $next): Response
    {
        $expectedToken = (string) config('osia.sync.token', '');
        $expectedSecret = (string) config('osia.sync.secret', '');
        $tolerance = (int) config('osia.sync.timestamp_tolerance', 300);

        $providedToken = (string) $request->bearerToken();
        if ($expectedToken === '' || $providedToken === '' || ! hash_equals($expectedToken, $providedToken)) {
            return response()->json(['message' => 'Unauthorized.'], 401);
        }

        $timestamp = $request->header('X-Timestamp');
        if ($timestamp === null || ! ctype_digit((string) $timestamp)) {
            return response()->json(['message' => 'Invalid or expired timestamp.'], 403);
        }

        $ts = (int) $timestamp;
        if (abs(time() - $ts) > $tolerance) {
            return response()->json(['message' => 'Invalid or expired timestamp.'], 403);
        }

        $providedSignature = (string) $request->header('X-Signature', '');
        if ($expectedSecret === '' || $providedSignature === '') {
            return response()->json(['message' => 'Invalid signature.'], 403);
        }

        $rawBody = $request->getContent();
        $expectedSignature = hash_hmac('sha256', $timestamp.'.'.$rawBody, $expectedSecret);

        if (! hash_equals($expectedSignature, $providedSignature)) {
            return response()->json(['message' => 'Invalid signature.'], 403);
        }

        return $next($request);
    }
}
