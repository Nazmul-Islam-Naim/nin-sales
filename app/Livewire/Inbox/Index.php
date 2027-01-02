<?php

namespace App\Livewire\Inbox;

// spec: 030-inbox-and-quotation

use App\Domain\Shop\RequestInbox;
use App\Models\WebsiteRequest;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $status = '';

    #[Url(except: '')]
    public string $type = '';

    public function updated(): void
    {
        $this->resetPage();
    }

    public function render(RequestInbox $inbox): View
    {
        $this->authorize('inbox.manage');

        return view('livewire.inbox.index', [
            'requests' => $inbox->search([
                'q' => $this->search,
                'status' => in_array($this->status, WebsiteRequest::STATUSES, true) ? $this->status : '',
                'type' => in_array($this->type, WebsiteRequest::TYPES, true) ? $this->type : '',
            ], auth()->user()),
            'counts' => $inbox->counts(),
            'filtered' => $this->search !== '' || $this->status !== '' || $this->type !== '',
        ])->extends('layouts.app')->layoutData(['title' => __('inbox.title')]);
    }
}
