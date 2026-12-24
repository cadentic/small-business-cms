<?php

namespace App\Http\Controllers;

use App\Access\Access;
use App\Support\JsonStore;
use App\Support\Notify;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Enquiries from the enquiry form and the pages' contact forms. Staff are told by email,
 * can answer from the admin screens (the answer is emailed and kept) and set a status.
 */
class EnquiryController extends Controller
{
    public const STATUSES = ['new', 'replied', 'closed'];

    private function path(): string
    {
        return JsonStore::privatePath('enquiry.json');
    }

    public function post(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'message' => ['required', 'string', 'max:5000'],
            'topic' => ['nullable', 'string', 'max:200'],
        ]);

        $enquiry = JsonStore::append($this->path(), [
            'id' => JsonStore::id(),
            'name' => $data['name'],
            'email' => $data['email'],
            'message' => $data['message'],
            'topic' => $data['topic'] ?? null,
            'status' => 'new',
            'date' => now()->format('Y-m-d H:i:s'),
            'replies' => [],
        ]);

        Notify::staff('enquiries.reply', 'New enquiry from '.$data['name'], array_filter([
            "From: {$data['name']} <{$data['email']}>",
            ($data['topic'] ?? null) ? "Topic: {$data['topic']}" : null,
            $data['message'],
        ]), Notify::url('/builder/enquiries'), 'Open enquiries');

        return response()->json(collect($enquiry)->only(['name', 'email', 'message', 'date']));
    }

    public function index()
    {
        return response()->json(collect(JsonStore::readArray($this->path()))->map(fn ($e, $i) => $e + ['id' => "legacy-{$i}", 'status' => 'new', 'replies' => []])->sortByDesc('date')->values());
    }

    public function reply(Request $request, string $id)
    {
        $data = $request->validate(['message' => ['required', 'string', 'max:20000']]);
        $staff = Access::account();

        $enquiry = $this->change($id, function (array $e) use ($data, $staff) {
            $e['replies'][] = ['id' => JsonStore::id(), 'author' => $staff['name'] ?: 'Support', 'body' => $data['message'], 'at' => now()->toIso8601String()];
            $e['status'] = 'replied';

            return $e;
        });

        Notify::person($enquiry['email'] ?? null, 'Re: your enquiry', [
            'Hello '.($enquiry['name'] ?? '').',',
            $data['message'],
            'Your message: '.($enquiry['message'] ?? ''),
        ]);

        return response()->json($enquiry);
    }

    public function status(Request $request, string $id)
    {
        $data = $request->validate(['status' => ['required', Rule::in(self::STATUSES)]]);

        return response()->json($this->change($id, fn (array $e) => ['status' => $data['status']] + $e));
    }

    private function change(string $id, callable $fn): array
    {
        $found = JsonStore::update($this->path(), function (array $list) use ($id, $fn) {
            $found = null;
            foreach ($list as $i => $e) {
                // Enquiries saved before ids existed are found by their position.
                if ((string) ($e['id'] ?? "legacy-{$i}") === $id) {
                    $list[$i] = $found = $fn($e + ['id' => $id, 'replies' => []]);
                }
            }

            return [$list, $found];
        }, returnPair: true);

        abort_unless($found, 404);

        return $found;
    }
}
