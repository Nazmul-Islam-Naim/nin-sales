<?php

namespace App\Domain\Retailers;

use App\Models\Area;
use App\Models\User;
use App\Support\AuditAction;
use App\Support\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class AreaService
{
    public function __construct(private AuditService $audit) {}

    public function create(string $name, User $by): Area
    {
        $this->authorize($by);
        $name = $this->validName($name);

        return DB::transaction(function () use ($name) {
            $a = Area::create(['name' => $name]);
            $this->audit->record(AuditAction::AREA_CREATED, $a, [], ['name' => $name]);

            return $a;
        });
    }

    public function rename(Area $a, string $name, User $by): Area
    {
        $this->authorize($by);
        $name = $this->validName($name, $a->id);

        return DB::transaction(function () use ($a, $name) {
            $before = $a->name;
            $a->update(['name' => $name]);
            $this->audit->record(AuditAction::AREA_UPDATED, $a, ['name' => $before], ['name' => $name]);

            return $a;
        });
    }

    public function delete(Area $a, User $by): void
    {
        $this->authorize($by);
        if ($a->retailers()->exists()) {
            throw new RetailerRuleException('retailers.errors.area_in_use');
        }
        DB::transaction(function () use ($a) {
            $a->delete();
            $this->audit->record(AuditAction::AREA_DELETED, $a, ['name' => $a->name]);
        });
    }

    private function authorize(User $by): void
    {
        Gate::forUser($by)->authorize('retailer.update');
    }

    private function validName(string $name, ?int $ignore = null): string
    {
        $name = trim($name);
        // The unique index also covers soft-deleted rows, so the check does too.
        Validator::make(['name' => $name], ['name' => ['required', 'string', 'max:100', Rule::unique('areas', 'name')->ignore($ignore)]])->validate();

        return $name;
    }
}
