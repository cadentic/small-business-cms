<?php

namespace App\Http\Controllers\Builder;

use App\Access\Access;
use App\Builder\PageBuilder;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/**
 * JSON API for pages, shared sections and templates.
 * Visitors only ever get published pages; editors work on a working copy and publish it.
 */
class PageController extends Controller
{
    public function __construct(private PageBuilder $builder) {}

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
        return response()->json($this->isAdmin($request) && ! $request->boolean('live')
            ? $this->builder->pages()
            : $this->builder->publishedPages());
    }

    /**
     * format=raw: the editor's working copy. preview=1: the working copy as it would look
     * once published. Otherwise the published page, which is all visitors can read.
     */
    public function show(Request $request, string $template, string $name)
    {
        $editor = $this->isAdmin($request);

        if ($request->query('format') === 'raw') {
            abort_unless($editor, 404);

            return response()->json($this->builder->readPage($template, $name) + ['revision' => 0, 'status' => $this->builder->statusOf($template, $name)]);
        }

        if ($editor && $request->boolean('preview')) {
            return response()->json($this->builder->resolvedPage($template, $name) + ['status' => $this->builder->statusOf($template, $name)]);
        }

        return response()->json($this->builder->livePage($template, $name));
    }

    /* publishing and history */

    public function publish(string $template, string $name)
    {
        return response()->json($this->builder->publish($template, $name, Access::account()['email'] ?? null));
    }

    public function unpublish(string $template, string $name)
    {
        $this->builder->unpublish($template, $name);

        return response()->json(['status' => 'draft']);
    }

    public function history(string $template, string $name)
    {
        return response()->json($this->builder->history($template, $name));
    }

    public function restore(Request $request, string $template, string $name, string $version)
    {
        $this->builder->expectRevision($request->input('revision'));

        return response()->json($this->builder->restore($template, $name, $version));
    }

    public function discard(Request $request, string $template, string $name)
    {
        $this->builder->expectRevision($request->input('revision'));

        return response()->json($this->builder->discard($template, $name));
    }

    public function publishUsing(string $section)
    {
        $this->builder->librarySection($section);

        return response()->json($this->builder->publishUsing($section, Access::account()['email'] ?? null));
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
        $this->builder->expectRevision($request->input('revision'));
        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:200'],
            'seo' => ['sometimes', 'array'],
            'sections' => ['sometimes', 'array'],
        ]);

        return response()->json($this->builder->savePage($template, $name, $data));
    }

    public function reorder(Request $request, string $template, string $name)
    {
        $this->builder->expectRevision($request->input('revision'));
        $data = $request->validate(['order' => ['required', 'array'], 'order.*' => ['string']]);

        return response()->json($this->builder->reorder($template, $name, $data['order']));
    }

    /* sections on a page */

    public function addSection(Request $request, string $template, string $name)
    {
        $this->builder->expectRevision($request->input('revision'));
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
        $this->builder->expectRevision($request->input('revision'));
        $data = $request->validate(['props' => ['present', 'array']]);

        return response()->json($this->builder->updateSection($template, $name, $uid, $data['props']));
    }

    public function detachSection(Request $request, string $template, string $name, string $uid)
    {
        $this->builder->expectRevision($request->input('revision'));

        return response()->json($this->builder->detachSection($template, $name, $uid));
    }

    public function shareSection(Request $request, string $template, string $name, string $uid)
    {
        $this->builder->expectRevision($request->input('revision'));
        $data = $request->validate(['name' => ['required', 'string', 'max:120']]);

        return response()->json($this->builder->shareSection($template, $name, $uid, $data['name']), 201);
    }

    public function removeSection(Request $request, string $template, string $name, string $uid)
    {
        $this->builder->expectRevision($request->input('revision'));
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

        $saved = $this->builder->updateLibrarySection($section, $data);

        // The change shows on the site once each page using it is published again.
        return response()->json($saved + ['pages' => array_map(
            fn ($p) => $p + ['status' => $this->builder->statusOf($p['template'], $p['name'])],
            $this->builder->pagesUsing($section),
        )]);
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
        return Access::can('pages.edit', $request);
    }
}
