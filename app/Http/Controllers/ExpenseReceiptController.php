<?php

namespace App\Http\Controllers;

use App\Domain\Expenses\ExpenseService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExpenseReceiptController extends Controller
{
    public function __invoke(string $expense, Request $request, ExpenseService $expenses): StreamedResponse
    {
        $e = $expenses->find($expense, $request->user()); // 403 without expense.view, 404 unknown
        $disk = Storage::disk('local');
        abort_unless($e->receipt_path && $disk->exists($e->receipt_path), 404);

        return $disk->response(
            $e->receipt_path,
            $e->expense_no.'.'.pathinfo($e->receipt_path, PATHINFO_EXTENSION),
            ['X-Content-Type-Options' => 'nosniff'],
        );
    }
}
