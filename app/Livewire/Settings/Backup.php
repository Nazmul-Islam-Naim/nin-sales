<?php

namespace App\Livewire\Settings;

// contract: 025-settings-and-company-profile v1

use App\Domain\Settings\BackupService;
use App\Support\Numeric;
use Illuminate\View\View;
use Livewire\Component;

class Backup extends Component
{
    public string $resultMessage = '';

    public bool $resultOk = true;

    public function mount(): void
    {
        $this->authorize('settings.backup');
    }

    public function run(BackupService $backups): void
    {
        $this->authorize('settings.backup');
        $r = $backups->run();
        $this->resultOk = (bool) ($r['ok'] ?? false);
        // Never show the raw command output: it can carry server paths or exception text (details are in the log).
        $this->resultMessage = __($this->resultOk ? 'settings.backup.done' : 'settings.backup.failed_run');
        $this->dispatch('toast', type: $this->resultOk ? 'ok' : 'bad', message: $this->resultMessage);
    }

    private static function size(int $b): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $i = $b > 0 ? min((int) floor(log($b, 1024)), 3) : 0;

        return Numeric::format(round($b / (1024 ** $i), $i ? 1 : 0)).' '.$units[$i];
    }

    public function render(BackupService $backups): View
    {
        $this->authorize('settings.backup');
        $files = array_map(fn ($f) => [
            'name' => $f['name'],
            'type' => $f['type'],
            'size' => self::size((int) $f['size']),
            'time' => Numeric::format(is_numeric($f['time']) ? date('c', (int) $f['time']) : (string) $f['time'], 'datetime'),
            'url' => '/settings/backup/'.rawurlencode($f['name']).'/download',
        ], $backups->list());

        return view('livewire.settings.backup', ['files' => $files, 'failed' => $backups->lastFailed()])
            ->extends('layouts.app')
            ->layoutData(['title' => __('settings.backup.title')]);
    }
}
