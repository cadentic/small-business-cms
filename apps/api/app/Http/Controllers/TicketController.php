<?php

namespace App\Http\Controllers;

use App\Access\Access;
use App\Support\Notify;
use App\Support\Tickets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Support tickets. Customers see their own tickets, guests see a ticket with its secret
 * link, and staff with "tickets.view" see them all. Every reply is added on the server
 * as one new message, so a ticket's history can't be overwritten.
 */
class TicketController extends Controller
{
    public function index(Request $request)
    {
        $tickets = Tickets::all();

        if (! Access::can('tickets.view')) {
            abort_unless(Access::can('own.tickets'), 403);
            $tickets = array_values(array_filter($tickets, fn ($t) => Access::owns($t)));
        }

        return response()->json($tickets);
    }

    public function show(Request $request, string $number)
    {
        return response()->json(Tickets::visible($this->ticket($request, $number)));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:255'],
            'firstname' => ['nullable', 'string', 'max:100'],
            'lastname' => ['nullable', 'string', 'max:100'],
            'mail' => ['nullable', 'email', 'max:255'],
            'company' => ['nullable', 'string', 'max:200'],
            'category' => ['nullable', 'string', 'max:100'],
            'country' => ['nullable', 'string', 'max:100'],
            'details' => ['nullable', 'string', 'max:10000'],
            'additional' => ['nullable', 'string', 'max:10000'],
        ] + Tickets::fileRules());

        $account = Access::account();
        $email = $account['email'] ?? ($data['mail'] ?? null);
        abort_if(! $email, 422, 'Enter your email address so we can answer you.');

        ['ticket' => $ticket, 'token' => $token] = Tickets::create([
            'subject' => $data['subject'],
            'name' => trim(($data['firstname'] ?? '').' '.($data['lastname'] ?? '')) ?: ($account['name'] ?? ''),
            'email' => $email,
            'company' => $data['company'] ?? null,
            'category' => $data['category'] ?? null,
            'country' => $data['country'] ?? null,
            'owner' => ($account && $account['kind'] !== 'staff') ? $account['ref'] ?? "{$account['kind']}:{$account['id']}" : null,
        ], [
            'body' => $data['details'] ?? '',
            'additional' => $data['additional'] ?? null,
        ]);

        if ($request->hasFile('files')) {
            $ticket = Tickets::attachToFirst($ticket['number'], Tickets::storeFiles($ticket['number'], (array) $request->file('files')));
        }

        $link = Tickets::link($ticket);

        Notify::staff('tickets.reply', "New support ticket {$ticket['number']}", [
            "From: {$ticket['name']} <{$ticket['email']}>",
            "Subject: {$ticket['subject']}",
        ], Notify::url("/builder/tickets?open={$ticket['number']}"), 'Open the ticket');

        Notify::person($ticket['email'], "We received your ticket {$ticket['number']}", [
            "Subject: {$ticket['subject']}",
            'Keep this email: the link below lets you read our answers and reply.',
        ], $link, 'View your ticket');

        return response()->json(['number' => $ticket['number'], 'token' => $token, 'link' => $link], 201);
    }

    /** A customer's message on their own ticket (or a guest's, with the ticket's secret link). */
    public function update(Request $request, string $number)
    {
        $ticket = $this->ticket($request, $number);
        $data = $request->validate([
            'message' => ['nullable', 'string', 'max:10000'],
            'assistance' => ['nullable', 'string', 'max:10000'],
            'informations' => ['nullable', 'string', 'max:10000'],
            'documents' => ['nullable', 'string', 'max:10000'],
            'contacts' => ['nullable', 'string', 'max:10000'],
        ] + Tickets::fileRules());

        $body = trim(implode("\n\n", array_filter([$data['message'] ?? null, $data['assistance'] ?? null, $data['informations'] ?? null, $data['documents'] ?? null, $data['contacts'] ?? null])));
        abort_if($body === '' && ! $request->hasFile('files'), 422, 'Write a message first.');

        $files = $request->hasFile('files') ? Tickets::storeFiles($number, (array) $request->file('files')) : [];
        $ticket = Tickets::addMessage($number, 'customer', $ticket['name'] ?? '', array_filter(['body' => $body, 'files' => $files]) + ['body' => '']);

        Notify::staff('tickets.reply', "Ticket {$number} has a new message", ["Subject: {$ticket['subject']}"], Notify::url("/builder/tickets?open={$number}"), 'Open the ticket');

        return response()->json(Tickets::visible($ticket));
    }

    /** Staff reply. The customer gets an email with a link back to the ticket. */
    public function reply(Request $request, string $number)
    {
        abort_unless(Tickets::find($number), 404);
        $data = $request->validate([
            'message' => ['required', 'string', 'max:20000'],
            'status' => ['nullable', Rule::in(Tickets::STATUSES)],
        ] + Tickets::fileRules());

        $staff = Access::account();
        $files = $request->hasFile('files') ? Tickets::storeFiles($number, (array) $request->file('files')) : [];
        $ticket = Tickets::addMessage($number, 'staff', $staff['name'] ?: 'Support', array_filter(['body' => $data['message'], 'files' => $files]), $data['status'] ?? 'answered');

        Notify::person($ticket['email'] ?? null, "New answer on your ticket {$number}", [
            "Subject: {$ticket['subject']}",
            $data['message'],
        ], Tickets::link($ticket), 'View the ticket');

        return response()->json(Tickets::visible($ticket));
    }

    public function status(Request $request, string $number)
    {
        abort_unless(Tickets::find($number), 404);
        $data = $request->validate(['status' => ['required', Rule::in(Tickets::STATUSES)]]);

        return response()->json(Tickets::visible(Tickets::setStatus($number, $data['status'])));
    }

    /** Downloads a file attached to a ticket, for whoever may read the ticket. */
    public function file(Request $request, string $number, string $file)
    {
        $ticket = $this->ticket($request, $number);
        $found = Tickets::file($ticket, $file);
        abort_unless($found, 404);

        // Always a download, never shown in the page, so an uploaded file can't run as part of the site.
        return response()->download($found['path'], $found['name'], [
            'Content-Type' => $found['type'],
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function ticket(Request $request, string $number): array
    {
        $ticket = Tickets::find($number);
        abort_unless($ticket, 404);

        $allowed = Gate::allows('ticket.view', [$ticket]) || Tickets::tokenMatches($ticket, $request->query('token', $request->input('token')));
        // Same answer as a missing ticket, so numbers can't be probed.
        abort_unless($allowed, 404);

        return $ticket;
    }
}
