<?php

namespace App\Livewire\Settings;

// contract: 015-print-and-printer-profiles v1

use App\Domain\Printing\PrinterProfileService;
use App\Domain\Printing\PrintService;
use App\Models\PrinterProfile;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Component;

class Printer extends Component
{
    /** error keys shown under a field; anything else goes to the form banner */
    private const FIELD_KEYS = ['name', 'paper', 'width_mm', 'font_size_pt', 'margin_mm', 'show_logo', 'footer_text', 'copies', 'is_default'];

    public bool $formOpen = false;

    public ?int $editingId = null;

    public ?int $deleteId = null;

    public string $name = '';

    public string $paper = 'mm80';

    public string $width_mm = '';

    public string $font_size_pt = '10';

    public string $margin_mm = '2';

    public bool $show_logo = true;

    public string $footer_text = '';

    public string $copies = '1';

    public bool $is_default = false;

    /** @var list<string> */
    public array $fields = ['mrp', 'previous_due', 'notes'];

    public function mount(): void
    {
        $this->authorize('settings.printer');
    }

    public function create(): void
    {
        $this->authorize('settings.printer');
        $this->resetErrorBag();
        $this->reset(['name', 'paper', 'width_mm', 'font_size_pt', 'margin_mm', 'show_logo', 'footer_text', 'copies', 'is_default', 'fields']);
        $this->editingId = null;
        $this->formOpen = true;
    }

    public function edit(int $id, PrinterProfileService $svc): void
    {
        $this->authorize('settings.printer');
        $p = $svc->find($id);
        abort_unless($p, 404);
        $this->resetErrorBag();
        $this->editingId = $p->id;
        $this->name = (string) $p->name;
        $this->paper = (string) $p->paper;
        $this->width_mm = $p->width_mm ? (string) $p->width_mm : '';
        $this->font_size_pt = (string) ((float) $p->font_size_pt + 0);
        $this->margin_mm = (string) ((float) $p->margin_mm + 0);
        $this->show_logo = (bool) $p->show_logo;
        $this->footer_text = (string) $p->footer_text;
        $this->copies = (string) $p->copies;
        $this->is_default = (bool) $p->is_default;
        $this->fields = array_values($p->visible_fields ?? []);
        $this->formOpen = true;
    }

    public function cancel(): void
    {
        $this->resetErrorBag();
        $this->formOpen = false;
        $this->editingId = null;
    }

    public function save(PrinterProfileService $svc): void
    {
        $this->authorize('settings.printer');
        $this->resetErrorBag();
        $num = fn (string $v, bool $int) => trim($v) === '' ? null : ($int ? (int) $v : (float) $v);
        $data = [
            'name' => trim($this->name),
            'paper' => $this->paper,
            'width_mm' => $this->paper === 'custom' ? $num($this->width_mm, true) : null,
            'font_size_pt' => $num($this->font_size_pt, false),
            'margin_mm' => $num($this->margin_mm, false),
            'show_logo' => $this->show_logo,
            'footer_text' => trim($this->footer_text) === '' ? null : trim($this->footer_text),
            'copies' => $num($this->copies, true),
            'visible_fields' => array_values($this->fields),
            'is_default' => $this->is_default,
        ];
        try {
            if ($this->editingId) {
                $p = $svc->find($this->editingId);
                abort_unless($p, 404);
                $svc->update($p, $data, auth()->user());
            } else {
                $svc->create($data, auth()->user());
            }
        } catch (ValidationException $e) {
            $this->showErrors($e);

            return;
        }
        $this->cancel();
        $this->dispatch('toast', type: 'ok', message: __('printing.messages.saved'));
    }

    public function makeDefault(int $id, PrinterProfileService $svc): void
    {
        $this->authorize('settings.printer');
        $p = $svc->find($id);
        abort_unless($p, 404);
        try {
            $svc->makeDefault($p, auth()->user());
        } catch (ValidationException $e) {
            $this->showErrors($e);

            return;
        }
        $this->dispatch('toast', type: 'ok', message: __('printing.messages.made_default'));
    }

    public function askDelete(int $id): void
    {
        $this->authorize('settings.printer');
        $this->deleteId = $id;
    }

    public function closeDialog(): void
    {
        $this->deleteId = null;
    }

    public function confirmDelete(PrinterProfileService $svc): void
    {
        $this->authorize('settings.printer');
        $p = $this->deleteId ? $svc->find($this->deleteId) : null;
        $this->deleteId = null;
        abort_unless($p, 404);
        try {
            $svc->delete($p, auth()->user());
        } catch (ValidationException $e) {
            $this->showErrors($e);

            return;
        }
        if ($this->editingId === $p->id) {
            $this->cancel();
        }
        $this->dispatch('toast', type: 'ok', message: __('printing.messages.deleted'));
    }

    private function showErrors(ValidationException $e): void
    {
        foreach ($e->errors() as $key => $msgs) {
            $key = $key === 'visible_fields' ? 'fields' : $key;
            $this->addError(in_array($key, self::FIELD_KEYS, true) || $key === 'fields' ? $key : 'form', $msgs[0]);
        }
    }

    public function render(PrinterProfileService $svc, PrintService $print): View
    {
        $this->authorize('settings.printer');
        $profiles = $svc->all();
        $current = $this->editingId ? $profiles->firstWhere('id', $this->editingId) : null;

        // Preview profile: the form values (clamped so half-typed input never breaks the sample) or the default profile.
        if ($this->formOpen) {
            $preview = new PrinterProfile([
                'name' => $this->name,
                'paper' => in_array($this->paper, ['mm58', 'mm80', 'a4', 'custom'], true) ? $this->paper : 'mm80',
                'width_mm' => max(40, min(300, (int) $this->width_mm ?: 80)),
                'font_size_pt' => max(6, min(16, (float) $this->font_size_pt ?: 10)),
                'margin_mm' => max(0, min(20, (float) $this->margin_mm)),
                'show_logo' => $this->show_logo,
                'footer_text' => $this->footer_text ?: null,
                'copies' => 1,
                'visible_fields' => array_values($this->fields),
            ]);
        } else {
            $preview = $svc->default();
        }

        return view('livewire.settings.printer', [
            'profiles' => $profiles,
            'preview' => $preview,
            'doc' => $print->testView($preview),
            'current' => $current,
            'deleting' => $this->deleteId ? $profiles->firstWhere('id', $this->deleteId) : null,
        ])
            ->extends('layouts.app')
            ->layoutData(['title' => __('printing.title')]);
    }
}
