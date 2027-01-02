<?php

namespace App\Domain\Shop;

use App\Domain\Retailers\RetailerService;
use App\Livewire\Products\Names;
use App\Models\ProductUnit;
use App\Models\WebsiteRequest;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

// spec: 029-public-catalog-website
/** Stores a visitor's request. Touches no stock, invoice or retailer. */
class WebsiteRequestService
{
    public const PER_IP = 10;

    public const PER_PHONE = 5;

    private const HOUR = 3600;

    /**
     * @param  Collection<int, array{unit:ProductUnit,qty:string}>  $lines
     * @param  bool  $sumOk  whether the visitor solved the addition
     */
    public function submit(array $data, Collection $lines, bool $sumOk, ?string $ip): WebsiteRequest
    {
        $data['phone'] = RetailerService::normalizePhone(is_string($data['phone'] ?? null) ? $data['phone'] : '');
        $v = Validator::make($data, [
            'type' => ['required', Rule::in(WebsiteRequest::TYPES)],
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'regex:/^01[3-9]\d{8}$/'],
            'shop_name' => ['nullable', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:300'],
            'note' => ['nullable', 'string', 'max:1000'],
            'submit_token' => ['required', 'uuid'],
        ], ['phone.regex' => __('shop.errors.phone')], ['name' => __('shop.f_name'), 'phone' => __('shop.f_phone'), 'note' => __('shop.f_note'), 'type' => __('shop.f_type')])->validate();

        // The same form sent again (double click, back button) gets the request it already made.
        if ($same = WebsiteRequest::where('submit_token', $v['submit_token'])->first()) {
            return $same;
        }
        if ($lines->isEmpty()) {
            throw ValidationException::withMessages(['list' => __('shop.errors.empty')]);
        }

        $ipKey = 'shop-ip:'.$ip;
        $phoneKey = 'shop-phone:'.$v['phone'];
        if (RateLimiter::tooManyAttempts($ipKey, self::PER_IP) || RateLimiter::tooManyAttempts($phoneKey, self::PER_PHONE)) {
            throw ValidationException::withMessages(['list' => __('shop.errors.too_many')]);
        }
        RateLimiter::hit($ipKey, self::HOUR);
        if (! $sumOk) {
            throw ValidationException::withMessages(['sum' => __('shop.errors.sum')]);
        }

        try {
            $request = DB::transaction(function () use ($v, $lines, $ip): WebsiteRequest {
                $request = WebsiteRequest::create([...$v, 'reference' => self::reference(), 'ip' => $ip]);
                $request->items()->createMany($lines->map(fn (array $l) => [
                    'product_id' => $l['unit']->product_id,
                    'product_unit_id' => $l['unit']->id,
                    'product_name' => Names::pick($l['unit']->product->name_bn, $l['unit']->product->name_en),
                    'unit_name' => $l['unit']->unit_name,
                    'qty' => $l['qty'],
                    'mrp' => $l['unit']->mrp,
                ])->values()->all());

                return $request;
            });
        } catch (UniqueConstraintViolationException $e) {
            return WebsiteRequest::where('submit_token', $v['submit_token'])->first() ?? throw $e;
        }
        RateLimiter::hit($phoneKey, self::HOUR);

        return $request;
    }

    /** Short enough to read on the phone; letters and digits that look alike are left out. */
    public static function reference(): string
    {
        return 'W-'.collect(range(1, 7))->map(fn () => Str::charAt('ABCDEFGHJKMNPQRSTUVWXYZ23456789', random_int(0, 30)))->implode('');
    }
}
