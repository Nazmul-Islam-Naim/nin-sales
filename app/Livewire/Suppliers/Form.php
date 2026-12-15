<?php

namespace App\Livewire\Suppliers;

// contract: 008-supplier-master v1

use App\Domain\Suppliers\SupplierRuleException;
use App\Domain\Suppliers\SupplierService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Form extends Component
{
    /** service keys => component property, so service errors land on the right field */
    private const MAP = [
        'name' => 'name', 'contact_person' => 'contactPerson', 'phone' => 'phone', 'address' => 'address',
        'opening_due' => 'openingDue', 'opening_date' => 'openingDate', 'reason' => 'reason', 'opening_due_reason' => 'reason',
    ];

    #[Locked]
    public ?int $supplierId = null;

    public string $code = '';

    public string $name = '';

    public string $contactPerson = '';

    public string $phone = '';

    public string $address = '';

    public string $openingDue = '0';

    public string $openingDate = '';

    public bool $isActive = true;

    public string $reason = '';

    #[Locked]
    public string $origDue = '0';

    public function mount(mixed $supplier = null): void
    {
        $this->authorize('supplier.update');
        if ($supplier !== null) {
            $this->load((int) (is_object($supplier) ? $supplier->getKey() : $supplier));
        }
    }

    private function load(int $id): void
    {
        $s = app(SupplierService::class)->find($id);
        $this->supplierId = (int) $s->id;
        $this->code = (string) $s->code;
        $this->name = (string) $s->name;
        $this->contactPerson = (string) $s->contact_person;
        $this->phone = (string) $s->phone;
        $this->address = (string) $s->address;
        $this->openingDue = $this->origDue = (string) $s->opening_due;
        $this->openingDate = $s->opening_date ? $s->opening_date->format('Y-m-d') : '';
        $this->isActive = (bool) $s->is_active;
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

        return $this->supplierId !== null && is_numeric($n) && number_format((float) $n, 2, '.', '') !== number_format((float) $this->origDue, 2, '.', '');
    }

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'contactPerson' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:255'],
            'openingDue' => ['required', 'numeric', 'min:-999999999999.99', 'max:999999999999.99'],
            'openingDate' => ['nullable', 'date'],
            'reason' => [$this->dueChanged() ? 'required' : 'nullable', 'string', 'max:255'],
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'name' => __('suppliers.name'), 'contactPerson' => __('suppliers.contact_person'), 'phone' => __('suppliers.phone'),
            'address' => __('suppliers.address'), 'openingDue' => __('suppliers.opening_due'), 'openingDate' => __('suppliers.opening_date'),
            'reason' => __('suppliers.reason'),
        ];
    }

    public function save(SupplierService $svc): void
    {
        $this->authorize('supplier.update');
        $this->resetErrorBag();
        $this->openingDue = $this->num($this->openingDue);
        $this->phone = trim($this->phone);
        try {
            $this->validate();
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());
            $this->addError('form', __('suppliers.save_failed'));

            return;
        }

        $data = [
            'name' => trim($this->name),
            'contact_person' => trim($this->contactPerson) ?: null,
            'phone' => $this->phone !== '' ? $this->phone : null,
            'address' => trim($this->address) ?: null,
            'opening_due' => $this->openingDue,
            'opening_date' => $this->openingDate !== '' ? $this->openingDate : null,
            'is_active' => $this->isActive,
        ];
        $user = auth()->user();
        try {
            if ($this->supplierId === null) {
                $s = $svc->create($data, $user);
                $created = true;
            } else {
                $s = $svc->update($svc->find($this->supplierId), $data, $this->dueChanged() ? trim($this->reason) : null, $user);
                $created = false;
            }
        } catch (ValidationException $e) {
            foreach ($e->errors() as $key => $msgs) {
                $this->addError(self::MAP[$key] ?? 'form', $msgs[0]);
            }

            return;
        } catch (AuthorizationException) {
            $this->addError('form', __('suppliers.forbidden'));

            return;
        } catch (SupplierRuleException $e) {
            $this->addError('form', __($e->getMessage()));

            return;
        }

        $this->load((int) $s->id);
        if ($created) {
            $this->js("history.replaceState(null, '', '/suppliers/{$this->supplierId}/edit')");
        }
        $this->dispatch('toast', type: 'ok', message: __($created ? 'suppliers.created' : 'suppliers.saved'));
    }

    public function render(SupplierService $svc): View
    {
        $this->authorize('supplier.update');
        $similar = trim($this->name) !== '' ? $svc->similarHint(trim($this->name), $this->supplierId) : null;

        return view('livewire.suppliers.form', [
            'needReason' => $this->dueChanged(),
            'similar' => $similar,
        ])->extends('layouts.app')->layoutData(['title' => __($this->supplierId ? 'suppliers.edit_title' : 'suppliers.create_title')]);
    }
}
