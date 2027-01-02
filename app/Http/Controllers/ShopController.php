<?php

namespace App\Http\Controllers;

use App\Domain\Settings\SettingService;
use App\Domain\Shop\CatalogQuery;
use App\Domain\Shop\RequestList;
use App\Domain\Shop\WebsiteRequestService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

// spec: 029-public-catalog-website
class ShopController extends Controller
{
    public function __construct(private CatalogQuery $catalog, private RequestList $list, private SettingService $settings) {}

    public function index(Request $request): View
    {
        $search = Str::limit(trim($this->text($request, 'q')), 100, '');
        $category = $request->integer('category') ?: null;

        return $this->page('shop.index', [
            'products' => $this->catalog->products($search, $category)->withQueryString(),
            'categories' => $this->catalog->categories(),
            'search' => $search,
            'category' => $category,
        ]);
    }

    public function show(int $product): View
    {
        return $this->page('shop.show', ['product' => $this->catalog->find($product)]);
    }

    public function updateList(Request $request): RedirectResponse
    {
        $data = $request->validate(['unit_id' => ['required', 'integer'], 'qty' => ['required', 'string', 'max:20'], 'add' => ['nullable', 'boolean']], [], ['qty' => __('shop.qty')]);
        $add = (bool) ($data['add'] ?? false);
        $this->list->put((int) $data['unit_id'], $data['qty'], $add);

        return back()->with('shop_ok', __($add ? 'shop.added' : 'shop.list_updated'));
    }

    public function form(Request $request): View
    {
        if (! $request->session()->has('shop.sum')) {
            $this->newSum($request);
        }

        return $this->page('shop.request', [
            'lines' => $this->list->lines(),
            'sum' => $request->session()->get('shop.sum'),
            'token' => old('submit_token') ?: (string) Str::uuid(),
        ]);
    }

    public function submit(Request $request, WebsiteRequestService $service): RedirectResponse
    {
        abort_if($request->attributes->get('shop_preview'), 404);

        // Hidden field: people never see it, form-filling bots do. They get the same answer as everyone else.
        if (filled($request->input('website'))) {
            return redirect()->route('shop.done')->with('shop_reference', WebsiteRequestService::reference());
        }

        $answer = strtr(trim($this->text($request, 'sum')), ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);
        $sum = $request->session()->get('shop.sum');
        $this->newSum($request);

        $saved = $service->submit(
            $request->only(['type', 'name', 'phone', 'shop_name', 'address', 'note', 'submit_token']),
            $this->list->lines(),
            is_array($sum) && $answer === (string) array_sum($sum),
            $request->ip(),
        );
        $this->list->clear();

        return redirect()->route('shop.done')->with('shop_reference', $saved->reference);
    }

    public function done(Request $request): View|RedirectResponse
    {
        $reference = $request->session()->get('shop_reference');

        return $reference ? $this->page('shop.done', ['reference' => $reference]) : redirect()->route('shop.index');
    }

    /** Public input may be an array (?q[]=x); treat that as empty. */
    private function text(Request $request, string $key): string
    {
        $value = $request->input($key);

        return is_string($value) ? $value : '';
    }

    private function newSum(Request $request): void
    {
        $request->session()->put('shop.sum', [random_int(1, 9), random_int(1, 9)]);
    }

    private function page(string $view, array $data): View
    {
        $logo = $this->settings->get('logo_path');

        return view($view, $data + [
            'company' => $this->settings->string('company_name') ?: __('common.app_name'),
            'companyPhone' => $this->settings->string('company_phone'),
            'companyAddress' => $this->settings->string('company_address'),
            'logoUrl' => $logo ? asset('storage/'.ltrim((string) $logo, '/')) : null,
            'listCount' => $this->list->count(),
        ]);
    }
}
