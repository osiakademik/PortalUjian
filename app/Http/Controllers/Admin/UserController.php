<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(): View
    {
        $users = User::query()
            ->orderBy('role')
            ->orderBy('name')
            ->get();

        return view('admin.users.index', [
            'users' => $users,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'role' => ['required', Rule::in([User::ROLE_ADMIN, User::ROLE_PANITIA])],
            'password' => ['required', 'string', 'min:8', 'max:255'],
        ], [
            'email.unique' => 'Email sudah terdaftar.',
            'password.min' => 'Password minimal 8 karakter.',
        ]);

        User::query()->create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'role' => $validated['role'],
            'password' => Hash::make($validated['password']),
        ]);

        $roleLabel = $validated['role'] === User::ROLE_PANITIA ? 'Panitia' : 'Admin';

        return back()->with('status', "Akun {$roleLabel} ({$validated['email']}) berhasil ditambahkan.");
    }

    public function destroy(User $user): RedirectResponse
    {
        if (Auth::guard('web')->id() === $user->id) {
            return back()->withErrors(['user' => 'Anda tidak dapat menghapus akun sendiri yang sedang aktif.']);
        }

        $email = $user->email;
        $user->delete();

        return back()->with('status', "Akun {$email} berhasil dihapus.");
    }
}
