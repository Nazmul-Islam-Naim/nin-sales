<?php

namespace App\Livewire\Retailers;

// contract: 007-retailer-master v1

use App\Domain\Retailers\AreaService;
use App\Domain\Retailers\RetailerRuleException;
use App\Models\Area;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

class AreaModal extends Component
{
    public bool $open = false;

    public ?int $editingId = null;

    public string $name = '';

    public string $error = '';

    #[On('open-areas')]
    public function show(): void
    {
        $this->authorize('retailer.update');
        $this->reset('editingId', 'name', 'error');
        $this->resetErrorBag();
        $this->open = true;
    }

    public function close(): void
    {
        $this->open = false;
    }

    public function edit(int $id): void
    {
        $this->authorize('retailer.update');
        $this->editingId = $id;
        $this->name = (string) Area::query()->findOrFail($id)->name;
        $this->error = '';
        $this->resetErrorBag();
    }

    public function cancelEdit(): void
    {
        $this->reset('editingId', 'name', 'error');
        $this->resetErrorBag();
    }

    public function save(AreaService $areas): void
    {
        $this->authorize('retailer.update');
        $this->resetErrorBag();
        $this->error = '';
        $this->name = trim($this->name);
        $this->validate(['name' => ['required', 'string', 'max:100']], [], ['name' => __('retailers.area_name')]);
        $user = auth()->user();
        try {
            if ($this->editingId === null) {
                $a = $areas->create($this->name, $user);
                $this->dispatch('area-created', id: (int) $a->id);
                $msg = 'retailers.area_created';
            } else {
                $areas->rename(Area::query()->findOrFail($this->editingId), $this->name, $user);
                $msg = 'retailers.area_saved';
            }
        } catch (ValidationException $e) {
            $this->addError('name', collect($e->errors())->flatten()->first());

            return;
        } catch (RetailerRuleException $e) {
            $this->error = __($e->getMessage());

            return;
        }
        $this->reset('editingId', 'name');
        $this->dispatch('areas-changed');
        $this->dispatch('toast', type: 'ok', message: __($msg));
    }

    public function delete(int $id, AreaService $areas): void
    {
        $this->authorize('retailer.update');
        $this->error = '';
        try {
            $areas->delete(Area::query()->findOrFail($id), auth()->user());
        } catch (RetailerRuleException $e) {
            $this->error = __($e->getMessage()); // area in use

            return;
        }
        if ($this->editingId === $id) {
            $this->reset('editingId', 'name');
        }
        $this->dispatch('areas-changed');
        $this->dispatch('toast', type: 'ok', message: __('retailers.area_deleted'));
    }

    public function render(): View
    {
        return view('livewire.retailers.area-modal', [
            'areas' => $this->open ? Area::query()->orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }
}
