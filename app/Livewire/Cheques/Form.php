<?php

namespace App\Livewire\Cheques;

// spec: 033-mobile-banking-and-cheques

use App\Domain\Accounts\AccountService;
use App\Domain\Cheques\ChequeService;
use App\Domain\Retailers\RetailerService;
use App\Domain\Suppliers\SupplierService;
use App\Models\Cheque;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Form extends Component
{
    public string $direction = 'received';

    #[Locked]
    public int $partyId = 0;

    #[Locked]
    public string $partyName = '';

    public string $partySearch = '';

    public string $amount = '';

    public string $chequeNo = '';

    public string $bankName = '';

    public string $chequeDate = '';

    public string $accountId = '';

    public string $note = '';

    #[Locked]
    public string $token = '';

    public function mount(AccountService $accounts): void
    {
        $may = $this->allowed();
        abort_if($may === [], 403);
        $want = request()->query('direction');
        $this->direction = in_array($want, $may, true) ? $want : $may[0];
        $this->token = (string) Str::uuid();
        $this->chequeDate = today()->toDateString();
        $this->accountId = (string) ($accounts->picker('bank')->first()?->id ?? '');
        $party = request()->query($this->direction === 'received' ? 'retailer' : 'supplier');
        if (is_scalar($party) && ctype_digit((string) $party)) {
            $this->pick((int) $party);
        }
    }

    /** @return list<string> */
    private function allowed(): array
    {
        return array_values(array_filter(Cheque::DIRECTIONS, fn (string $d) => auth()->user()->can(ChequeService::ability($d, 'create'))));
    }

    public function updatedDirection(): void
    {
        if (! in_array($this->direction, $this->allowed(), true)) {
            $this->direction = $this->allowed()[0] ?? abort(403);
        }
        $this->clearParty();
        $this->resetErrorBag();
    }

    public function pick(int $id): void
    {
        $this->authorize(ChequeService::ability($this->direction, 'create'));
        $p = $this->direction === 'received' ? app(RetailerService::class)->find($id) : app(SupplierService::class)->find($id);
        $this->partyId = $p->id;
        $this->partyName = ($this->direction === 'received' ? $p->shop_name : $p->name).' ('.$p->code.')';
        $this->partySearch = '';
        $this->resetErrorBag('partyId');
    }

    public function clearParty(): void
    {
        $this->partyId = 0;
        $this->partyName = '';
        $this->partySearch = '';
    }

    private function digits(string $v): string
    {
        return strtr(trim($v), ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);
    }

    public function save(ChequeService $svc): mixed
    {
        $this->resetErrorBag();
        try {
            $svc->create([
                'direction' => $this->direction, 'party_id' => $this->partyId, 'amount' => str_replace(',', '', $this->digits($this->amount)),
                'cheque_no' => $this->digits($this->chequeNo), 'bank_name' => $this->bankName, 'cheque_date' => $this->chequeDate,
                'account_id' => (int) $this->accountId, 'note' => $this->note, 'token' => $this->token,
            ], auth()->user());
        } catch (ValidationException $e) {
            $map = ['party_id' => 'partyId', 'cheque_no' => 'chequeNo', 'bank_name' => 'bankName', 'cheque_date' => 'chequeDate', 'account_id' => 'accountId'];
            foreach ($e->errors() as $key => $msgs) {
                $this->addError($map[$key] ?? $key, $msgs[0]);
            }

            return null;
        }

        if (! auth()->user()->can(ChequeService::ability($this->direction, 'view'))) { // may record but not see the register: stay for the next one
            $this->reset('amount', 'chequeNo', 'bankName', 'note');
            $this->clearParty();
            $this->token = (string) Str::uuid();
            $this->dispatch('toast', type: 'ok', message: __('cheques.toast.saved'));

            return null;
        }

        return $this->redirectRoute('cheques.index', ['direction' => $this->direction]);
    }

    public function render(AccountService $accounts, RetailerService $retailers, SupplierService $suppliers): View
    {
        $t = trim($this->partySearch);
        $found = $t === '' ? collect() : ($this->direction === 'received' ? $retailers->picker($t, 8) : $suppliers->picker($t, 8));

        return view('livewire.cheques.form', [
            'directions' => $this->allowed(),
            'found' => $found,
            'banks' => $this->direction === 'issued' ? $accounts->picker('bank') : collect(),
        ])->extends('layouts.app')->layoutData(['title' => __('cheques.create')]);
    }
}
