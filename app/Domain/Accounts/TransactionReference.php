<?php

namespace App\Domain\Accounts;

use App\Models\Account;
use App\Support\Numeric;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

// spec: 033-mobile-banking-and-cheques
/** The number a mobile wallet or bank gives a transaction (TrxID). */
final class TransactionReference
{
    /** Upper case, no spaces, English digits; '' becomes null. */
    public static function clean(?string $v): ?string
    {
        $v = mb_strtoupper(preg_replace('/\s+/u', '', strtr((string) $v, array_combine(['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'], range(0, 9)))));
        if (mb_strlen($v) > 40) {
            throw ValidationException::withMessages(['reference' => __('validation.max.string', ['attribute' => __('accounts.reference'), 'max' => Numeric::format(40)])]);
        }

        return $v === '' ? null : $v;
    }

    /**
     * One transaction number makes one payment per mobile account. Call inside the payment's transaction.
     *
     * @param  class-string<Model>  $model  Payment or SupplierPayment
     */
    public static function assertUnused(?string $reference, Account $account, string $model): void
    {
        if ($reference === null || $account->type !== 'mobile') {
            return;
        }
        if (DB::transactionLevel() === 0) {
            throw new LogicException('assertUnused must be called inside a DB transaction.');
        }
        Account::whereKey($account->id)->lockForUpdate()->value('id'); // the same message typed twice at once waits here
        $no = $model::where('reference', $reference)->where('account_id', $account->id)->where('status', 'active')->lockForUpdate()->value('payment_no');
        if ($no) {
            throw ValidationException::withMessages(['reference' => __('accounts.errors.reference_used', ['no' => $no])]);
        }
    }
}
