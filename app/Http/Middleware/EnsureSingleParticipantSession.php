<?php

namespace App\Http\Middleware;

use App\Models\Participant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class EnsureSingleParticipantSession
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Participant|null $participant */
        $participant = Auth::guard('participant')->user();

        if (! $participant) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Unauthenticated.'], 401);
            }

            return redirect()->route('participant.login');
        }

        $currentToken = (string) $request->session()->get('participant_session_token', '');
        $activeToken = (string) Cache::remember(
            "participant_session_lock:{$participant->id}",
            now()->addMinutes((int) config('session.lifetime', 120)),
            fn () => (string) (Participant::query()->whereKey($participant->id)->value('active_session_id') ?? ''),
        );

        if ($activeToken === '' || $currentToken === '' || ! hash_equals($activeToken, $currentToken)) {
            Auth::guard('participant')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Sesi Anda telah direset oleh panitia atau aktif di perangkat lain. Silakan login kembali.',
                ], 401);
            }

            return redirect()->route('participant.login')->withErrors([
                'username' => 'Sesi Anda telah direset oleh panitia atau aktif di perangkat lain. Silakan login kembali.',
            ]);
        }

        Cache::put("participant_online:{$participant->id}", time(), 120);

        return $next($request);
    }
}
