<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        User::query()->updateOrCreate(
            ['email' => 'admin@osia.id'],
            [
                'name' => 'Admin Panitia OSIA',
                'role' => User::ROLE_ADMIN,
                'password' => Hash::make('AdminOsia2027!'),
            ],
        );

        User::query()->updateOrCreate(
            ['email' => 'panitia@osia.id'],
            [
                'name' => 'Panitia Pengawas OSIA',
                'role' => User::ROLE_PANITIA,
                'password' => Hash::make('PanitiaOsia2027!'),
            ],
        );
    }
}
