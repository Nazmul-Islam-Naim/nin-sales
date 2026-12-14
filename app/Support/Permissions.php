<?php

namespace App\Support;

use App\Models\Permission;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Permissions
{
    private const SENSITIVE = '/(\.view_cost|^invoice\.change_price|^stock\.adjust|^retailer\.credit_limit|\.void|^payment\.reverse|^salary\.|^account\.|^owner\.manage|^user\.manage|^role\.manage)/';

    /** Effective key set, memoised on the current request (a new request always re-reads, so changes apply at once). @return list<string> */
    public static function for(?User $user): array
    {
        if (! $user) {
            return [];
        }
        $bag = request()->attributes;
        $memo = $bag->get('permissions.memo', []);
        if (! isset($memo[$user->id])) {
            $q = DB::table('permissions')->distinct();
            if (! $user->is_super_admin) {
                $q->join('role_permission as rp', 'rp.permission_id', '=', 'permissions.id')
                    ->join('user_role as ur', 'ur.role_id', '=', 'rp.role_id')
                    ->join('roles as r', 'r.id', '=', 'ur.role_id')
                    ->where('ur.user_id', $user->id)->whereNull('r.deleted_at');
            }
            $memo[$user->id] = $q->pluck('permissions.key')->all();
            $bag->set('permissions.memo', $memo);
        }

        return $memo[$user->id];
    }

    public static function allows(?User $user, string $key): bool
    {
        return $user !== null && ($user->is_super_admin || in_array($key, self::for($user), true));
    }

    public static function flush(): void
    {
        request()->attributes->remove('permissions.memo');
    }

    public static function isSensitive(string $key): bool
    {
        return (bool) preg_match(self::SENSITIVE, $key);
    }

    /** @return Collection<string, Collection> module => list of {key, module, label_bn, label_en, sensitive} */
    public static function catalogue(): Collection
    {
        return Permission::orderBy('module')->orderBy('key')->get()
            ->map(fn ($p) => [
                'key' => $p->key, 'module' => $p->module, 'label_bn' => $p->label_bn, 'label_en' => $p->label_en,
                'sensitive' => self::isSensitive($p->key),
            ])->groupBy('module');
    }
}
