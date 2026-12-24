<?php

namespace App\Http\Controllers\Builder;

use App\Builder\PageBuilder;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/**
 * JSON API for pages, shared sections and templates.
 * Reads are public (the site renders from them); writes need an admin session.
 */
class PageController extends Controller
{
    public function __construct(private PageBuilder $builder)
    {
    }

    /* site settings */

    public function site()
    {
        return response()->json($this->builder->site());
    }

    public function saveSite(Request $request)
    {
        return response()->json($this->builder->saveSite($request->validate([
            'name' => ['required', 'string', 'max:120'],
            'url' => ['required', 'string', 'max:500'],
            'description' => ['nullable', 'string', 'max:300'],
            'image' => ['nullable', 'string', 'max:500'],
            'locale' => ['nullable', 'string'],
            'twitter' => ['nullable', 'string', 'max:16'],
            'organization' => ['nullable', 'array'],
            'llms' => ['nullable', 'array'],
        ])));
    }

    /* templates */

    public function templates()
    {
        return response()->json($this->builder->templates());
    }

    public function template(string $template)
    {
        return response()->json($this->builder->readTemplate($template));
    }

    public function saveTemplate(Request $request, string $template)
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:120'],
            'sections' => ['present', 'array'],
        ]);

        return response()->json($this->builder->saveTemplate($template, $data));
    }

    /* pages */

    public function index(Request $request)
    {
        $pages = $this->builder->pages();

        if (! $this->isAdmin($request)) {
            $pages = array_values(array_filter($pages, fn ($p) => ($p['status'] ?? 'published') === 'published'));
        }

        return response()->json($pages);
    }

    public function show(Request $request, string $template, string $name)
    {
        // Draft pages are only visible to admins.
        abort_if(! $this->isAdmin($request) && ($this->builder->readPage($template, $name)['status'] ?? 'published') !== 'published', 404);

        return response()->json(match ($request->query('format')) {
            'raw' => $this->builder->readPage($template, $name),
            'legacy' => $this->builder->legacyLayout($template, $name),
            default => $this->builder->resolvedPage($template, $name),
        });
    }

    public function store(Request $request, string $template)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'regex:'.PageBuilder::NAME],
            'title' => ['nullable', 'string', 'max:200'],
        ]);

        return response()->json($this->builder->createPage($template, $data['name'], $data['title'] ?? null), 201);
    }

    public function update(Request $request, string $template, string $name)
    {
        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:200'],
            'status' => ['sometimes', 'in:published,draft'],
            'seo' => ['sometimes', 'array'],
            'sections' => ['sometimes', 'array'],
        ]);

        return response()->json($this->builder->savePage($template, $name, $data));
    }

    public function reorder(Request $request, string $template, string $name)
    {
        $data = $request->validate(['order' => ['required', 'array'], 'order.*' => ['string']]);

        return response()->json($this->builder->reorder($template, $name, $data['order']));
    }

    /* sections on a page */

    public function addSection(Request $request, string $template, string $name)
    {
        $data = $request->validate([
            'type' => ['required_without_all:ref,copy_of', 'string'],
            'props' => ['nullable', 'array'],
            'ref' => ['nullable', 'string'],
            'copy_of' => ['nullable', 'string'],
            'key' => ['nullable', 'string', 'max:80'],
            'position' => ['nullable', 'integer', 'min:0'],
        ]);

        return response()->json($this->builder->addSection($template, $name, $data, $data['position'] ?? null), 201);
    }

    public function updateSection(Request $request, string $template, string $name, string $uid)
    {
        $data = $request->validate(['props' => ['present', 'array']]);

        return response()->json($this->builder->updateSection($template, $name, $uid, $data['props']));
    }

    public function detachSection(string $template, string $name, string $uid)
    {
        return response()->json($this->builder->detachSection($template, $name, $uid));
    }

    public function shareSection(Request $request, string $template, string $name, string $uid)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120']]);

        return response()->json($this->builder->shareSection($template, $name, $uid, $data['name']), 201);
    }

    public function removeSection(string $template, string $name, string $uid)
    {
        $this->builder->removeSection($template, $name, $uid);

        return response()->noContent();
    }

    /* shared section library */

    public function library()
    {
        return response()->json($this->builder->library());
    }

    public function storeLibrary(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', 'string', 'regex:'.PageBuilder::TYPE],
            'props' => ['present', 'array'],
        ]);

        return response()->json($this->builder->addLibrarySection($data['name'], $data['type'], $data['props']), 201);
    }

    public function updateLibrary(Request $request, string $section)
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'props' => ['sometimes', 'array'],
        ]);

        return response()->json($this->builder->updateLibrarySection($section, $data));
    }

    public function usage(string $section)
    {
        $this->builder->librarySection($section);

        return response()->json($this->builder->pagesUsing($section));
    }

    public function destroyLibrary(string $section)
    {
        $this->builder->deleteLibrarySection($section);

        return response()->noContent();
    }

    private function isAdmin(Request $request): bool
    {
        return $request->hasSession() && $request->session()->get('role') === 'admin';
    }
}
