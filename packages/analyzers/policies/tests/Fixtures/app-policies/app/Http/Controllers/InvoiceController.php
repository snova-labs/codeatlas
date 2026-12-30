<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Invoice;
use Illuminate\Support\Facades\Gate;

class InvoiceController extends Controller
{
    /**
     * Reads a boolean and never throws. Every check that reaches the
     * invoice policy is written this way.
     */
    public function show(Invoice $invoice)
    {
        if (! Gate::allows('view', $invoice)) {
            return response()->json([], 403);
        }

        return response()->json($invoice);
    }

    public function download(Invoice $invoice)
    {
        return Gate::any(['view', 'download'], $invoice)
            ? response()->download('invoice.pdf')
            : response()->noContent();
    }
}
