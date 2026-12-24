<?php

namespace App\Builder;

use App\Support\JsonStore;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Pages, reusable sections and templates, kept as JSON files in public/json/builder.
 *
 * A page's "sections" array is its order on screen. A section either holds its own
 * content ({uid, type, key?, props}) or links to a shared library section ({uid, ref}).
 */
class PageBuilder
{
    public const NAME = '/^[A-Za-z0-9_-]{1,80}$/';

    public const TYPE = '/^[A-Za-z0-9._-]{1,100}$/';

    private bool $legacyExport = true;

    /** Runs the callback without rewriting the current site's page files (used by imports). */
    public function withoutLegacyExport(callable $callback): mixed
    {
        $this->legacyExport = false;

        try {
            return $callback($this);
        } finally {
            $this->legacyExport = true;
        }
    }

    public function root(string $path = ''): string
    {
        return public_path('json/builder'.($path === '' ? '' : '/'.ltrim($path, '/')));
    }

    /* ---------------------------------------------------------------- templates */

    public function templates(): array
    {
        return collect(File::glob($this->root('templates/*.json')))
            ->map(fn ($file) => $this->readTemplate(basename($file, '.json')))
            ->map(fn ($t) => ['id' => $t['id'], 'name' => $t['name'], 'sections' => count($t['sections'])])
            ->values()->all();
    }

    public function readTemplate(string $id): array
    {
        $this->assertName($id, 'template');
        $data = $this->read($this->root("templates/{$id}.json"));
        abort_if($data === null, 404, 'Template not found.');

        return $data;
    }

    public function saveTemplate(string $id, array $template): array
    {
        $this->assertName($id, 'template');

        $template = [
            'id' => $id,
            'name' => (string) ($template['name'] ?? $id),
            'sections' => $this->normaliseSections($template['sections'] ?? []),
        ];

        JsonStore::writePretty($this->root("templates/{$id}.json"), $template);

        return $template;
    }

    /* ---------------------------------------------------------------- library */

    public function library(): array
    {
        return $this->read($this->root('sections.json')) ?? [];
    }

    public function librarySection(string $id): array
    {
        foreach ($this->library() as $section) {
            if ($section['id'] === $id) {
                return $section;
            }
        }

        abort(404, 'Shared section not found.');
    }

    public function addLibrarySection(string $name, string $type, array $props, ?string $id = null): array
    {
        $this->assertType($type);
        $library = $this->library();
        $id ??= Str::slug($name, '_') ?: 'section';
        $base = $id;
        $n = 2;

        while (collect($library)->contains('id', $id)) {
            $id = $base.'_'.$n++;
        }

        $this->assertName($id, 'section');

        $section = ['id' => $id, 'name' => $name, 'type' => $type, 'props' => $props, 'updated_at' => now()->toIso8601String()];
        $library[] = $section;
        $this->writeLibrary($library);

        return $section;
    }

    /** Editing a shared section changes every page that links to it. */
    public function updateLibrarySection(string $id, array $changes): array
    {
        $library = $this->library();
        $found = null;

        foreach ($library as $i => $section) {
            if ($section['id'] === $id) {
                $library[$i]['name'] = (string) ($changes['name'] ?? $section['name']);
                $library[$i]['props'] = $changes['props'] ?? $section['props'];
                $library[$i]['updated_at'] = now()->toIso8601String();
                $found = $library[$i];
            }
        }

        abort_if($found === null, 404, 'Shared section not found.');
        $this->writeLibrary($library);

        foreach ($this->pagesUsing($id) as $page) {
            $this->exportLegacy($page['template'], $page['name']);
        }

        return $found;
    }

    public function deleteLibrarySection(string $id): void
    {
        $users = $this->pagesUsing($id);

        if ($users !== []) {
            throw ValidationException::withMessages([
                'section' => 'This section is still used on: '.collect($users)->map(fn ($p) => $p['template'].'/'.$p['name'])->implode(', '),
            ]);
        }

        $this->writeLibrary(array_values(array_filter($this->library(), fn ($s) => $s['id'] !== $id)));
    }

