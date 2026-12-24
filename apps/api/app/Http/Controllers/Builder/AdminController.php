<?php

namespace App\Http\Controllers\Builder;

use App\Builder\MenuBuilder;
use App\Builder\PageBuilder;
use App\Http\Controllers\Controller;
use App\Support\JsonStore;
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
        $waiting = collect($registrations)->flatten(1)->filter(fn ($u) => ($u['validated'] ?? false) !== true);
        $invoices = collect($this->invoiceList());
        $tickets = collect(JsonStore::read(JsonStore::publicPath('contact-us-history.json'), (object) [])->tickets ?? [])
            ->map(fn ($t) => (array) $t);
        $enquiries = collect($this->enquiryList());

        return response()->json([
            'counts' => [
                'pages' => $pages->count(),
                'drafts' => $pages->where('status', 'draft')->count(),
                'sections' => count($this->pages->library()),
                'menus' => count($this->menus->menus()),
                'tickets' => $tickets->count(),
                'open_tickets' => $tickets->filter(fn ($t) => strtolower((string) ($t['status'] ?? '')) !== 'closed')->count(),
                'registrations' => collect($registrations)->flatten(1)->count(),
                'waiting' => $waiting->count(),
                'invoices' => $invoices->count(),
                'products' => count(JsonStore::read(JsonStore::privatePath('product.json'))),
                'enquiries' => $enquiries->count(),
            ],
            'invoice_total' => round($invoices->sum('total'), 2),
            'recent' => [
                'pages' => $pages->sortByDesc('updated_at')->take(5)->values(),
                'tickets' => $tickets->sortByDesc('id')->take(5)->values(),
                'waiting' => $waiting->take(5)->values(),
                'enquiries' => $enquiries->sortByDesc('date')->take(5)->values(),
            ],
        ]);
    }

    /** Sign-ups and whether they are approved (passwords and signatures left out). */
    public function registrations()
    {
        return response()->json($this->registrationLists());
    }

    public function enquiries()
    {
        return response()->json(collect($this->enquiryList())->sortByDesc('date')->values());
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
        $list = fn (string $folder) => collect(JsonStore::read(JsonStore::privatePath("{$folder}/user.json")))
            ->map(fn ($u) => collect((array) $u)->except(['password', 'signature'])->all())->values()->all();

        return ['employee' => $list('employeeregistration'), 'business' => $list('businessregistration')];
    }

    private function enquiryList(): array
    {
        return array_map(fn ($e) => (array) $e, JsonStore::read(JsonStore::privatePath('enquiry.json')));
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
