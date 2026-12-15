<?php

namespace App\Livewire\Retailers;

// contract: 007-retailer-master v1

use App\Domain\Retailers\RetailerService;
use App\Models\Area;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $areaId = '';

    #[Url(except: false)]
    public bool $hasDue = false;

    #[Url(except: false)]
    public bool $overLimit = false;

    /** '' (all) | active | inactive */
    #[Url(except: '')]
    public string $status = '';

    /** due | code | shop_name */
    #[Url(except: 'shop_name')]
    public string $sort = 'shop_name';

    #[Url(except: 'asc')]
    public string $dir = 'asc';

    public function mount(): void
    {
        $this->authorize('retailer.view');
    }

    public function updated(string $name): void
    {
        if (in_array($name, ['search', 'areaId', 'hasDue', 'overLimit', 'status'], true)) {
            $this->resetPage();
        }
    }

    public function sortBy(string $col): void
    {
        abort_unless(in_array($col, ['due', 'code', 'shop_name'], true), 422);
        $this->dir = $this->sort === $col && $this->dir === 'asc' ? 'desc' : 'asc';
        if ($this->sort !== $col) {
            $this->dir = $col === 'due' ? 'desc' : 'asc';
        }
        $this->sort = $col;
        $this->resetPage();
    }

    #[On('areas-changed')]
    public function areasChanged(): void
    {
        if ($this->areaId !== '' && ! Area::query()->whereKey((int) $this->areaId)->exists()) {
            $this->areaId = '';
        }
    }

    public function render(RetailerService $retailers): View
    {
        $this->authorize('retailer.view');
        $filters = [
            'q' => trim($this->search),
            'area_id' => $this->areaId !== '' ? (int) $this->areaId : null,
            'has_due' => $this->hasDue,
            'over_limit' => $this->overLimit,
            'active' => match ($this->status) {
                'active' => true, 'inactive' => false, default => null
            },
            'sort' => $this->sort,
            'dir' => $this->dir === 'desc' ? 'desc' : 'asc',
        ];
        $list = $retailers->search($filters, 50);

        return view('livewire.retailers.index', [
            'retailers' => $list,
            'canUpdate' => auth()->user()->can('retailer.update'),
            'areas' => Area::query()->orderBy('name')->get(['id', 'name']),
            'filtered' => $filters['q'] !== '' || $this->areaId !== '' || $this->hasDue || $this->overLimit || $this->status !== '',
        ])->extends('layouts.app')->layoutData(['title' => __('retailers.title')]);
    }
}
