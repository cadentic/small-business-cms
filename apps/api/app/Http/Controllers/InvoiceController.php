<?php

namespace App\Http\Controllers;

use App\Access\Access;
use App\Support\JsonStore;
use Illuminate\Http\Request;

class InvoiceController extends Controller
{
    /** Every invoice for staff who may see them all; otherwise only the customer's own. */
    public function index()
    {
        $invoices = JsonStore::readArray(JsonStore::privatePath('invoice.json'));

        if (! Access::can('invoices.view')) {
            abort_unless(Access::can('own.invoices'), 403);
            $invoices = array_values(array_filter($invoices, fn ($i) => Access::owns($i)));
        }

        return response()->json($invoices);
    }

    public function invoiceCreate(Request $request)
    {
        $request->validate(['data' => ['required', 'array']]);

        $path = JsonStore::privatePath('invoice.json');
        $json = JsonStore::read($path);
        $json[] = $request->input('data');
        JsonStore::write($path, $json);

        return response()->json($request->input('data'));
    }
}