    /** @return list<array{template: string, name: string}> */
    public function pagesUsing(string $id): array
    {
        return collect($this->pages())
            ->filter(fn ($p) => collect($this->readPage($p['template'], $p['name'])['sections'])->contains('ref', $id))
            ->map(fn ($p) => ['template' => $p['template'], 'name' => $p['name']])
            ->values()->all();
    }

    /* ---------------------------------------------------------------- pages */

    public function pages(): array
    {
        return collect(File::glob($this->root('pages/*/*.json')))
            ->map(function ($file) {
                $page = $this->read($file);

                return [
                    'template' => basename(dirname($file)),
                    'name' => basename($file, '.json'),
                    'title' => $page['title'] ?? '',
                    'status' => $page['status'] ?? 'published',
                    'updated_at' => $page['updated_at'] ?? null,
                ];
            })
            ->values()->all();
    }

    public function exists(string $template, string $name): bool
    {
        return is_file($this->pagePath($template, $name));
    }

    public function readPage(string $template, string $name): array
    {
        $page = $this->read($this->pagePath($template, $name));
        abort_if($page === null, 404, 'Page not found.');

        return $page;
    }

    /** The page with linked sections filled in from the library, ready to render. */
    public function resolvedPage(string $template, string $name): array
    {
        $page = $this->readPage($template, $name);
        $library = collect($this->library())->keyBy('id');

        $page['sections'] = collect($page['sections'])->map(function ($section) use ($library) {
            if (! isset($section['ref'])) {
                return $section;
            }

            $shared = $library->get($section['ref']);

            return $shared ? [
                'uid' => $section['uid'],
                'ref' => $section['ref'],
                'key' => $section['key'] ?? null,
                'type' => $shared['type'],
                'props' => $shared['props'],
            ] : $section + ['missing' => true];
        })->all();

        return $page;
    }

    /** A new page starts from its template, so similar pages follow the same pattern. */
    public function createPage(string $template, string $name, ?string $title = null): array
    {
        $this->assertName($name, 'page');

        if ($this->exists($template, $name)) {
            throw ValidationException::withMessages(['name' => 'A page with this name already exists.']);
        }

        $tpl = $this->readTemplate($template);
        $page = [
            'template' => $template,
            'name' => $name,
            'title' => $title ?? Str::headline($name),
            'status' => 'published',
            'seo' => [],
            'sections' => collect($tpl['sections'])->map(fn ($s) => ['uid' => $this->uid()] + collect($s)->except('uid')->all())->all(),
        ];

        return $this->writePage($page);
    }

    public function savePage(string $template, string $name, array $changes): array
    {
        $page = $this->readPage($template, $name);
        $page['title'] = (string) ($changes['title'] ?? $page['title']);

        if (array_key_exists('seo', $changes)) {
            $page['seo'] = (array) $changes['seo'];
        }

        if (array_key_exists('status', $changes)) {
            $page['status'] = $changes['status'];
        }

        if (array_key_exists('sections', $changes)) {
            $page['sections'] = $this->normaliseSections($changes['sections']);
        }

        return $this->writePage($page);
    }

    /** Puts the page's sections in the given order of section uids. */
    public function reorder(string $template, string $name, array $uids): array
    {
        $page = $this->readPage($template, $name);
        $byUid = collect($page['sections'])->keyBy('uid');

        if (count($uids) !== $byUid->count() || collect($uids)->diff($byUid->keys())->isNotEmpty() || count(array_unique($uids)) !== count($uids)) {
            throw ValidationException::withMessages(['order' => 'The order must list every section of the page exactly once.']);
        }

        $page['sections'] = collect($uids)->map(fn ($uid) => $byUid[$uid])->all();

        return $this->writePage($page);
    }

    /**
     * Adds a section: new content (type + props), a link to a shared section (ref),
     * or a copy of a shared section (copy_of) that is then edited on this page only.
     */
    public function addSection(string $template, string $name, array $input, ?int $position = null): array
    {
        $page = $this->readPage($template, $name);

        if (isset($input['ref'])) {
            $this->librarySection($input['ref']);
            $section = ['uid' => $this->uid(), 'ref' => $input['ref']];
        } elseif (isset($input['copy_of'])) {
            $shared = $this->librarySection($input['copy_of']);
            $section = ['uid' => $this->uid(), 'type' => $shared['type'], 'props' => $shared['props'], 'copied_from' => $shared['id']];
        } else {
            $this->assertType((string) ($input['type'] ?? ''));
            $section = ['uid' => $this->uid(), 'type' => $input['type'], 'props' => (array) ($input['props'] ?? [])];
        }

        if (isset($input['key'])) {
            $section['key'] = (string) $input['key'];
        }

        $sections = $page['sections'];
        array_splice($sections, $position === null ? count($sections) : max(0, min($position, count($sections))), 0, [$section]);
        $page['sections'] = $sections;
        $this->writePage($page);

        return $section;
    }

