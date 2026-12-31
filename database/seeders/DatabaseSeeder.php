<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /** Local development only: creates the first Super Admin from ADMIN_* in .env. Production uses app:create-admin. */
    public function run(): void
    {
        $this->call([PermissionSeeder::class, RoleSeeder::class, ExpenseCategorySeeder::class]);

        $email = env('ADMIN_EMAIL');
        $password = env('ADMIN_PASSWORD');
        if (! $email || ! $password) {
            return;
        }

        $user = User::firstOrNew(['email' => mb_strtolower($email)]);
        if (! $user->exists) {
            $user->fill(['name' => env('ADMIN_NAME', 'Admin'), 'password' => $password]);
            $user->is_super_admin = true;
            $user->save();
        }
    }
}
