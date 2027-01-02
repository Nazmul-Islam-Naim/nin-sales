<?php

namespace App\Livewire\Reconciliation;

// spec: 034-bank-reconciliation

use App\Domain\Imports\ImportException;
use App\Domain\Reconciliation\ReconciliationException;
use App\Domain\Reconciliation\StatementParser;
use App\Domain\Reconciliation\StatementService;
use App\Models\Account;
use App\Models\BankStatement;
use App\Support\Numeric;
use Illuminate\Http\UploadedFile;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

class Upload extends Component
{
    use WithFileUploads;

    #[Url(as: 'account', except: '')]
    public string $accountId = '';

    public $file = null;

    #[Locked]
    public string $token = '';

    #[Locked]
    public bool $remembered = false;

    public int $header = 0;

    /** column number => role, '' = not used. @var array<int, string> */
    public array $roles = [];

    public string $order = 'dmy';

    #[Locked]
    public int $deleting = 0;

    public function mount(): void
    {
        $this->authorize('account.reconcile');
        if (! StatementService::accounts()->contains('id', (int) $this->accountId)) {
            $this->accountId = (string) (StatementService::accounts()->first()?->id ?? '');
        }
    }

    public function read(StatementService $svc): void
    {
        $this->resetErrorBag();
        $this->validate(
            ['file' => ['required', 'file', 'extensions:xlsx,csv', 'max:'.StatementService::MAX_BYTES / 1024]],
            ['file.required' => __('imports.errors.file_required'), 'file.extensions' => __('reconciliation.errors.file_type'), 'file.max' => __('imports.errors.file_size')],
        );
        try {
            $this->token = $svc->stash($this->file, auth()->user());
            $this->guess($svc);
        } catch (ImportException|ReconciliationException $e) {
            $this->addError('file', __($e->getMessage(), $e->params));
        }
        $this->file = null;
    }

    private function guess(StatementService $svc): void
    {
        $rows = $svc->rows($this->token, auth()->user())['rows'];
        $saved = Account::whereKey((int) $this->accountId)->value('statement_format');
        $g = StatementParser::guess($rows, $saved ? json_decode($saved, true) : null);
        [$this->header, $this->order, $this->remembered] = [$g['header'], $g['order'], $g['remembered']];
        $this->roles = [];
        for ($i = 0, $n = max([0, ...array_map(count(...), $rows)]); $i < $n; $i++) {
            $this->roles[$i] = $g['roles'][$i] ?? '';
        }
    }

    /** Another account may remember another layout. */
    public function updatedAccountId(StatementService $svc): void
    {
        if ($this->token !== '') {
            try {
                $this->guess($svc);
            } catch (ReconciliationException $e) {
                $this->expired($e);
            }
        }
    }

    public function cancel(StatementService $svc): void
    {
        $svc->forget($this->token);
        $this->reset('file', 'token', 'header', 'roles', 'order', 'remembered');
        $this->resetErrorBag();
    }

    /** @return array<int, string> */
    private function chosen(): array
    {
        return array_filter($this->roles, fn ($r) => in_array($r, StatementParser::ROLES, true));
    }

    public function save(StatementService $svc): mixed
    {
        $this->resetErrorBag();
        try {
            $r = $svc->save((int) $this->accountId, $this->token, $this->header, $this->chosen(), $this->order === 'mdy' ? 'mdy' : 'dmy', auth()->user());
        } catch (ReconciliationException $e) {
            $this->addError('form', __($e->getMessage(), $e->params));

            return null;
        }
        if (! $r['statement']) {
            $this->cancel($svc);
            $this->addError('file', __('reconciliation.errors.all_known'));

            return null;
        }

        return $this->redirectRoute('reconciliation.index', ['account' => $this->accountId, 'from' => $r['statement']->from_date->toDateString(), 'to' => $r['statement']->to_date->toDateString()]);
    }

    public function askDelete(int $id): void
    {
        $this->authorize('account.reconcile');
        $this->deleting = $id;
    }

    public function closeDialog(): void
    {
        $this->deleting = 0;
    }

    public function delete(StatementService $svc): void
    {
        if ($this->deleting) {
            $svc->delete($this->deleting, auth()->user());
            $this->deleting = 0;
            $this->dispatch('toast', type: 'ok', message: __('reconciliation.toast.deleted'));
        }
    }

    private function expired(ReconciliationException $e): void
    {
        $this->reset('token', 'header', 'roles', 'order', 'remembered');
        $this->addError('file', __($e->getMessage(), $e->params));
    }

    public function render(StatementService $svc): View
    {
        $this->authorize('account.reconcile');
        $data = $parsed = $missing = null;
        $known = 0;
        if ($this->token !== '') {
            try {
                $data = $svc->rows($this->token, auth()->user());
                $missing = StatementParser::missing($this->chosen());
                $parsed = $missing ? null : StatementParser::parse($data['rows'], $this->header, $this->chosen(), $this->order);
                $known = $parsed ? $svc->known((int) $this->accountId, $parsed['lines']) : 0;
            } catch (ReconciliationException $e) {
                $this->expired($e);
            }
        }

        return view('livewire.reconciliation.upload', [
            'accounts' => StatementService::accounts(),
            'data' => $data,
            'sample' => $data ? array_slice($data['rows'], max(0, (int) array_search($this->header, array_keys($data['rows']), true)), 6, true) : [],
            'parsed' => $parsed, 'missing' => $missing, 'known' => $known,
            'maxMb' => Numeric::format(intdiv((int) min(StatementService::MAX_BYTES, UploadedFile::getMaxFilesize()), 1024 * 1024)),
            'statements' => BankStatement::with(['account:id,name,deleted_at', 'creator:id,name'])->latest('id')->limit(30)->get(),
            'doomed' => $this->deleting ? BankStatement::find($this->deleting) : null,
        ])->extends('layouts.app')->layoutData(['title' => __('reconciliation.upload_title')]);
    }
}
