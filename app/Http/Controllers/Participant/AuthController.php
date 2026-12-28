<?php

namespace App\Http\Controllers\Participant;

use App\Http\Controllers\Controller;
use App\Models\Participant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function home(): RedirectResponse
    {
        return Auth::guard('participant')->check()
            ? redirect()->route('participant.dashboard')
            : redirect()->route('participant.login');
    }

    public function showLogin(): View|RedirectResponse
    {
        if (Auth::guard('participant')->check()) {
            return redirect()->route('participant.dashboard');
        }

        return view('participant.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'username' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string', 'max:255'],
        ], [
            'username.required' => 'Username wajib diisi.',
            'password.required' => 'Password wajib diisi.',
        ]);

        $username = trim($credentials['username']);

        /** @var Participant|null $participant */
        $participant = Participant::query()
            ->where('username', $username)
            ->first();

        if (! $participant || ! Hash::check($credentials['password'], $participant->password_hash)) {
            return back()
                ->withInput($request->only('username'))
                ->withErrors([
                    'username' => 'Username atau password tidak sesuai.',
                ]);
        }

        if ($participant->hasActiveSessionLock((string) $request->session()->get('participant_session_token', ''))) {
            return back()
                ->withInput($request->only('username'))
                ->withErrors([
                    'username' => 'Akun Anda sedang aktif di perangkat lain. Hubungi panitia untuk reset sesi jika perangkat bermasalah.',
                ]);
        }

        Auth::guard('participant')->login($participant);
        $request->session()->regenerate();

        $sessionToken = Str::random(64);
        $request->session()->put('participant_session_token', $sessionToken);

        $lifetimeMinutes = (int) config('session.lifetime', 120);
        $participant->update([
            'active_session_id' => $sessionToken,
            'session_expires_at' => now()->addMinutes($lifetimeMinutes),
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
            'last_login_user_agent' => mb_substr((string) $request->userAgent(), 0, 255),
        ]);

        Cache::put("participant_session_lock:{$participant->id}", $sessionToken, now()->addMinutes($lifetimeMinutes));
        Cache::put("participant_online:{$participant->id}", time(), 120);

        return redirect()->intended(route('participant.dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        /** @var Participant|null $participant */
        $participant = Auth::guard('participant')->user();

        if ($participant) {
            $participant->update([
                'active_session_id' => null,
                'session_expires_at' => null,
            ]);
            Cache::forget("participant_session_lock:{$participant->id}");
            Cache::forget("participant_online:{$participant->id}");
        }

        Auth::guard('participant')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('participant.login')
            ->with('status', 'Anda telah keluar dari Portal Ujian OSIA.');
    }
}
