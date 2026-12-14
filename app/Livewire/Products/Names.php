<?php

namespace App\Livewire\Products;

// contract: 006-product-master v1

use App\Models\Category;
use Illuminate\Support\Collection;

/** Language-aware names and the flat, depth-ordered category list used by pickers and tables. */
final class Names
{
    /** Bangla name when the UI is Bangla and one exists, else English. */
    public static function pick(?string $bn, ?string $en): string
    {
        return (app()->getLocale() === 'bn' && filled($bn)) ? (string) $bn : (string) ($en ?? $bn);
    }

    /**
     * @param  Collection<int, Category>  $categories  (id, parent_id, name_bn, name_en, ordered)
     * @return list<array{id:int,depth:int,label:string}>
     */
    public static function categoryOptions(Collection $categories): array
    {
        $byParent = $categories->groupBy(fn ($c) => $c->parent_id ?? 0);
        $out = [];
        $walk = function (int $parent, int $depth) use (&$walk, $byParent, &$out) {
            foreach ($byParent->get($parent, []) as $c) {
                $out[] = ['id' => (int) $c->id, 'depth' => $depth, 'label' => self::pick($c->name_bn, $c->name_en)];
                if ($depth < 8) { // guards against a corrupt cycle
                    $walk((int) $c->id, $depth + 1);
                }
            }
        };
        $walk(0, 0);

        return $out;
    }
}
