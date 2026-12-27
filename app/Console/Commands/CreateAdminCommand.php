<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class CreateAdminCommand extends Command
{
    protected $signature = 'admin:create
        {--name= : Nama lengkap admin}
        {--email= : Alamat email admin}
        {--password= : Password admin (min. 10 karakter, huruf & angka)}';

    protected $description = 'Membuat akun admin pertama secara aman (interaktif) untuk production/staging';

    public function handle(): int
    {
        $name = $this->option('name') ?: $this->ask('Nama lengkap admin');
        $email = $this->option('email') ?: $this->ask('Email admin');
        $password = $this->option('password');

        if (! $password) {
            $password = $this->secret('Password (min. 10 karakter, mengandung huruf dan angka)');
            $confirmation = $this->secret('Konfirmasi Password');

            if ($password !== $confirmation) {
                $this->error('Konfirmasi password tidak cocok.');

                return self::FAILURE;
            }
        }

        $validator = Validator::make([
            'name' => $name,
            'email' => $email,
            'password' => $password,
        ], [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', Password::min(10)->letters()->numbers()],
        ], [
            'name.required' => 'Nama wajib diisi.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email sudah terdaftar.',
            'password.required' => 'Password wajib diisi.',
            'password.min' => 'Password minimal 10 karakter.',
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = User::query()->create([
            'name' => $name,
            'email' => $email,
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
            'must_change_password' => false,
            'password' => Hash::make($password),
        ]);

        $this->info("Akun Admin berhasil dibuat: {$user->name} ({$user->email}).");

        return self::SUCCESS;
    }
}
