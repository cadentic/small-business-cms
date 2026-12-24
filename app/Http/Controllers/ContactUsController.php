<?php

namespace App\Http\Controllers;

use App\Mail\notification;
use App\Support\JsonStore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

class ContactUsController extends Controller
{
    public function index()
    {
        return view('contact-us.index');
    }

    public function create()
    {
        return view('contact-us.create');
    }

    public function show(int $ticket_id)
    {
        return view('contact-us.show', compact('ticket_id'));
    }

    public function createPost(Request $request)
    {
        $request->validate([
            'subject' => ['required', 'string', 'max:255'],
            'mail' => ['nullable', 'email', 'max:255'],
        ]);

        $historyPath = JsonStore::publicPath('contact-us-history.json');
        $json = JsonStore::read($historyPath, (object) ['tickets' => []]);
        $tickets = $json->tickets ?? [];

        $id = JsonStore::nextId($tickets, 'ticket_number', 112035689);

        // Never reuse the number of a ticket file that already exists.
        while (is_file(JsonStore::publicPath("tickets/{$id}.json"))) {
            $id++;
        }

        $tickets[] = [
            'ticket_number' => $id,
            'subject' => $request->input('subject'),
            'status' => 'Customer updated',
            'created_date' => now()->format('d/m/Y'),
            'closed_date' => '',
        ];
        $json->tickets = $tickets;
        JsonStore::write($historyPath, $json);

        JsonStore::write(JsonStore::publicPath("tickets/{$id}.json"), [[
            'name' => trim($request->input('firstname').' '.$request->input('lastname')),
            'email' => $request->input('mail'),
            'company' => $request->input('company'),
            'subject' => $request->input('subject'),
            'additional' => $request->input('additional'),
            'details' => $request->input('details'),
            'category' => $request->input('category'),
            'country' => $request->input('country'),
            'files' => $request->input('files', []),
            'replier' => 'client',
        ]]);

        Mail::to(config('cms.support_email'))->send(new notification('New support ticket raised with ticket id '.$id));

        return 'ticket created successfully';
    }

    /**
     * Admin reply to a ticket. Only a ticket file under public/json/tickets can be written.
     */
    public function save_to_json(Request $request)
    {
        $request->validate([
            'to' => ['required', 'string', 'regex:#^/?json/tickets/[0-9]{1,12}\.json$#'],
            'ticket' => ['required', 'array'],
        ]);

        JsonStore::write(public_path(ltrim($request->input('to'), '/')), $request->input('ticket'));

        return 'hi';
    }

    public function update(int $ticket_id, Request $request)
    {
        $path = JsonStore::publicPath("tickets/{$ticket_id}.json");
        abort_unless(is_file($path), 404);

        $json = JsonStore::read($path);
        $json[] = [[
            'assistance' => $request->input('assistance'),
            'informations' => $request->input('informations'),
            'documents' => $request->input('documents'),
            'contacts' => $request->input('contacts'),
            'files' => $request->input('files', []),
            'replier' => 'client',
        ]];
        JsonStore::write($path, $json);

        Mail::to(config('cms.support_email'))->send(new notification('Support ticket with ticket id '.$ticket_id.' updated'));

        return 'ticket updated successfully';
    }
}
