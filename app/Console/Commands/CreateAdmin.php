<?php

namespace App\Console\Commands;

use App\Domain\Auth\Identifier;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class CreateAdmin extends Command
{
    protected $signature = 'app:create-admin {--force : Create even if a Super Admin already exists}';

    protected $description = 'Create a Super Admin user';

    public function handle(): int
    {
        if (User::where('is_super_admin', true)->exists() && ! $this->option('force')) {
            $this->error('A Super Admin already exists. Use --force to create another.');

            return self::FAILURE;
        }

        $name = $this->ask('Name');
        $identifier = Identifier::normalise((string) $this->ask('Email or phone'));
        $password = $this->secret('Password (min 8)');

        $isEmail = str_contains($identifier, '@');
        $v = Validator::make(
            ['name' => $name, 'login' => $identifier, 'password' => $password],
            [
                'name' => ['required', 'max:100'],
                'login' => $isEmail ? ['email', 'max:150', 'unique:users,email'] : ['regex:/^01\d{9}$/', 'unique:users,phone'],
                'password' => ['required', 'min:8'],
            ],
        );
        if ($v->fails()) {
            $this->error(implode(' ', $v->errors()->all()));

            return self::FAILURE;
        }

        $user = new User(['name' => $name, 'password' => $password, $isEmail ? 'email' : 'phone' => $identifier]);
        $user->is_super_admin = true;
        $user->save();
        $this->info("Super Admin created: {$identifier}");

        return self::SUCCESS;
    }
}
