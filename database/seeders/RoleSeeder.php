<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

/** Admin always gets every key (so new keys reach it on each release). Other defaults are created once, then owned by the owner. */
class RoleSeeder extends Seeder
{
    public function run(): void
    {
        $all = Permission::pluck('id', 'key');
        $defaults = require __DIR__.'/role_defaults.php';

        $admin = Role::firstOrCreate(['name' => Role::ADMIN], ['is_system' => true]);
        $first = $admin->wasRecentlyCreated;
        $admin->permissions()->sync($all->values());
        if (! $first) {
            return;
        }

        foreach (array_diff_key($defaults, [Role::ADMIN => 1]) as $name => $patterns) {
            Role::create(['name' => $name, 'is_system' => true])->permissions()->sync($this->expand($patterns, $all->keys()->all()));
        }
    }

    /** @return list<int> permission ids */
    private function expand(array $patterns, array $keys): array
    {
        $ids = Permission::pluck('id', 'key');
        $set = [];
        foreach ($patterns as $p) {
            $remove = str_starts_with($p, '!');
            $p = ltrim($p, '!');
            foreach ($keys as $k) {
                if (fnmatch($p, $k)) {
                    $remove ? $set = array_diff($set, [$k]) : $set[] = $k;
                }
            }
        }

        return array_values($ids->only(array_unique($set))->all());
    }
}