    public function updateSection(string $template, string $name, string $uid, array $props): array
    {
        $page = $this->readPage($template, $name);
        $index = $this->sectionIndex($page, $uid);

        if (isset($page['sections'][$index]['ref'])) {
            throw ValidationException::withMessages([
                'section' => 'This section is shared. Edit it in the section library, or make a page copy of it first.',
            ]);
        }

        $page['sections'][$index]['props'] = $props;
        $this->writePage($page);

        return $page['sections'][$index];
    }

    /** Turns a linked section into this page's own copy. */
    public function detachSection(string $template, string $name, string $uid): array
    {
        $page = $this->readPage($template, $name);
        $index = $this->sectionIndex($page, $uid);
        $section = $page['sections'][$index];

        if (isset($section['ref'])) {
            $shared = $this->librarySection($section['ref']);
            $page['sections'][$index] = array_filter([
                'uid' => $uid,
                'key' => $section['key'] ?? null,
                'type' => $shared['type'],
                'props' => $shared['props'],
                'copied_from' => $shared['id'],
            ], fn ($v) => $v !== null);
            $this->writePage($page);
        }

        return $page['sections'][$index];
    }

    /** Saves one of the page's own sections to the library and links the page to it. */
    public function shareSection(string $template, string $name, string $uid, string $label): array
    {
        $page = $this->readPage($template, $name);
        $index = $this->sectionIndex($page, $uid);
        $section = $page['sections'][$index];

        if (isset($section['ref'])) {
            return $this->librarySection($section['ref']);
        }

        $shared = $this->addLibrarySection($label, $section['type'], $section['props']);
        $page['sections'][$index] = array_filter(['uid' => $uid, 'key' => $section['key'] ?? null, 'ref' => $shared['id']], fn ($v) => $v !== null);
        $this->writePage($page);

        return $shared;
    }

    public function removeSection(string $template, string $name, string $uid): void
    {
        $page = $this->readPage($template, $name);
        $index = $this->sectionIndex($page, $uid);
        array_splice($page['sections'], $index, 1);
        $this->writePage($page);
    }

    /* ---------------------------------------------------------------- legacy files */

    /**
     * The page in the layout today's Vue pages read: {key: props, ...} in section order.
     */
    public function legacyLayout(string $template, string $name): array
    {
        $out = [];
        $position = 1;
        $ordered = in_array($template, Legacy::ORDERED_BY_ID, true);

        foreach ($this->resolvedPage($template, $name)['sections'] as $section) {
            $key = $section['key'] ?? Str::afterLast($section['type'] ?? $section['uid'], '.');
            $props = $section['props'] ?? [];

            // The main page type uses each section's "id" as its position on screen.
            if ($ordered && is_array($props) && ! array_is_list($props) && is_numeric($props['id'] ?? null)) {
                $props['id'] = $position;
            }

            $out[$key] = $props === [] ? new \stdClass : $props;
            $position++;
        }

        return $out;
    }

    /** Writes the page to the file the current site reads, so builder edits show straight away. */
    public function exportLegacy(string $template, string $name): void
    {
        if (! $this->legacyExport) {
            return;
        }

        $file = Legacy::pageFile($template, $name);

        if ($file) {
            JsonStore::writePretty($file, $this->legacyLayout($template, $name));
        }
    }

