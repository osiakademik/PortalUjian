<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('web')->user();

        if (
            $user
            && $user->must_change_password
            && ! $request->routeIs('admin.profile.*', 'admin.logout')
        ) {
            return redirect()->route('admin.profile.edit')
                ->withErrors(['password' => 'Anda wajib mengganti password sementara sebelum melanjutkan.']);
        }

        return $next($request);
    }
}
