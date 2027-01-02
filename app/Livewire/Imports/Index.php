<?php

namespace App\Livewire\Imports;

// spec: 026-excel-import (K7)

use App\Domain\Imports\ImportException;
use App\Domain\Imports\ImportPreview;
use App\Domain\Imports\ImportService;
use App\Domain\Imports\RowCheck;
use App\Support\Numeric;
use Illuminate\Http\UploadedFile;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

class Index extends Component
{
    use WithFileUploads;

    private const SHOWN = 100;

    public string $type = '';

    public $file = null;

    #[Locked]
    public ?int $logId = null;

    /** Counts and the first rows of the checked file. @var array<string, mixed> */
    #[Locked]
    public array $preview = [];

    /** Counts after a completed import. @var array<string, mixed> */
    #[Locked]
    public array $result = [];

    public function mount(ImportService $imports): void
    {
        $this->authorize('import.run');
        $this->type = (string) array_key_first($imports->available(auth()->user()));
    }

    public function updatedType(): void
    {
        $this->cancel();
    }

    public function updatedFile(): void
    {
        $this->resetErrorBag();
        $this->reset('logId', 'preview', 'result');
    }

    public function check(ImportService $imports): void
    {
        $this->authorize('import.run');
        $this->resetErrorBag();
        $this->reset('logId', 'preview', 'result');
        $this->validate(
            ['file' => ['required', 'file', 'extensions:xlsx,csv', 'max:'.ImportService::MAX_BYTES / 1024]],
            ['file.required' => __('imports.errors.file_required'), 'file.extensions' => __('imports.errors.file_type'), 'file.max' => __('imports.errors.file_size')],
        );
        try {
            $p = $imports->preview($this->type, $this->file, auth()->user());
        } catch (ImportException $e) {
            $this->addError('file', __($e->getMessage(), $e->params));

            return;
        }
        $this->logId = $p->log->id;
        $this->preview = $this->summary($p);
        $this->file = null;
    }

    public function apply(ImportService $imports): void
    {
        $this->authorize('import.run');
        $this->resetErrorBag();
        if (! $this->logId) {
            return;
        }
        try {
            $log = $imports->apply($this->logId, auth()->user());
        } catch (ImportException $e) {
            $this->addError('file', __($e->getMessage(), $e->params));
            $this->reset('logId', 'preview');

            return;
        }
        $this->reset('logId', 'preview');
        $this->result = ['id' => $log->id, 'type' => $log->import_type, 'success' => $log->success_rows, 'failed' => $log->failed_rows, 'errors' => $log->error_file_path !== null];
        $this->dispatch('toast', type: 'ok', message: __('imports.toast.applied', ['n' => Numeric::format($log->success_rows)]));
    }

    public function cancel(): void
    {
        $this->resetErrorBag();
        $this->reset('file', 'logId', 'preview', 'result');
    }

    public function render(ImportService $imports): View
    {
        $available = $imports->available(auth()->user());

        return view('livewire.imports.index', [
            'maxMb' => intdiv((int) min(ImportService::MAX_BYTES, UploadedFile::getMaxFilesize()), 1024 * 1024), // the server's own limit may be lower
            'types' => array_map(fn ($i) => $i->blockedBy(), $available),
            'step' => $this->result ? 4 : ($this->logId ? 3 : 1),
        ])->extends('layouts.app')->layoutData(['title' => __('imports.title.index')]);
    }

    /** @return array<string, mixed> */
    private function summary(ImportPreview $p): array
    {
        return [
            'file' => $p->log->file_name, 'total' => $p->log->total_rows, 'valid' => $p->valid(), 'rejected' => $p->log->failed_rows, 'warned' => $p->warned(),
            'errors' => $p->log->error_file_path !== null,
            'rows' => array_map(fn (RowCheck $r) => [
                'row' => $r->row,
                'state' => $r->ok() ? ($r->warnings ? 'warn' : 'ok') : 'bad',
                'text' => mb_strimwidth(implode(' · ', array_slice(array_filter($r->raw, fn ($v) => $v !== ''), 0, 4)), 0, 120, '…'),
                'reasons' => [...$r->errors, ...$r->warnings],
            ], $p->worstFirst(self::SHOWN)),
        ];
    }
}
