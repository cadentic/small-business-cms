<?php

namespace App\Http\Controllers;

use App\Access\Access;
use App\Access\Accounts;
use App\Billing\Billing;
use App\Billing\Money;
use App\Support\Notify;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Invoices are issued by staff with "invoices.manage" to customers. Customers see their own
 * invoices once issued; staff with "invoices.view" see them all.
 */
class InvoiceController extends Controller
{
    public function index()
    {
        $invoices = Billing::all();

        if (! Access::can('invoices.view')) {
            abort_unless(Access::can('own.invoices'), 403);
            $invoices = array_values(array_filter($invoices, fn ($i) => $i['status'] !== 'draft' && Access::owns($i)));
        }

        return response()->json(array_map(fn ($i) => collect($i)->only(['id', 'number', 'status', 'customer', 'issue_date', 'due_date', 'totals', 'currency', 'created_at'])->all(), $invoices));
    }

    public function show(string $invoice)
    {
        return response()->json($this->visible($invoice));
    }

    public function pdf(string $invoice)
    {
        $data = $this->visible($invoice);
        $seller = $data['seller'] ?? Billing::seller();
        $name = str_replace('/', '-', $data['number'] ?? 'draft-'.$data['id']).'.pdf';

        return Pdf::loadView('pdf.invoice', ['invoice' => $data, 'seller' => $seller, 'money' => fn ($v) => Money::format((float) $v)])
            ->setPaper('a4')
            ->download($name);
    }

    public function store(Request $request)
    {
        return response()->json(Billing::saveDraft(null, $this->input($request), Access::account()['email'] ?? null), 201);
    }

    public function update(Request $request, string $invoice)
    {
        return response()->json(Billing::saveDraft($invoice, $this->input($request), Access::account()['email'] ?? null));
    }

    public function destroy(string $invoice)
    {
        Billing::deleteDraft($invoice);

        return response()->noContent();
    }

    public function issue(string $invoice)
    {
        return response()->json(Billing::issue($invoice, Access::account()['email'] ?? null));
    }

    public function paid(Request $request, string $invoice)
    {
        $data = $request->validate([
            'date' => ['nullable', 'date'],
            'method' => ['nullable', 'string', 'max:60'],
            'reference' => ['nullable', 'string', 'max:120'],
        ]);

        return response()->json(Billing::markPaid($invoice, $data, Access::account()['email'] ?? null));
    }

    public function void(Request $request, string $invoice)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:300']]);

        return response()->json(Billing::void($invoice, $data['reason'], Access::account()['email'] ?? null));
    }

    /** Emails the PDF to the customer. */
    public function email(string $invoice)
    {
        $data = Billing::find($invoice);
        abort_unless($data, 404);
        abort_if($data['status'] === 'draft', 422, 'Issue the invoice before sending it.');
        abort_if(! filter_var($data['customer']['email'] ?? '', FILTER_VALIDATE_EMAIL), 422, 'The customer has no email address on this invoice.');

        $seller = $data['seller'] ?? Billing::seller();
        $file = tempnam(sys_get_temp_dir(), 'inv').'.pdf';
        Pdf::loadView('pdf.invoice', ['invoice' => $data, 'seller' => $seller, 'money' => fn ($v) => Money::format((float) $v)])->setPaper('a4')->save($file);

        Notify::person($data['customer']['email'], "Invoice {$data['number']} from {$seller['business_name']}", [
            'Hello '.$data['customer']['name'].',',
            "Please find invoice {$data['number']} for ".Money::format($data['totals']['total']).' attached.',
            $data['due_date'] ? "It is due on {$data['due_date']}." : '',
        ], Notify::url('/invoices/'.$data['id']), 'View the invoice', $file, str_replace('/', '-', $data['number']).'.pdf');
        @unlink($file);

        return response()->json(['sent_to' => $data['customer']['email']]);
    }

    /* billing details and products */

    public function seller()
    {
        return response()->json(Billing::seller());
    }

    public function saveSeller(Request $request)
    {
        $request->validate(array_fill_keys(Billing::SELLER_FIELDS, ['nullable', 'string', 'max:2000']));

        return response()->json(Billing::saveSeller($request->only(Billing::SELLER_FIELDS)));
    }

    public function products()
    {
        return response()->json(Billing::products());
    }

    public function saveProduct(Request $request, ?string $product = null)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'hsn_sac' => ['nullable', 'string', 'max:12', 'regex:/^[0-9]*$/'],
            'unit_price' => ['required', 'numeric', 'min:0'],
            'gst_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'unit' => ['nullable', 'string', 'max:20'],
        ]);

        return response()->json(Billing::saveProduct($product, $data), $product ? 200 : 201);
    }

    public function deleteProduct(string $product)
    {
        Billing::deleteProduct($product);

        return response()->noContent();
    }

    /** Customer accounts that invoices can be addressed to. */
    public function customers()
    {
        return response()->json(collect(Accounts::all())
            ->where('kind', '!=', 'staff')
            ->map(fn ($a) => collect($a)->only(['ref', 'kind', 'name', 'email', 'businessName', 'taxNumber', 'street', 'city', 'country', 'pin'])->all())
            ->values());
    }

    private function visible(string $id): array
    {
        $invoice = Billing::find($id);
        abort_unless($invoice, 404);

        // Customers never see drafts; anyone else's invoice answers as missing.
        $allowed = Gate::allows('invoice.view', [$invoice]) && ($invoice['status'] !== 'draft' || Access::can('invoices.view'));
        abort_unless($allowed, 404);

        return $invoice;
    }

    private function input(Request $request): array
    {
        return $request->validate([
            'customer' => ['required', 'array'],
            'customer.ref' => ['nullable', 'string', 'max:300'],
            'customer.name' => ['nullable', 'string', 'max:200'],
            'customer.email' => ['nullable', 'email', 'max:255'],
            'customer.gstin' => ['nullable', 'string', 'max:15'],
            'customer.address' => ['nullable', 'string', 'max:1000'],
            'customer.state' => ['nullable', 'string', 'max:60'],
            'customer.state_code' => ['nullable', 'string', 'regex:/^\d{2}$/'],
            'place_of_supply' => ['nullable', 'string', 'regex:/^\d{2}$/'],
            'issue_date' => ['nullable', 'date'],
            'due_date' => ['nullable', 'date'],
            'items' => ['present', 'array', 'max:200'],
            'items.*.description' => ['nullable', 'string', 'max:500'],
            'items.*.hsn_sac' => ['nullable', 'string', 'max:12'],
            'items.*.quantity' => ['nullable', 'numeric'],
            'items.*.unit' => ['nullable', 'string', 'max:20'],
            'items.*.unit_price' => ['nullable', 'numeric'],
            'items.*.gst_rate' => ['nullable', 'numeric'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'terms' => ['nullable', 'string', 'max:4000'],
        ]);
    }
}
