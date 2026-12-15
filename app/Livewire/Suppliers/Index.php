<?php

namespace App\Livewire\Suppliers;

// contract: 008-supplier-master v1

use App\Domain\Suppliers\SupplierService;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: false)]
    public bool $hasDue = false;

    /** '' (all) | active | inactive */
    #[Url(except: '')]
    public string $status = '';

    /** due | code | name */
    #[Url(except: 'name')]
    public string $sort = 'name';

    #[Url(except: 'asc')]
    public string $dir = 'asc';

    public function mount(): void
    {
        $this->authorize('supplier.view');
    }

    public function updated(string $name): void
    {
        if (in_array($name, ['search', 'hasDue', 'status'], true)) {
            $this->resetPage();
        }
    }

    public function sortBy(string $col): void
    {
        abort_unless(in_array($col, ['due', 'code', 'name'], true), 422);
        $this->dir = $this->sort === $col ? ($this->dir === 'asc' ? 'desc' : 'asc') : ($col === 'due' ? 'desc' : 'asc');
        $this->sort = $col;
        $this->resetPage();
    }

    public function render(SupplierService $suppliers): View
    {
        $this->authorize('supplier.view');
        $filters = [
            'q' => trim($this->search),
            'has_due' => $this->hasDue,
            'active' => match ($this->status) {
                'active' => true, 'inactive' => false, default => null
            },
            'sort' => $this->sort,
            'dir' => $this->dir === 'desc' ? 'desc' : 'asc',
        ];

        return view('livewire.suppliers.index', [
            'suppliers' => $suppliers->search($filters, 50),
            'canUpdate' => auth()->user()->can('supplier.update'),
            'filtered' => $filters['q'] !== '' || $this->hasDue || $this->status !== '',
        ])->extends('layouts.app')->layoutData(['title' => __('suppliers.title')]);
    }
}