    /**
     * Brings a page file written by the old admin forms into the builder.
     * Existing sections keep their order and links; their content is updated by key.
     */
    public function importLegacy(string $template, string $name, ?string $title = null): ?array
    {
        $file = Legacy::pageFile($template, $name);
        $data = $file ? json_decode((string) @file_get_contents($file), true) : null;

        if (! is_array($data)) {
            return null;
        }

        $data = Legacy::inDisplayOrder($template, $data);

        if (! $this->exists($template, $name)) {
            $page = ['template' => $template, 'name' => $name, 'title' => $title ?? Str::headline($name), 'sections' => []];
        } else {
            $page = $this->readPage($template, $name);
        }

        $library = collect($this->library())->keyBy('id');
        $known = [];

        foreach ($page['sections'] as $i => $section) {
            $key = $section['key'] ?? null;

            if ($key === null || ! array_key_exists($key, $data)) {
                continue;
            }

            $known[] = $key;

            if (isset($section['ref'])) {
                // Content that no longer matches the shared section becomes this page's own copy.
                $shared = $library->get($section['ref']);
                if ($shared && $shared['props'] != $data[$key]) {
                    $page['sections'][$i] = ['uid' => $section['uid'], 'key' => $key, 'type' => $shared['type'], 'props' => $data[$key], 'copied_from' => $shared['id']];
                }
            } else {
                $page['sections'][$i]['props'] = $data[$key];
            }
        }

        foreach ($data as $key => $props) {
            if (! in_array($key, $known, true)) {
                $page['sections'][] = ['uid' => $this->uid(), 'key' => (string) $key, 'type' => "{$template}.{$key}", 'props' => $props];
            }
        }

        $page['sections'] = array_values($page['sections']);

        return $this->writePage($page, exportLegacy: false);
    }

    /* ---------------------------------------------------------------- site settings */

    /** Site-wide SEO defaults used when a page leaves a field empty. */
    public function site(): array
    {
        return ($this->read($this->root('site.json')) ?? []) + [
            'name' => config('app.name'),
            'url' => rtrim((string) config('app.url'), '/'),
            'description' => '',
            'image' => null,
            'locale' => 'en_US',
            'twitter' => null,
            'organization' => ['name' => config('app.name'), 'logo' => null, 'same_as' => []],
            'llms' => ['summary' => ''],
        ];
    }

    public function saveSite(array $site): array
    {
        $url = fn ($v) => $v === null || $v === '' ? null : (preg_match('#^(https?://|/)#i', (string) $v) ? Str::limit((string) $v, 500, '') : throw ValidationException::withMessages(['site' => 'Addresses must start with http(s):// or /.']));

        $clean = [
            'name' => Str::limit((string) ($site['name'] ?? config('app.name')), 120, ''),
            'url' => rtrim((string) $url($site['url'] ?? config('app.url')), '/'),
            'description' => Str::limit((string) ($site['description'] ?? ''), 300, ''),
            'image' => $url($site['image'] ?? null),
            'locale' => preg_match('/^[a-z]{2}_[A-Z]{2}$/', (string) ($site['locale'] ?? '')) ? $site['locale'] : 'en_US',
            'twitter' => isset($site['twitter']) && preg_match('/^@?[A-Za-z0-9_]{1,15}$/', (string) $site['twitter']) ? '@'.ltrim($site['twitter'], '@') : null,
            'organization' => [
                'name' => Str::limit((string) ($site['organization']['name'] ?? $site['name'] ?? config('app.name')), 120, ''),
                'logo' => $url($site['organization']['logo'] ?? null),
                'same_as' => array_values(array_filter(array_map($url, (array) ($site['organization']['same_as'] ?? [])))),
            ],
            'llms' => ['summary' => Str::limit((string) ($site['llms']['summary'] ?? ''), 2000, '')],
        ];

        JsonStore::writePretty($this->root('site.json'), $clean);

        return $clean;
    }

    /* ---------------------------------------------------------------- helpers */

