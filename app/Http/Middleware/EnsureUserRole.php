<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = Auth::guard('web')->user();

        if (! $user) {
            return redirect()->route('admin.login');
        }

        if (! $user->is_active) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('admin.login')
                ->withErrors(['email' => 'Akun Anda telah dinonaktifkan. Hubungi Admin utama.']);
        }

        $idleMinutes = max(1, (int) config('session.admin_idle_minutes', 120));
        $lastActivity = $request->session()->get('admin_last_activity_at');
        if ($lastActivity !== null && (now()->timestamp - (int) $lastActivity) > ($idleMinutes * 60)) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('admin.login')
                ->withErrors(['email' => 'Sesi admin telah berakhir karena tidak aktif. Silakan login kembali.']);
        }
        $request->session()->put('admin_last_activity_at', now()->timestamp);

        if (! $user->hasRole(...$roles)) {
            abort(403, 'Anda tidak memiliki hak akses ke halaman ini.');
        }

        return $next($request);
    }
}
