<?php

namespace App\Http\Controllers;

use App\Domain\CreditNotes\CreditNoteService;
use App\Domain\Invoices\InvoiceService;
use App\Domain\Payments\PaymentService;
use App\Domain\Printing\PrinterProfileService;
use App\Domain\Printing\PrintService;
use App\Models\Invoice;
use App\Models\PrinterProfile;
use Illuminate\Http\Request;
use Illuminate\Contracts\View\View;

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
