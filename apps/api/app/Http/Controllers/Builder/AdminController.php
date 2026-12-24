<?php

namespace App\Http\Controllers\Builder;

use App\Access\Access;
use App\Access\Accounts;
use App\Builder\MenuBuilder;
use App\Builder\PageBuilder;
use App\Http\Controllers\Controller;
use App\Support\JsonStore;
use App\Support\Tickets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;

/**
 * Admin dashboard data, read from the same JSON files the rest of the app writes.
 */
class AdminController extends Controller
{
    /** Folder under public/ that builder uploads go into. */
    private const MEDIA_DIR = 'uploads';

    public function __construct(private PageBuilder $pages, private MenuBuilder $menus) {}

    public function dashboard()
    {
        $pages = collect($this->pages->pages());
        $registrations = $this->registrationLists();
        $waiting = collect($registrations)->flatten(1)->filter(fn ($u) => ($u['status'] ?? 'pending') === 'pending');
        $invoices = collect($this->invoiceList());
        $tickets = collect(Tickets::all());
        $enquiries = collect($this->enquiryList());
        $can = fn (string $p) => Access::can($p);

        return response()->json([
            'counts' => [
                'pages' => $pages->count(),
                'drafts' => $pages->where('status', 'draft')->count(),
                'sections' => count($this->pages->library()),
                'menus' => count($this->menus->menus()),
                'tickets' => $tickets->count(),
                'open_tickets' => $tickets->where('status', '!=', 'closed')->count(),
                'registrations' => collect($registrations)->flatten(1)->count(),
                'waiting' => $waiting->count(),
                'invoices' => $invoices->count(),
                'products' => count(JsonStore::read(JsonStore::privatePath('product.json'))),
                'enquiries' => $enquiries->count(),
                'new_enquiries' => $enquiries->where('status', 'new')->count(),
            ],
            'invoice_total' => $can('invoices.view') ? round($invoices->sum('total'), 2) : null,
            // Each list only for staff who may open it.
            'recent' => [
                'pages' => $can('pages.edit') ? $pages->sortByDesc('updated_at')->take(5)->values() : [],
                'tickets' => $can('tickets.view') ? $tickets->take(5)->values() : [],
                'waiting' => $can('registrations.view') ? $waiting->take(5)->values() : [],
                'enquiries' => $can('enquiries.view') ? $enquiries->sortByDesc('date')->take(5)->values() : [],
            ],
        ]);
    }

    /** Sign-ups and whether they are approved (passwords and signatures left out). */
    public function registrations()
    {
        return response()->json($this->registrationLists());
    }

    public function transactions()
    {
        return response()->json(JsonStore::read(JsonStore::privatePath('transaction_history.json')));
    }

    /** Images and videos uploaded for pages, newest first. */
    public function media()
    {
        $dir = public_path(self::MEDIA_DIR);

        return response()->json(collect(File::isDirectory($dir) ? File::files($dir) : [])
            ->sortByDesc(fn ($f) => $f->getMTime())
            ->map(fn ($f) => ['name' => $f->getFilename(), 'url' => '/'.self::MEDIA_DIR.'/'.$f->getFilename(), 'size' => $f->getSize()])
            ->values());
    }

    public function upload(Request $request)
    {
        $request->validate(['file' => ['required', 'file', 'max:51200']]);

        $name = $this->storeUpload($request->file('file'), self::MEDIA_DIR);

        return response()->json(['name' => $name, 'url' => '/'.self::MEDIA_DIR.'/'.$name], 201);
    }

    private function registrationLists(): array
    {
        $all = collect(Accounts::all());
        $list = fn (string $kind) => $all->where('kind', $kind)->map(fn ($a) => $a + ['validated' => $a['status'] === 'approved'])->values()->all();

        return ['employee' => $list('employee'), 'business' => $list('business')];
    }

    private function enquiryList(): array
    {
        return collect(JsonStore::readArray(JsonStore::privatePath('enquiry.json')))->map(fn ($e, $i) => $e + ['id' => "legacy-{$i}", 'status' => 'new'])->all();
    }

    /** Each invoice with its total (the form saves total_amount; older ones only have line totals). */
    private function invoiceList(): array
    {
        return array_map(function ($invoice) {
            $invoice = json_decode(json_encode($invoice), true) ?: [];
            $items = is_array($invoice['items'] ?? null) ? $invoice['items'] : [];
            $total = $invoice['total_amount'] ?? collect($items)->sum(fn ($i) => (float) ($i['total'] ?? 0));

            return $invoice + ['total' => (float) $total];
        }, JsonStore::read(JsonStore::privatePath('invoice.json')));
    }
}
