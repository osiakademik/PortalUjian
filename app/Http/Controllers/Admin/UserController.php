<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', User::class);

        $users = User::query()
            ->orderByDesc('is_active')
            ->orderBy('role')
            ->orderBy('name')
            ->get();

        return view('admin.users.index', [
            'users' => $users,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', User::class);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'role' => ['required', Rule::in([User::ROLE_ADMIN, User::ROLE_PANITIA])],
            'password' => ['required', 'string', Password::min(10)->letters()->numbers(), 'max:255'],
        ], [
            'email.unique' => 'Email sudah terdaftar.',
            'role.in' => 'Role harus admin atau panitia.',
            'password.min' => 'Password minimal 10 karakter.',
        ]);

        $created = User::query()->create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'role' => $validated['role'],
            'is_active' => true,
            'must_change_password' => false,
            'password' => Hash::make($validated['password']),
        ]);

        AuditLogger::log('user_created', $created, [
            'email' => $created->email,
            'role' => $created->role,
        ]);

        $roleLabel = $validated['role'] === User::ROLE_PANITIA ? 'Panitia' : 'Admin';

        return back()->with('status', "Akun {$roleLabel} ({$validated['email']}) berhasil ditambahkan.");
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('update', $user);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'role' => ['required', Rule::in([User::ROLE_ADMIN, User::ROLE_PANITIA])],
        ], [
            'email.unique' => 'Email sudah terdaftar.',
            'role.in' => 'Role harus admin atau panitia.',
        ]);

        $actorId = Auth::guard('web')->id();
        if ($actorId === $user->id && $validated['role'] !== User::ROLE_ADMIN) {
            return back()->withErrors(['user' => 'Anda tidak dapat menurunkan role akun sendiri.']);
        }

        if ($user->isAdmin() && $validated['role'] !== User::ROLE_ADMIN && $this->activeAdminCountExcluding($user) === 0) {
            return back()->withErrors(['user' => 'Tidak dapat menurunkan role admin aktif terakhir.']);
        }

        $changes = [];
        foreach (['name', 'email', 'role'] as $field) {
            if ($user->{$field} !== $validated[$field]) {
                $changes[$field] = [
                    'old' => $user->{$field},
                    'new' => $validated[$field],
                ];
            }
        }

        $roleChanged = isset($changes['role']);
        $user->update($validated);

        if ($changes !== []) {
            AuditLogger::log($roleChanged ? 'user_role_changed' : 'user_updated', $user, [
                'changes' => $changes,
            ]);
        }

        return back()->with('status', "Data akun {$user->email} berhasil diperbarui.");
    }

    public function toggleActive(User $user): RedirectResponse
    {
        Gate::authorize('toggleActive', $user);

        if ($user->is_active && $user->isAdmin() && $this->activeAdminCountExcluding($user) === 0) {
            return back()->withErrors(['user' => 'Tidak dapat menonaktifkan admin aktif terakhir.']);
        }

        $old = (bool) $user->is_active;
        $new = ! $old;
        $user->update(['is_active' => $new]);

        AuditLogger::log($new ? 'user_activated' : 'user_deactivated', $user, [
            'changes' => [
                'is_active' => ['old' => $old, 'new' => $new],
            ],
        ]);

        $label = $new ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('status', "Akun {$user->email} berhasil {$label}.");
    }

    public function resetPassword(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('resetPassword', $user);

        $validated = $request->validate([
            'password' => ['nullable', 'string', Password::min(10)->letters()->numbers(), 'max:255'],
        ], [
            'password.min' => 'Password sementara minimal 10 karakter.',
        ]);

        $plainTemporary = ! empty($validated['password'])
            ? $validated['password']
            : Str::password(10, true, true, false, false).'a1';

        $user->update([
            'password' => Hash::make($plainTemporary),
            'must_change_password' => true,
        ]);

        AuditLogger::log('user_password_reset', $user, [
            'email' => $user->email,
            'must_change_password' => true,
        ]);

        return back()
            ->with('status', "Password sementara untuk {$user->email} berhasil direset. Pengguna wajib menggantinya saat login berikutnya.")
            ->with('temporary_password_notice', [
                'email' => $user->email,
                'password' => $plainTemporary,
            ]);
    }

    public function destroy(User $user): RedirectResponse
    {
        Gate::authorize('delete', $user);

        if (Auth::guard('web')->id() === $user->id) {
            return back()->withErrors(['user' => 'Anda tidak dapat menghapus akun sendiri yang sedang aktif.']);
        }

        if ($user->is_active && $user->isAdmin() && $this->activeAdminCountExcluding($user) === 0) {
            return back()->withErrors(['user' => 'Tidak dapat menghapus admin aktif terakhir.']);
        }

        $email = $user->email;
        $user->delete();

        AuditLogger::log('user_deleted', $user, [
            'email' => $email,
        ]);

        return back()->with('status', "Akun {$email} berhasil dihapus.");
    }

    private function activeAdminCountExcluding(User $excluded): int
    {
        return User::query()
            ->where('role', User::ROLE_ADMIN)
            ->where('is_active', true)
            ->where('id', '!=', $excluded->id)
            ->count();
    }
}
