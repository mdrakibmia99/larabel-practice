<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class SuperAdminSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $password = config('admin.password');

        if (! is_string($password) || strlen($password) < 12) {
            throw new RuntimeException('SUPER_ADMIN_PASSWORD must contain at least 12 characters.');
        }

        User::query()->updateOrCreate(
            ['email' => config('admin.email')],
            [
                'name' => config('admin.name'),
                'password' => $password,
                'role' => UserRole::SUPER_ADMIN,
            ],
        );
    }
}