    /**
     * Per-page SEO: title, description, share image, canonical address, noindex,
     * and optional FAQ entries that are published as structured data.
     */
    private function normaliseSeo(mixed $seo): array
    {
        $seo = is_array($seo) ? $seo : [];
        $url = function ($v) {
            if ($v === null || $v === '') {
                return null;
            }
            if (! preg_match('#^(https?://|/)#i', (string) $v)) {
                throw ValidationException::withMessages(['seo' => 'SEO addresses must start with http(s):// or /.']);
            }

            return Str::limit((string) $v, 500, '');
        };

        return array_filter([
            'title' => isset($seo['title']) ? Str::limit(trim((string) $seo['title']), 120, '') : null,
            'description' => isset($seo['description']) ? Str::limit(trim((string) $seo['description']), 300, '') : null,
            'image' => $url($seo['image'] ?? null),
            'canonical' => $url($seo['canonical'] ?? null),
            'noindex' => ! empty($seo['noindex']) ? true : null,
            'faq' => collect($seo['faq'] ?? [])
                ->filter(fn ($q) => is_array($q) && filled($q['question'] ?? null) && filled($q['answer'] ?? null))
                ->map(fn ($q) => ['question' => Str::limit((string) $q['question'], 300, ''), 'answer' => Str::limit((string) $q['answer'], 2000, '')])
                ->values()->all() ?: null,
        ], fn ($v) => $v !== null);
    }


    private function writePage(array $page, bool $exportLegacy = true): array
    {
        $this->assertName($page['template'], 'template');
        $this->assertName($page['name'], 'page');
        $page['sections'] = $this->normaliseSections($page['sections']);
        $page['status'] = in_array($page['status'] ?? 'published', ['published', 'draft'], true) ? ($page['status'] ?? 'published') : 'published';
        $page['seo'] = $this->normaliseSeo($page['seo'] ?? []);
        $page['updated_at'] = now()->toIso8601String();

        JsonStore::writePretty($this->pagePath($page['template'], $page['name']), $page);

        if ($exportLegacy && $this->legacyExport) {
            $this->exportLegacy($page['template'], $page['name']);
        }

        return $page;
    }

    private function writeLibrary(array $library): void
    {
        JsonStore::writePretty($this->root('sections.json'), array_values($library));
    }

    private function normaliseSections(mixed $sections): array
    {
        if (! is_array($sections) || ! array_is_list($sections)) {
            throw ValidationException::withMessages(['sections' => 'Sections must be a list.']);
        }

        $library = collect($this->library())->pluck('id');
        $seen = [];

        return collect($sections)->map(function ($section) use ($library, &$seen) {
            if (! is_array($section)) {
                throw ValidationException::withMessages(['sections' => 'Each section must be an object.']);
            }

            $uid = (string) ($section['uid'] ?? $this->uid());

            if (! preg_match(self::NAME, $uid) || in_array($uid, $seen, true)) {
                throw ValidationException::withMessages(['sections' => "Section id {$uid} is missing, invalid or used twice."]);
            }

            $seen[] = $uid;

            if (isset($section['ref'])) {
                if (! $library->contains($section['ref'])) {
                    throw ValidationException::withMessages(['sections' => "Shared section {$section['ref']} does not exist."]);
                }

                return array_filter(['uid' => $uid, 'key' => $section['key'] ?? null, 'ref' => $section['ref']], fn ($v) => $v !== null);
            }

            $this->assertType((string) ($section['type'] ?? ''));

            return array_filter([
                'uid' => $uid,
                'key' => isset($section['key']) ? (string) $section['key'] : null,
                'type' => $section['type'],
                'props' => $section['props'] ?? [],
                'copied_from' => $section['copied_from'] ?? null,
            ], fn ($v) => $v !== null);
        })->all();
    }

    private function sectionIndex(array $page, string $uid): int
    {
        foreach ($page['sections'] as $i => $section) {
            if ($section['uid'] === $uid) {
                return $i;
            }
        }

        abort(404, 'Section not found on this page.');
    }

    private function pagePath(string $template, string $name): string
    {
        $this->assertName($template, 'template');
        $this->assertName($name, 'page');

        return $this->root("pages/{$template}/{$name}.json");
    }

    private function read(string $path): ?array
    {
        if (! is_file($path)) {
            return null;
        }

        $data = json_decode((string) file_get_contents($path), true);

        return is_array($data) ? $data : null;
    }

    private function uid(): string
    {
        return 's_'.Str::lower(Str::random(10));
    }

    private function assertName(string $value, string $what): void
    {
        if (! preg_match(self::NAME, $value)) {
            throw ValidationException::withMessages([$what => "Invalid {$what} name."]);
        }
    }

    private function assertType(string $type): void
    {
        if (! preg_match(self::TYPE, $type)) {
            throw ValidationException::withMessages(['type' => 'Invalid section type.']);
        }
    }
}
