<?php

namespace App\Http\Controllers;

use App\Domain\CashBook\CashBookService;
use App\Domain\CreditNotes\CreditNoteService;
use App\Domain\Deliveries\DeliveryViewModel;
use App\Domain\Deliveries\TripService;
use App\Domain\Invoices\InvoiceService;
use App\Domain\Payments\PaymentService;
use App\Domain\Printing\PrinterProfileService;
use App\Domain\Printing\PrintService;
use App\Domain\Quotations\QuotationService;
use App\Domain\Reports\ReportRegistry;
use App\Domain\Settings\SettingService;
use App\Domain\SupplierReturns\SupplierReturnService;
use App\Models\Invoice;
use App\Models\PrinterProfile;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** Plain Blade print pages. A real print is recorded first; the test print records nothing. */
class PrintController extends Controller
{
    public function __construct(private PrintService $print, private PrinterProfileService $profiles) {}

    public function invoice(Invoice $invoice, Request $request, InvoiceService $invoices): View
    {
        $profile = $this->profile($request);
        $doc = $invoices->find($invoice->id, $request->user()); // 403 without invoice.view; items carry no cost without product.view_cost
        $rec = $this->print->recordPrint($doc, $request->user());

        return view('print.invoice', ['doc' => $this->print->invoiceView($doc, $profile, $request->user(), $rec['copy_no']), 'profile' => $profile]);
    }

    public function receipt(string $payment, Request $request, PaymentService $payments): View
    {
        $profile = $this->profile($request);
        $pay = $payments->find($payment, $request->user());
        $rec = $this->print->recordPrint($pay, $request->user());

        return view('print.receipt', ['doc' => $this->print->receiptView($pay, $profile, $request->user(), $rec['copy_no']), 'profile' => $profile]);
    }

    public function creditNote(string $credit_note, Request $request, CreditNoteService $notes): View
    {
        $profile = $this->profile($request);
        $note = $notes->find($credit_note, $request->user());
        $rec = $this->print->recordPrint($note, $request->user());

        return view('print.credit_note', ['doc' => $this->print->creditNoteView($note, $profile, $request->user(), $rec['copy_no']), 'profile' => $profile]);
    }

    /** Debit note (spec 024, draft Mushak 6.8): nothing recorded. */
    public function debitNote(string $supplier_return, Request $request, SupplierReturnService $returns): View
    {
        $profile = $this->profile($request);

        return view('print.debit_note', ['doc' => $this->print->debitNoteView($returns->find($supplier_return, $request->user()), $profile, $request->user()), 'profile' => $profile]);
    }

    /** Quotation (spec 030): nothing recorded. */
    public function quotation(int $quotation, Request $request, QuotationService $quotations): View
    {
        $profile = $this->profile($request);

        return view('print.quotation', ['doc' => $this->print->quotationView($quotations->find($quotation, $request->user()), $profile, $request->user()), 'profile' => $profile]);
    }

    /** Trip sheet (spec 019, P4): always A4, no prices, nothing recorded. */
    public function trip(string $trip, Request $request, TripService $trips, SettingService $settings): View
    {
        $found = $trips->find($trip, $request->user());

        return view('print.trip', [
            'trip' => $found, 'company' => $settings->string('company_name'),
            'stops' => DeliveryViewModel::collect($found->deliveries->where('status', '!=', 'cancelled')->values()),
        ]);
    }

    /** Cash book (spec 023, P7): always A4, void rows left out, nothing recorded. */
    public function cashBook(Request $request, CashBookService $book, SettingService $settings): View
    {
        $v = $request->validate(['account' => 'required|integer', 'from' => 'required|date_format:Y-m-d', 'to' => 'required|date_format:Y-m-d|after_or_equal:from']);

        return view('print.cash_book', [
            'book' => $book->forAccount((int) $v['account'], Carbon::parse($v['from']), Carbon::parse($v['to']), $request->user()),
            'company' => $settings->string('company_name'), 'profile' => $this->profile($request),
        ]);
    }

    /** A report (spec 027): always A4, the whole list, nothing recorded. Same permission check as the page. */
    public function report(string $report, Request $request, ReportRegistry $reports, SettingService $settings): View
    {
        $type = $reports->open($report, $request->user());
        $filter = $type->filter($request->string('from')->value(), $request->string('to')->value(), (array) $request->query('f', []), $request->user());
        abort_if($filter === null, 404);

        return view('print.report', [
            'type' => $type, 'filter' => $filter, 'result' => $type->run($filter), 'sort' => $request->string('sort')->value(),
            'company' => $settings->string('company_name'), 'profile' => $this->profile($request), 'by' => $request->user(),
        ]);
    }

    public function test(Request $request): View
    {
        $profile = $this->profile($request);

        return view('print.test', ['doc' => $this->print->testView($profile), 'profile' => $profile]);
    }

    private function profile(Request $request): PrinterProfile
    {
        $id = $request->query('profile');

        return $id === null || $id === '' ? $this->profiles->default() : (ctype_digit((string) $id) ? $this->profiles->find((int) $id) : abort(404));
    }
}
