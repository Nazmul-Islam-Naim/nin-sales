<?php

namespace App\Livewire\Retailers;

// contract: 007-retailer-master v1

use App\Domain\Retailers\RetailerRuleException;
use App\Domain\Retailers\RetailerService;
use App\Domain\Shop\RequestInbox;
use App\Domain\Vat\TaxSettings;
use App\Models\Area;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class Form extends Component
{
    /** service keys => component property, so service errors land on the right field */
    private const MAP = [
        'shop_name' => 'shopName', 'owner_name' => 'ownerName', 'phone' => 'phone', 'address' => 'address', 'bin' => 'bin', 'area_id' => 'areaId',
        'credit_limit' => 'creditLimit', 'opening_due' => 'openingDue', 'opening_date' => 'openingDate',
        'reason' => 'reason', 'opening_due_reason' => 'reason',
    ];

    #[Locked]
    public ?int $retailerId = null;

    public string $code = '';

    public string $shopName = '';

    public string $ownerName = '';

    public string $phone = '';

    public string $address = '';

    /** Shown in registered VAT mode only; otherwise kept as loaded. */
    public string $bin = '';

    public string $areaId = '';

    public string $creditLimit = '0';

    public string $openingDue = '0';

    public string $openingDate = '';

    public bool $isActive = true;

    public string $reason = '';

    /** values as loaded; used to decide whether the reason field is needed and to ignore forged credit limit input */
    #[Locked]
    public string $origLimit = '0';

    #[Locked]
    public string $origDue = '0';

    /** Website request this retailer is made from (spec 030); after saving, the two are linked. */
    #[Locked]
    public ?int $requestId = null;

    public function mount(mixed $retailer = null): void
    {
        $this->authorize('retailer.update');
        if ($retailer !== null) {
            $this->load((int) (is_object($retailer) ? $retailer->getKey() : $retailer));
        } elseif (is_string($id = request()->query('request')) && ctype_digit($id)) {
            $r = app(RequestInbox::class)->find((int) $id, auth()->user());
            $this->requestId = $r->id;
            $this->shopName = $r->shop_name ?: $r->name;
            $this->ownerName = $r->name;
            $this->phone = $r->phone;
            $this->address = mb_substr((string) $r->address, 0, 255);
        }
    }

    private function load(int $id): void
    {
        $r = app(RetailerService::class)->find($id);
        $this->retailerId = (int) $r->id;
        $this->code = (string) $r->code;
        $this->shopName = (string) $r->shop_name;
        $this->ownerName = (string) $r->owner_name;
        $this->phone = (string) $r->phone;
        $this->address = (string) $r->address;
        $this->bin = (string) $r->bin;
        $this->areaId = (string) ($r->area_id ?? '');
        $this->creditLimit = $this->origLimit = (string) $r->credit_limit;
        $this->openingDue = $this->origDue = (string) $r->opening_due;
        $this->openingDate = $r->opening_date ? $r->opening_date->format('Y-m-d') : '';
        $this->isActive = (bool) $r->is_active;
        $this->reason = '';
    }

    /** Accept Bangla digits and thousands separators in numeric inputs. */
    private function num(string $v): string
    {
        return str_replace(',', '', strtr(trim($v), ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']));
    }

    private function dueChanged(): bool
    {
        $n = $this->num($this->openingDue);

        return $this->retailerId !== null && is_numeric($n) && number_format((float) $n, 2, '.', '') !== number_format((float) $this->origDue, 2, '.', '');
    }

    #[On('area-created')]
    public function selectArea(int $id): void
    {
        $this->areaId = (string) $id;
    }

    protected function rules(): array
    {
        return [
            'shopName' => ['required', 'string', 'max:150'],
            'ownerName' => ['nullable', 'string', 'max:100'],
            'phone' => ['required', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:255'],
            'bin' => ['nullable', 'regex:/^\d{9,13}$/'],
            'areaId' => ['nullable', 'integer', 'exists:areas,id,deleted_at,NULL'],
            'creditLimit' => ['required', 'numeric', 'min:0', 'max:999999999999.99'],
            'openingDue' => ['required', 'numeric', 'min:-999999999999.99', 'max:999999999999.99'],
            'openingDate' => ['nullable', 'date'],
            'reason' => [$this->dueChanged() ? 'required' : 'nullable', 'string', 'max:255'],
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'shopName' => __('retailers.shop_name'), 'ownerName' => __('retailers.owner_name'), 'phone' => __('retailers.phone'),
            'address' => __('retailers.address'), 'bin' => __('vat.fields.retailer_bin'), 'areaId' => __('retailers.area'), 'creditLimit' => __('retailers.credit_limit'),
            'openingDue' => __('retailers.opening_due'), 'openingDate' => __('retailers.opening_date'), 'reason' => __('retailers.reason'),
        ];
    }

    public function save(RetailerService $svc): void
    {
        $this->authorize('retailer.update');
        $this->resetErrorBag();
        $canLimit = auth()->user()->can('retailer.credit_limit');
        $this->creditLimit = $canLimit ? $this->num($this->creditLimit) : ($this->retailerId === null ? '0' : $this->origLimit); // forged input ignored
        $this->openingDue = $this->num($this->openingDue);
        $this->phone = trim($this->phone);
        $this->bin = $this->num($this->bin);
        try {
            $this->validate();
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());
            $this->addError('form', __('retailers.save_failed'));

            return;
        }

        $data = [
            'shop_name' => trim($this->shopName),
            'owner_name' => trim($this->ownerName) ?: null,
            'phone' => $this->phone,
            'address' => trim($this->address) ?: null,
            'bin' => $this->bin ?: null,
            'area_id' => $this->areaId !== '' ? (int) $this->areaId : null,
            'credit_limit' => $this->creditLimit,
            'opening_due' => $this->openingDue,
            'opening_date' => $this->openingDate !== '' ? $this->openingDate : null,
            'is_active' => $this->isActive,
        ];
        $user = auth()->user();
        try {
            if ($this->retailerId === null) {
                $r = $svc->create($data, $user);
                $created = true;
            } else {
                $r = $svc->update($svc->find($this->retailerId), $data, $this->dueChanged() ? trim($this->reason) : null, $user);
                $created = false;
            }
        } catch (ValidationException $e) {
            foreach ($e->errors() as $key => $msgs) {
                $this->addError(self::MAP[$key] ?? 'form', $msgs[0]);
            }

            return;
        } catch (AuthorizationException) {
            $this->addError('form', __('retailers.limit_forbidden'));

            return;
        } catch (RetailerRuleException $e) {
            $this->addError('form', __($e->getMessage()));

            return;
        }

        if ($created && $this->requestId !== null) {
            $inbox = app(RequestInbox::class);
            $inbox->linkRetailer($inbox->find($this->requestId, $user), $r->id, $user);
            $this->redirect('/inbox/'.$this->requestId);

            return;
        }
        $this->load((int) $r->id);
        if ($created) {
            $this->js("history.replaceState(null, '', '/retailers/{$this->retailerId}/edit')");
        }
        $this->dispatch('toast', type: 'ok', message: __($created ? 'retailers.created' : 'retailers.saved'));
    }

    public function render(RetailerService $svc): View
    {
        $this->authorize('retailer.update');
        $dup = trim($this->shopName) !== '' ? $svc->duplicateHint(trim($this->shopName), $this->areaId !== '' ? (int) $this->areaId : null, $this->retailerId) : null;

        return view('livewire.retailers.form', [
            'areas' => Area::query()->orderBy('name')->get(['id', 'name']),
            'canLimit' => auth()->user()->can('retailer.credit_limit'),
            'needReason' => $this->dueChanged(),
            'dup' => $dup,
            'showBin' => app(TaxSettings::class)->isRegistered(),
        ])->extends('layouts.app')->layoutData(['title' => __($this->retailerId ? 'retailers.edit_title' : 'retailers.create_title')]);
    }
}
