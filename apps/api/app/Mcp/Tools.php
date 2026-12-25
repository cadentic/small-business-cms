<?php

namespace App\Mcp;

use App\Access\Accounts;
use App\Billing\Billing;
use App\Builder\MenuBuilder;
use App\Builder\PageBuilder;
use App\Security\ApiKeys;
use App\Support\Enquiries;
use App\Support\Notify;
use App\Support\Tickets;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The tools the MCP connector offers. Each tool names the API key scope it needs (null:
 * any valid key), JSON Schema for its arguments (shown to the AI client), Laravel rules
 * that check them on the server, hints for the client (read only, sends email, and so
 * on) and what it does.
 *
 * Limits that keep an AI client (or text that tries to steer it) from doing harm:
 * - page edits change only the working copy; nothing goes live without publish_page,
 *   which needs its own scope;
 * - nothing deletes, uploads files, changes people, roles, keys, money or approvals;
 * - every result is wrapped as untrusted data, cleaned of hidden characters and
 *   scanned for instruction-like text (see App\Security\PromptGuard);
 * - replies and forms sent through the connector may carry only a few links.
 */
final class Tools
{
    private const NAME = '^[A-Za-z0-9_-]{1,80}$';

    public function __construct(private PageBuilder $pages, private MenuBuilder $menus) {}

