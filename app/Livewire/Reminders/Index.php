<?php

namespace App\Livewire\Reminders;

// spec: 032-due-reminders

use App\Domain\Reminders\ReminderRuleException;
use App\Domain\Reminders\ReminderService;
use App\Domain\Reminders\ReminderText;
use App\Domain\Reminders\SmsGateway;
use App\Models\Area;
use App\Models\DueReminder;
use App\Models\Retailer;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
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

    #[Url(except: '')]
    public string $minDue = '';

    /** @var list<string> ids ticked on this page */
    public array $selected = [];

    #[Locked]
    public ?int $openId = null;

    /** The open dialog told the user about an earlier reminder today. */
    #[Locked]
    public bool $warned = false;

    public string $message = '';

    public bool $bulkOpen = false;

    public function mount(ReminderService $svc): void
    {
        $this->authorize('reminder.send');
        if (($id = (int) request()->query('retailer')) && Retailer::whereKey($id)->exists()) { // from the shop's page
            $this->open($id, $svc);
        }
    }

    public function updated(string $name): void
    {
        if (in_array($name, ['search', 'areaId', 'minDue'], true)) {
            $this->resetPage();
            $this->selected = [];
        }
    }

    public function updatedPage(): void
    {
        $this->selected = [];
    }

    public function open(int $id, ReminderService $svc): void
    {
        $this->resetErrorBag();
        try {
            $d = $svc->draft($id, auth()->user());
        } catch (ReminderRuleException $e) {
            $this->addError('form', __($e->getMessage()));

            return;
        }
        $this->openId = $id;
        $this->message = $d['text'];
        $this->warned = $d['today'] !== null;
    }

    public function closeDialog(): void
    {
        $this->openId = null;
        $this->bulkOpen = false;
        $this->resetErrorBag();
    }

    public function sendSms(ReminderService $svc): void
    {
        if ($this->openId === null) {
            return;
        }
        $this->resetErrorBag();
        try {
            $row = $svc->sendSms($this->openId, $this->message, $this->warned, auth()->user());
        } catch (ReminderRuleException $e) {
            $this->warned = $this->warned || $e->getMessage() === 'reminders.errors.already_today'; // the dialog shows it now, so the next press is an informed one
            $this->addError('message', __($e->getMessage()));

            return;
        }
        $this->openId = null;
        $this->dispatch('toast', type: ['sent' => 'ok', 'unknown' => 'warn'][$row->status] ?? 'bad', message: __('reminders.result.'.$row->status));
    }

    /** The link itself opens WhatsApp; this only writes it down. */
    public function openedWhatsapp(string $message, ReminderService $svc): void
    {
        if ($this->openId === null) {
            return;
        }
        $this->resetErrorBag();
        try {
            $svc->openedWhatsapp($this->openId, $message, auth()->user());
        } catch (ReminderRuleException $e) {
            $this->addError('message', __($e->getMessage()));

            return;
        }
        $this->openId = null;
    }

    public function askBulk(): void
    {
        $this->authorize('reminder.send');
        $this->resetErrorBag();
        $this->bulkOpen = $this->selected !== [];
    }

    /** One shop of a bulk; the page calls it shop by shop so a slow company never holds up the whole list. @return array{status:string, message:string} */
    #[Renderless]
    public function sendOne(int $id, ReminderService $svc): array
    {
        try {
            $row = $svc->sendSms($id, null, false, auth()->user());
        } catch (ReminderRuleException $e) {
            return ['status' => 'skipped', 'message' => __($e->getMessage())];
        } catch (ValidationException $e) {
            return ['status' => 'failed', 'message' => (string) collect($e->errors())->flatten()->first()];
        }

        return ['status' => $row->status, 'message' => __('reminders.result.'.$row->status)];
    }

    public function finishBulk(): void
    {
        $this->selected = [];
        $this->bulkOpen = false;
    }

    /** @return array{ids:list<int>, today:int, phone:int, parts:int, sample:string} what a bulk would do */
    private function bulk(Collection $rows, ReminderText $text): array
    {
        $out = ['ids' => [], 'today' => 0, 'phone' => 0, 'parts' => 0, 'sample' => ''];
        foreach ($rows->whereIn('id', array_map('intval', $this->selected)) as $r) {
            if (! ReminderService::mobile($r->phone)) {
                $out['phone']++;
            } elseif ($r->lastReminder?->created_at->isToday()) {
                $out['today']++;
            } else {
                $msg = $text->for($r, $r->balance['due']);
                $out['ids'][] = $r->id;
                $out['parts'] += ReminderText::parts($msg);
                $out['sample'] = $out['sample'] ?: $msg;
            }
        }

        return $out;
    }

    public function render(ReminderService $svc, SmsGateway $sms, ReminderText $text): View
    {
        $min = preg_match('/^\d{1,12}(\.\d{1,2})?$/', $m = strtr(trim($this->minDue), ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9', ',' => ''])) ? $m : null;
        $rows = $svc->search(['q' => $this->search, 'area_id' => (int) $this->areaId ?: null, 'min_due' => $min], auth()->user());
        $shop = $this->openId ? Retailer::find($this->openId) : null;

        return view('livewire.reminders.index', [
            'rows' => $rows, 'areas' => Area::orderBy('name')->get(['id', 'name']), 'smsReady' => $sms->ready(), 'shop' => $shop,
            'shopToday' => $shop && $this->warned ? DueReminder::with('sender:id,name')->where('retailer_id', $shop->id)->where('status', '!=', 'failed')->where('created_at', '>=', today())->latest('id')->first() : null,
            'bulk' => $this->bulkOpen ? $this->bulk($rows->getCollection(), $text) : null,
            'filtered' => trim($this->search) !== '' || $this->areaId !== '' || $min !== null,
            'canSettings' => auth()->user()->can('settings.manage'), 'canRetailer' => auth()->user()->can('retailer.view'),
        ])->extends('layouts.app')->layoutData(['title' => __('reminders.title')]);
    }
}
