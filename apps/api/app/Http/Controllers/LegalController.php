<?php

namespace App\Http\Controllers;

use App\Support\Consent;
use App\Support\Legal;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Legal pages for visitors and the admin screen, and the cookie banner's consent records. */
class LegalController extends Controller
{
    public function index()
    {
        return response()->json(Legal::published());
    }

    public function show(Request $request, string $slug)
    {
        $version = $request->query('version');
        $doc = Legal::visible($slug, is_numeric($version) ? (int) $version : null);
        abort_unless($doc, 404, 'This page is not published.');

        return response()->json($doc);
    }

    public function admin()
    {
        return response()->json(Legal::all());
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'slug' => ['required', 'string', 'regex:'.Legal::SLUG],
            'title' => ['required', 'string', 'max:150'],
        ]);

        return response()->json(Legal::create($data['slug'], $data['title']), 201);
    }

    public function update(Request $request, string $slug)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'body' => ['present', 'nullable', 'string', 'max:100000'],
            'effective_date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $data['body'] ??= '';

        return response()->json(Legal::saveDraft($slug, $data));
    }

    public function publish(string $slug)
    {
        return response()->json(Legal::publish($slug));
    }

    public function unpublish(string $slug)
    {
        return response()->json(Legal::unpublish($slug));
    }

    /** The cookie banner's choice, kept as proof of consent. */
    public function consent(Request $request)
    {
        $data = $request->validate([
            'id' => ['nullable', 'string', 'regex:/^[a-z0-9]{26}$/'],
            'choices' => ['present', 'array'],
            'choices.*' => ['boolean'],
        ]);

        $row = Consent::record($data['id'] ?? strtolower((string) Str::ulid()), $data['choices'], Legal::publishedVersion('cookies'), $request->ip(), $request->userAgent());

        return response()->json(['id' => $row['id'], 'choices' => $row['choices'], 'policy_version' => $row['policy_version']]);
    }
}
