<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(): View|RedirectResponse
    {
        if (Auth::guard('web')->check()) {
            return Auth::guard('web')->user()->isPanitia()
                ? redirect()->route('admin.monitoring')
                : redirect()->route('admin.dashboard');
        }

        return view('admin.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ], [
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'password.required' => 'Password wajib diisi.',
        ]);

        if (! Auth::guard('web')->attempt($credentials, $request->boolean('remember'))) {
            AuditLogger::log('login_failed', null, [
                'email' => $credentials['email'],
                'reason' => 'invalid_credentials',
            ]);

            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => 'Email atau password tidak sesuai.']);
        }

        $user = Auth::guard('web')->user();

        if (! $user || ! $user->is_active) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            AuditLogger::log('login_failed', $user, [
                'email' => $credentials['email'],
                'reason' => 'inactive_account',
            ], $user);

            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => 'Email atau password tidak sesuai.']);
        }

        $request->session()->regenerate();
        $request->session()->put('admin_last_activity_at', now()->timestamp);

        $user->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->saveQuietly();

        AuditLogger::log('login_success', $user, [
            'email' => $user->email,
            'role' => $user->role,
        ], $user);

        if ($user->must_change_password) {
            return redirect()->route('admin.profile.edit')
                ->withErrors(['password' => 'Anda wajib mengganti password sementara sebelum melanjutkan.']);
        }

        $defaultRoute = $user->isPanitia()
            ? route('admin.monitoring')
            : route('admin.dashboard');

        return redirect()->intended($defaultRoute);
    }

    public function logout(Request $request): RedirectResponse
    {
        $user = Auth::guard('web')->user();
        AuditLogger::log('logout', $user, ['email' => $user?->email], $user);

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login')
            ->with('status', 'Anda telah keluar dari Panel Admin.');
    }
}
