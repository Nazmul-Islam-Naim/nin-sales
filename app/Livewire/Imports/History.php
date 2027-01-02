<?php

namespace App\Livewire\Imports;

// spec: 026-excel-import (K8)

use App\Domain\Imports\ImportService;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class History extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $type = '';

    #[Url(except: '')]
    public string $status = '';

    public function mount(): void
    {
        $this->authorize('import.view');
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    public function render(ImportService $imports): View
    {
        return view('livewire.imports.history', ['logs' => $imports->history(['type' => $this->type, 'status' => $this->status], auth()->user())])
            ->extends('layouts.app')->layoutData(['title' => __('imports.title.history')]);
    }
}
