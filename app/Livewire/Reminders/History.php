<?php

namespace App\Livewire\Reminders;

// spec: 032-due-reminders

use App\Domain\Reminders\ReminderService;
use App\Models\DueReminder;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class History extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $channel = '';

    #[Url(except: '')]
    public string $status = '';

    public function updated(): void
    {
        $this->resetPage();
    }

    public function render(ReminderService $svc): View
    {
        return view('livewire.reminders.history', [
            'rows' => $svc->history(['q' => $this->search, 'channel' => $this->channel, 'status' => $this->status], auth()->user()),
            'states' => DueReminder::STATES, 'canRetailer' => auth()->user()->can('retailer.view'),
        ])->extends('layouts.app')->layoutData(['title' => __('reminders.history')]);
    }
}