    /** @return array<string, array> every tool by name */
    public function all(): array
    {
        $page = ['template' => $this->str('Page type folder, for example "main" or "inner"', self::NAME), 'name' => $this->str('Page name', self::NAME)];
        $pageRules = ['template' => ['required', 'string', 'regex:/'.self::NAME.'/'], 'name' => ['required', 'string', 'regex:/'.self::NAME.'/']];

        return [
            'site_info' => [
                'title' => 'Site settings',
                'description' => 'The site\'s name, address, description and organisation details.',
                'scope' => null,
                'read' => true,
                'schema' => [],
                'rules' => [],
                'run' => fn () => ['source' => 'site settings', 'data' => $this->pages->site()],
            ],
            'list_pages' => [
                'title' => 'List pages',
                'description' => 'Pages of the site. Keys with pages.edit also see drafts and pages with unpublished changes.',
                'scope' => null,
                'read' => true,
                'schema' => [],
                'rules' => [],
                'run' => fn ($a, $key) => ['source' => 'page list', 'data' => ApiKeys::allows($key, 'pages.edit') ? $this->pages->pages() : $this->pages->publishedPages()],
            ],
            'get_page' => [
                'title' => 'Read a page',
                'description' => 'One page with its sections. Set draft to true (needs pages.edit) to read the working copy instead of what visitors see.',
                'scope' => null,
                'read' => true,
                'schema' => $page + ['draft' => ['type' => 'boolean', 'description' => 'Read the working copy (needs pages.edit)']],
                'required' => ['template', 'name'],
                'rules' => $pageRules + ['draft' => ['nullable', 'boolean']],
                'run' => function ($a, $key) {
                    if (! empty($a['draft'])) {
                        $this->need($key, 'pages.edit');

                        return ['source' => "page {$a['template']}/{$a['name']} (working copy)", 'data' => $this->pages->readPage($a['template'], $a['name'])];
                    }

                    return ['source' => "page {$a['template']}/{$a['name']}", 'data' => $this->pages->livePage($a['template'], $a['name'])];
                },
            ],
            'search_pages' => [
                'title' => 'Search pages',
                'description' => 'Finds published pages whose text contains the words given.',
                'scope' => null,
                'read' => true,
                'schema' => ['query' => $this->str('Words to look for', null, 200)],
                'required' => ['query'],
                'rules' => ['query' => ['required', 'string', 'min:2', 'max:200']],
                'run' => fn ($a) => ['source' => 'page search results', 'data' => $this->search($a['query'])],
            ],
            'list_menus' => [
                'title' => 'List menus',
                'description' => 'The site\'s menus.',
                'scope' => null,
                'read' => true,
                'schema' => [],
                'rules' => [],
                'run' => fn () => ['source' => 'menu list', 'data' => $this->menus->menus()],
            ],
            'get_menu' => [
                'title' => 'Read a menu',
                'description' => 'One menu with its items and their addresses.',
                'scope' => null,
                'read' => true,
                'schema' => ['menu' => $this->str('Menu id, for example "toolbar"', self::NAME)],
                'required' => ['menu'],
                'rules' => ['menu' => ['required', 'string', 'regex:/'.self::NAME.'/']],
                'run' => fn ($a, $key) => ['source' => "menu {$a['menu']}", 'data' => ApiKeys::allows($key, 'menus.edit') ? $this->menus->read($a['menu']) : $this->menus->resolved($a['menu'])],
            ],

            'create_page' => [
                'title' => 'Create a draft page',
                'description' => 'Makes a new page from its template. It stays a draft until someone publishes it.',
                'scope' => 'pages.edit',
                'schema' => $page + ['title' => $this->str('Page title', null, 200)],
                'required' => ['template', 'name'],
                'rules' => $pageRules + ['title' => ['nullable', 'string', 'max:200']],
                'run' => fn ($a) => ['source' => 'created page', 'data' => $this->pages->createPage($a['template'], $a['name'], $a['title'] ?? null)],
            ],
            'set_page_details' => [
                'title' => 'Change a page\'s title or SEO',
                'description' => 'Changes the working copy\'s title and SEO fields (title, description, image, canonical, noindex, faq). Not live until published.',
                'scope' => 'pages.edit',
                'schema' => $page + ['title' => $this->str('Page title', null, 200), 'seo' => ['type' => 'object', 'description' => 'SEO fields']],
                'required' => ['template', 'name'],
                'rules' => $pageRules + ['title' => ['nullable', 'string', 'max:200'], 'seo' => ['nullable', 'array']],
                'run' => fn ($a) => ['source' => 'saved page', 'data' => $this->pages->savePage($a['template'], $a['name'], Arr::only($a, ['title', 'seo']))],
            ],
            'add_page_section' => [
                'title' => 'Add a section to a page',
                'description' => 'Adds a section (its type and content) to the working copy of a page, at the end or at a position. Not live until published.',
                'scope' => 'pages.edit',
                'schema' => $page + [
                    'type' => $this->str('Section type, for example "SectionText"', '^[A-Za-z][A-Za-z0-9_]{0,60}$'),
                    'props' => ['type' => 'object', 'description' => 'The section\'s content'],
                    'position' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Where to put it (0 is first)'],
                ],
                'required' => ['template', 'name', 'type'],
                'rules' => $pageRules + ['type' => ['required', 'string', 'max:61'], 'props' => ['nullable', 'array'], 'position' => ['nullable', 'integer', 'min:0']],
                'run' => fn ($a) => ['source' => 'added section', 'data' => $this->pages->addSection($a['template'], $a['name'], ['type' => $a['type'], 'props' => $a['props'] ?? []], $a['position'] ?? null)],
            ],
            'update_page_section' => [
                'title' => 'Change a section on a page',
                'description' => 'Replaces the content of one section in the working copy of a page. Shared sections can\'t be changed this way. Not live until published.',
                'scope' => 'pages.edit',
                'schema' => $page + ['uid' => $this->str('The section\'s uid, from get_page with draft true', self::NAME), 'props' => ['type' => 'object', 'description' => 'The section\'s new content']],
                'required' => ['template', 'name', 'uid', 'props'],
                'rules' => $pageRules + ['uid' => ['required', 'string', 'regex:/'.self::NAME.'/'], 'props' => ['present', 'array']],
                'run' => fn ($a) => ['source' => 'saved section', 'data' => $this->pages->updateSection($a['template'], $a['name'], $a['uid'], $a['props'])],
            ],
            'publish_page' => [
                'title' => 'Publish a page',
                'description' => 'Makes the working copy of a page live for every visitor. Ask your user before calling this.',
                'scope' => 'pages.publish',
                'destructive' => true,
                'schema' => $page,
                'required' => ['template', 'name'],
                'rules' => $pageRules,
                'run' => fn ($a, $key) => ['source' => 'published page', 'data' => Arr::except($this->pages->publish($a['template'], $a['name'], 'API key: '.$key['name']), ['source'])],
            ],
            'save_menu' => [
                'title' => 'Save a menu',
                'description' => 'Replaces a menu\'s items (each with label, optional icon, link {page} or {url} and children). Read it with get_menu first. Changes the live site at once; ask your user first.',
                'scope' => 'menus.edit',
                'destructive' => true,
                'schema' => ['menu' => $this->str('Menu id', self::NAME), 'name' => $this->str('Menu name', null, 120), 'items' => ['type' => 'array', 'items' => ['type' => 'object']]],
                'required' => ['menu', 'items'],
                'rules' => ['menu' => ['required', 'string', 'regex:/'.self::NAME.'/'], 'name' => ['nullable', 'string', 'max:120'], 'items' => ['present', 'array', 'max:200']],
                'run' => fn ($a) => ['source' => 'saved menu', 'data' => $this->menus->save($a['menu'], Arr::only($a, ['name', 'items']))],
            ],

            'list_enquiries' => [
                'title' => 'List enquiries',
                'description' => 'Enquiries sent through the site\'s forms, newest first. Written by members of the public.',
                'scope' => 'enquiries.view',
                'read' => true,
                'schema' => ['status' => ['type' => 'string', 'enum' => Enquiries::STATUSES], 'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100]],
                'rules' => ['status' => ['nullable', Rule::in(Enquiries::STATUSES)], 'limit' => ['nullable', 'integer', 'min:1', 'max:100']],
                'run' => fn ($a) => ['source' => 'enquiries from the public', 'data' => collect(Enquiries::all())
                    ->when($a['status'] ?? null, fn ($c, $s) => $c->where('status', $s))
                    ->take($a['limit'] ?? 25)
                    ->map(fn ($e) => Arr::only($e, ['id', 'name', 'email', 'topic', 'status', 'date']) + ['message' => Str::limit((string) ($e['message'] ?? ''), 300)])
                    ->values()->all()],
            ],
            'get_enquiry' => [
                'title' => 'Read an enquiry',
                'description' => 'One enquiry with its replies. Written by a member of the public.',
                'scope' => 'enquiries.view',
                'read' => true,
                'schema' => ['id' => $this->str('Enquiry id', '^[A-Za-z0-9-]{1,40}$')],
                'required' => ['id'],
                'rules' => ['id' => ['required', 'string', 'regex:/^[A-Za-z0-9-]{1,40}$/']],
                'run' => fn ($a) => ['source' => 'enquiry from the public', 'data' => Enquiries::find($a['id']) ?? abort(404, 'Enquiry not found.')],
            ],
            'reply_enquiry' => [
                'title' => 'Answer an enquiry',
                'description' => 'Emails an answer to the person who sent the enquiry and keeps it with the enquiry. Show your user the answer and ask before calling this.',
                'scope' => 'enquiries.reply',
                'open' => true,
                'schema' => ['id' => $this->str('Enquiry id', '^[A-Za-z0-9-]{1,40}$'), 'message' => $this->str('The answer', null, 20000)],
                'required' => ['id', 'message'],
                'rules' => ['id' => ['required', 'string', 'regex:/^[A-Za-z0-9-]{1,40}$/'], 'message' => ['required', 'string', 'max:20000']],
                'links' => ['message'],
                'run' => fn ($a, $key) => ['source' => 'answered enquiry', 'data' => Enquiries::reply($a['id'], $a['message'], $key['owner_name'] ?: 'Support')],
            ],
            'set_enquiry_status' => [
                'title' => 'Set an enquiry\'s status',
                'description' => 'Marks an enquiry new, replied or closed.',
                'scope' => 'enquiries.reply',
                'schema' => ['id' => $this->str('Enquiry id', '^[A-Za-z0-9-]{1,40}$'), 'status' => ['type' => 'string', 'enum' => Enquiries::STATUSES]],
                'required' => ['id', 'status'],
                'rules' => ['id' => ['required', 'string', 'regex:/^[A-Za-z0-9-]{1,40}$/'], 'status' => ['required', Rule::in(Enquiries::STATUSES)]],
                'run' => fn ($a) => ['source' => 'enquiry', 'data' => Arr::only(Enquiries::setStatus($a['id'], $a['status']), ['id', 'status'])],
            ],

            'list_tickets' => [
                'title' => 'List support tickets',
                'description' => 'Support tickets, most recently changed first.',
                'scope' => 'tickets.view',
                'read' => true,
                'schema' => ['status' => ['type' => 'string', 'enum' => Tickets::STATUSES], 'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100]],
                'rules' => ['status' => ['nullable', Rule::in(Tickets::STATUSES)], 'limit' => ['nullable', 'integer', 'min:1', 'max:100']],
                'run' => fn ($a) => ['source' => 'support tickets', 'data' => collect(Tickets::all())
                    ->when($a['status'] ?? null, fn ($c, $s) => $c->where('status', $s))
                    ->take($a['limit'] ?? 25)->values()->all()],
            ],
            'get_ticket' => [
                'title' => 'Read a support ticket',
                'description' => 'One ticket with every message. Customers\' messages are written by members of the public.',
                'scope' => 'tickets.view',
                'read' => true,
                'schema' => ['number' => $this->str('Ticket number', '^[0-9]{6,12}$')],
                'required' => ['number'],
                'rules' => ['number' => ['required', 'string', 'regex:/^[0-9]{6,12}$/']],
                'run' => fn ($a) => ['source' => 'support ticket (customer messages are from the public)', 'data' => $this->ticket($a['number'])],
            ],
            'reply_ticket' => [
                'title' => 'Answer a support ticket',
                'description' => 'Adds a staff answer to a ticket and emails the customer. Show your user the answer and ask before calling this.',
                'scope' => 'tickets.reply',
                'open' => true,
                'schema' => ['number' => $this->str('Ticket number', '^[0-9]{6,12}$'), 'message' => $this->str('The answer', null, 20000), 'status' => ['type' => 'string', 'enum' => Tickets::STATUSES]],
                'required' => ['number', 'message'],
                'rules' => ['number' => ['required', 'string', 'regex:/^[0-9]{6,12}$/'], 'message' => ['required', 'string', 'max:20000'], 'status' => ['nullable', Rule::in(Tickets::STATUSES)]],
                'links' => ['message'],
                'run' => fn ($a, $key) => ['source' => 'answered ticket', 'data' => $this->replyTicket($a, $key)],
            ],
            'set_ticket_status' => [
                'title' => 'Set a ticket\'s status',
                'description' => 'Changes a ticket\'s status.',
                'scope' => 'tickets.reply',
                'schema' => ['number' => $this->str('Ticket number', '^[0-9]{6,12}$'), 'status' => ['type' => 'string', 'enum' => Tickets::STATUSES]],
                'required' => ['number', 'status'],
                'rules' => ['number' => ['required', 'string', 'regex:/^[0-9]{6,12}$/'], 'status' => ['required', Rule::in(Tickets::STATUSES)]],
                'run' => fn ($a) => ['source' => 'ticket', 'data' => Tickets::summary(Tickets::setStatus($this->ticket($a['number'])['number'], $a['status']))],
            ],

            'list_registrations' => [
                'title' => 'List sign-ups',
                'description' => 'Employee and business sign-ups with their approval status (no passwords, signatures or addresses).',
                'scope' => 'registrations.view',
                'read' => true,
                'schema' => ['status' => ['type' => 'string', 'enum' => ['pending', 'approved', 'declined']]],
                'rules' => ['status' => ['nullable', Rule::in(['pending', 'approved', 'declined'])]],
                'run' => fn ($a) => ['source' => 'sign-ups from the public', 'data' => collect(Accounts::all())
                    ->where('kind', '!=', 'staff')
                    ->when($a['status'] ?? null, fn ($c, $s) => $c->where('status', $s))
                    ->map(fn ($u) => Arr::only($u, ['ref', 'kind', 'name', 'email', 'status', 'date', 'businessName']))
                    ->values()->all()],
            ],

            'list_invoices' => [
                'title' => 'List invoices',
                'description' => 'Invoices with their number, customer, status and totals.',
                'scope' => 'invoices.view',
                'read' => true,
                'schema' => ['status' => ['type' => 'string', 'enum' => ['draft', 'issued', 'paid', 'void']]],
                'rules' => ['status' => ['nullable', Rule::in(['draft', 'issued', 'paid', 'void'])]],
                'run' => fn ($a) => ['source' => 'invoices', 'data' => collect(Billing::all())
                    ->when($a['status'] ?? null, fn ($c, $s) => $c->where('status', $s))
                    ->map(fn ($i) => Arr::only($i, ['id', 'number', 'status', 'customer', 'issue_date', 'due_date', 'totals', 'currency']))
                    ->values()->all()],
            ],
            'get_invoice' => [
                'title' => 'Read an invoice',
                'description' => 'One invoice with its lines and totals.',
                'scope' => 'invoices.view',
                'read' => true,
                'schema' => ['id' => $this->str('Invoice id', '^[a-z0-9-]{1,40}$')],
                'required' => ['id'],
                'rules' => ['id' => ['required', 'string', 'regex:/^[a-z0-9-]{1,40}$/']],
                'run' => fn ($a) => ['source' => 'invoice', 'data' => Billing::find($a['id']) ?? abort(404, 'Invoice not found.')],
            ],

            'submit_enquiry' => [
                'title' => 'Send an enquiry',
                'description' => 'Sends an enquiry to the business, as the site\'s enquiry form does. Staff are emailed.',
                'scope' => 'forms.submit',
                'open' => true,
                'schema' => ['name' => $this->str('Sender\'s name', null, 255), 'email' => ['type' => 'string', 'format' => 'email'], 'message' => $this->str('The enquiry', null, 5000), 'topic' => $this->str('Topic', null, 200)],
                'required' => ['name', 'email', 'message'],
                'rules' => ['name' => ['required', 'string', 'max:255'], 'email' => ['required', 'email:rfc', 'max:255'], 'message' => ['required', 'string', 'max:5000'], 'topic' => ['nullable', 'string', 'max:200']],
                'links' => ['message', 'topic', 'name'],
                'run' => fn ($a, $key) => ['source' => 'sent enquiry', 'data' => Arr::only(Enquiries::create(Arr::only($a, ['name', 'email', 'message', 'topic']), $key['name']), ['id', 'name', 'email', 'date'])],
            ],
            'open_ticket' => [
                'title' => 'Open a support ticket',
                'description' => 'Opens a support ticket for someone, as the site\'s support form does. They are emailed a private link to follow it.',
                'scope' => 'forms.submit',
                'open' => true,
                'schema' => ['subject' => $this->str('Subject', null, 255), 'name' => $this->str('Customer\'s name', null, 200), 'email' => ['type' => 'string', 'format' => 'email'], 'details' => $this->str('What they need help with', null, 10000), 'category' => $this->str('Category', null, 100)],
                'required' => ['subject', 'email', 'details'],
                'rules' => ['subject' => ['required', 'string', 'max:255'], 'name' => ['nullable', 'string', 'max:200'], 'email' => ['required', 'email:rfc', 'max:255'], 'details' => ['required', 'string', 'max:10000'], 'category' => ['nullable', 'string', 'max:100']],
                'links' => ['details', 'subject'],
                'run' => function ($a, $key) {
                    $opened = Tickets::open(['subject' => $a['subject'], 'name' => $a['name'] ?? '', 'email' => $a['email'], 'category' => $a['category'] ?? null, 'via' => $key['name']], ['body' => $a['details']]);

                    // The customer's secret link goes only to their email, never back to the client.
                    return ['source' => 'opened ticket', 'data' => ['number' => $opened['ticket']['number'], 'status' => $opened['ticket']['status'], 'emailed_to' => $opened['ticket']['email']]];
                },
            ],
        ];
    }

    /** The tools this key may use, for tools/list. */
    public function forKey(array $key): array
    {
        return array_filter($this->all(), fn ($t) => $t['scope'] === null || ApiKeys::allows($key, $t['scope']));
    }

    /** A tool as MCP clients see it. */
    public static function describe(string $name, array $tool): array
    {
        $schema = ['type' => 'object', 'properties' => (object) $tool['schema'], 'additionalProperties' => false];
        if (! empty($tool['required'])) {
            $schema['required'] = $tool['required'];
        }

        return [
            'name' => $name,
            'title' => $tool['title'],
            'description' => $tool['description'].($tool['scope'] ? " (needs the {$tool['scope']} scope)" : ''),
            'inputSchema' => $schema,
            'annotations' => [
                'title' => $tool['title'],
                'readOnlyHint' => (bool) ($tool['read'] ?? false),
                'destructiveHint' => (bool) ($tool['destructive'] ?? false),
                'idempotentHint' => (bool) ($tool['read'] ?? false),
                'openWorldHint' => (bool) ($tool['open'] ?? false),
            ],
        ];
    }

    private function need(array $key, string $scope): void
    {
        if (! ApiKeys::allows($key, $scope)) {
            throw ValidationException::withMessages(['scope' => "This API key does not have the {$scope} scope."]);
        }
    }

    private function str(string $description, ?string $pattern = null, int $max = 80): array
    {
        return array_filter(['type' => 'string', 'description' => $description, 'pattern' => $pattern, 'maxLength' => $max]);
    }

    private function ticket(string $number): array
    {
        $ticket = Tickets::find($number);
        abort_unless($ticket, 404, 'Ticket not found.');

        // File addresses need a signed-in browser; the client only gets names and sizes.
        $ticket = Tickets::visible($ticket);
        foreach ($ticket['messages'] ?? [] as $i => $m) {
            foreach ($m['files'] ?? [] as $j => $f) {
                unset($ticket['messages'][$i]['files'][$j]['url']);
            }
        }

        return $ticket;
    }

    private function replyTicket(array $a, array $key): array
    {
        $this->ticket($a['number']);
        $ticket = Tickets::addMessage($a['number'], 'staff', $key['owner_name'] ?: 'Support', ['body' => $a['message']], $a['status'] ?? 'answered');

        Notify::person($ticket['email'] ?? null, "New answer on your ticket {$a['number']}", [
            "Subject: {$ticket['subject']}",
            $a['message'],
        ], Tickets::link($ticket), 'View the ticket');

        return Tickets::summary($ticket);
    }

    /** Published pages whose text holds every word of the query. */
    private function search(string $query): array
    {
        $words = array_filter(preg_split('/\s+/', Str::lower($query)));
        $out = [];

        foreach ($this->pages->publishedPages() as $p) {
            $live = $this->pages->livePage($p['template'], $p['name']);
            $text = Str::lower(trim(preg_replace('/\s+/', ' ', strip_tags(implode(' ', array_filter(Arr::flatten($live), 'is_string'))))));

            if ($words && collect($words)->every(fn ($w) => str_contains($text, $w))) {
                $at = max(0, strpos($text, reset($words)) - 60);
                $out[] = ['template' => $p['template'], 'name' => $p['name'], 'title' => $p['title'], 'snippet' => Str::limit(substr($text, $at, 240), 220)];
            }

            if (count($out) >= 20) {
                break;
            }
        }

        return $out;
    }
}
