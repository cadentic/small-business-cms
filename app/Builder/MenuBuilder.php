<?php

namespace App\Builder;

use App\Support\JsonStore;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Menus kept as JSON trees in public/json/builder/menus.
 *
 * Each item: {uid, label, icon?, link: {type: "page", template, name} | {type: "url", url}, children: [...]}.
 * Array order is display order; children nest items under their parent.
 */
class MenuBuilder
{
    /** Builder template => the public route that shows pages of that template. */
    public const PAGE_ROUTES = [
        'main' => '/client_main/',
        'inner' => '/client_inner/',
        'inner2' => '/client_inner2/',
        'inner3' => '/client_inner3/',
        'inner4' => '/client_inner4/',
        'innerblank' => '/client_innerblank/',
        'innerblank2' => '/client_innerblank2/',
    ];

    private const MAX_DEPTH = 4;

    public function __construct(private PageBuilder $pages)
    {
    }

    public function root(string $path = ''): string
    {
        return public_path('json/builder/menus'.($path === '' ? '' : '/'.$path));
    }

    public function menus(): array
    {
        return collect(File::glob($this->root('*.json')))
            ->map(fn ($f) => json_decode((string) file_get_contents($f), true))
            ->filter()
            ->map(fn ($m) => ['id' => $m['id'], 'name' => $m['name'], 'items' => count($m['items'])])
            ->values()->all();
    }

    public function read(string $id): array
    {
        $this->assertId($id);
        $path = $this->root("{$id}.json");
        abort_unless(is_file($path), 404, 'Menu not found.');

        return json_decode((string) file_get_contents($path), true);
    }

    /** The menu with every link turned into a URL, ready to render. */
    public function resolved(string $id): array
    {
        $menu = $this->read($id);
        $menu['items'] = $this->resolveItems($menu['items']);

        return $menu;
    }

    public function save(string $id, array $menu): array
    {
        $this->assertId($id);

        $menu = [
            'id' => $id,
            'name' => (string) ($menu['name'] ?? Str::headline($id)),
            'items' => $this->normaliseItems($menu['items'] ?? [], 1),
            'updated_at' => now()->toIso8601String(),
        ];

        JsonStore::writePretty($this->root("{$id}.json"), $menu);
        $this->exportLegacy($menu);

        return $menu;
    }

    /**
     * Moves an item to a new parent (null for the top level) and position.
     */
    public function move(string $id, string $uid, ?string $parentUid, int $position): array
    {
        $menu = $this->read($id);
        $item = null;
        $items = $this->extract($menu['items'], $uid, $item);
        abort_if($item === null, 404, 'Menu item not found.');

        if ($parentUid !== null && $this->contains([$item], $parentUid)) {
            throw ValidationException::withMessages(['parent' => 'An item cannot be moved inside itself.']);
        }

        if (! $this->insert($items, $item, $parentUid, $position)) {
            abort(404, 'Parent item not found.');
        }

        $menu['items'] = $items;

        return $this->save($id, $menu);
    }

    /* ---------------------------------------------------------------- import / export */

    /** Reads a menu file in one of the site's current layouts into the builder. */
    public function importLegacy(string $id): ?array
    {
        [$file, $layout] = Legacy::MENUS[$id] ?? [null, null];
        $data = $file ? json_decode((string) @file_get_contents(public_path($file)), true) : null;

        if (! is_array($data)) {
            return null;
        }

        $url = fn ($u) => ['type' => 'url', 'url' => (string) ($u ?: '#')];

        $items = match ($layout) {
            'stages' => collect($data['stages'] ?? [])->map(fn ($stage) => [
                'label' => $stage,
                'link' => $url('#'),
                'children' => collect($data['blocks'] ?? [])->where('status', $stage)
                    ->map(fn ($b) => ['label' => $b['title'] ?? '', 'link' => $url($b['url'] ?? '#'), 'children' => []])->values()->all(),
            ])->all(),
            'offcanvas' => collect($data)->map(fn ($group) => [
                'label' => $group['title'] ?? '',
                'link' => $url('#'),
                'children' => collect($group['sub_menu'] ?? [])
                    ->map(fn ($s) => ['label' => $s['name'] ?? '', 'icon' => $s['icon'] ?? null, 'link' => $url($s['href'] ?? '#'), 'children' => []])->all(),
            ])->all(),
            'toolbar' => collect($data)->map(fn ($group) => [
                'label' => $group['main_title'] ?? '',
                'link' => $url('#'),
                'children' => collect($group['sub_menu'] ?? [])
                    ->map(fn ($s) => ['label' => $s['sub_menu_item_title'] ?? '', 'link' => $url($s['pathname'] ?? '#'), 'children' => []])->all(),
            ])->all(),
        };

        $menu = [
            'id' => $id,
            'name' => Str::headline($id).' menu',
            'items' => $this->normaliseItems($items, 1),
            'updated_at' => now()->toIso8601String(),
        ];

        JsonStore::writePretty($this->root("{$id}.json"), $menu);

        return $menu;
    }

    /**
     * Writes the menu back in the layout the current site reads.
     * Those layouts have two levels, so deeper items are listed under their top-level item.
     */
    public function exportLegacy(array $menu): void
    {
        [$file, $layout] = Legacy::MENUS[$menu['id']] ?? [null, null];

        if (! $file) {
            return;
        }

        $path = public_path($file);
        $items = $this->resolveItems($menu['items']);
        $flatChildren = fn ($item) => $this->flatten($item['children']);

        if ($layout === 'stages') {
            $existing = json_decode((string) @file_get_contents($path), true) ?: [];
            $blocks = [];
            $n = 1;

            foreach ($items as $item) {
                foreach ($flatChildren($item) as $child) {
                    $blocks[] = ['id' => $n++, 'status' => $item['label'], 'title' => $child['label'], 'url' => $child['url']];
                }
            }

            $stages = array_column($items, 'label');
            $data = array_merge($existing, ['count' => count($stages), 'stages' => $stages, 'blocks' => $blocks]);

            if (array_key_exists('stages_sub', $existing)) {
                $data['stages_sub'] = array_slice($stages, 1);
            }
            if (array_key_exists('init_stage', $existing)) {
                $data['init_stage'] = $stages[0] ?? '';
            }
        } elseif ($layout === 'offcanvas') {
            $data = array_map(fn ($item) => [
                'title' => $item['label'],
                'sub_menu' => array_map(fn ($c) => ['name' => $c['label'], 'icon' => $c['icon'] ?? 'mdi-home', 'href' => $c['url']], $flatChildren($item)),
            ], $items);
        } else {
            $data = array_map(fn ($item, $i) => [
                'key' => $i + 1,
                'main_title' => $item['label'],
                'sub_menu' => array_map(fn ($c, $j) => ['key' => $j + 1, 'sub_menu_item_title' => $c['label'], 'pathname' => $c['url']], $flatChildren($item), array_keys($flatChildren($item))),
            ], $items, array_keys($items));
        }

        JsonStore::writePretty($path, $data);
    }

    /* ---------------------------------------------------------------- helpers */

    private function normaliseItems(mixed $items, int $depth): array
    {
        if (! is_array($items) || ! array_is_list($items)) {
            throw ValidationException::withMessages(['items' => 'Menu items must be a list.']);
        }

        if ($depth > self::MAX_DEPTH && $items !== []) {
            throw ValidationException::withMessages(['items' => 'Menus can be nested at most '.self::MAX_DEPTH.' levels deep.']);
        }

        return array_map(function ($item) use ($depth) {
            if (! is_array($item) || trim((string) ($item['label'] ?? '')) === '') {
                throw ValidationException::withMessages(['items' => 'Every menu item needs a label.']);
            }

            return array_filter([
                'uid' => preg_match('/^[A-Za-z0-9_-]{1,40}$/', (string) ($item['uid'] ?? '')) ? $item['uid'] : 'm_'.Str::lower(Str::random(8)),
                'label' => Str::limit(trim((string) $item['label']), 120, ''),
                'icon' => isset($item['icon']) && preg_match('/^[a-z0-9-]{1,60}$/', (string) $item['icon']) ? $item['icon'] : null,
                'link' => $this->normaliseLink($item['link'] ?? ['type' => 'url', 'url' => '#']),
                'children' => $this->normaliseItems($item['children'] ?? [], $depth + 1),
            ], fn ($v) => $v !== null);
        }, $items);
    }

    private function normaliseLink(mixed $link): array
    {
        if (($link['type'] ?? null) === 'page') {
            $template = (string) ($link['template'] ?? '');
            $name = (string) ($link['name'] ?? '');

            if (! isset(self::PAGE_ROUTES[$template]) || ! preg_match(PageBuilder::NAME, $name)) {
                throw ValidationException::withMessages(['link' => 'A page link needs a valid template and page name.']);
            }

            return ['type' => 'page', 'template' => $template, 'name' => $name];
        }

        $url = trim((string) ($link['url'] ?? '#'));

        // Site paths, anchors and http(s), mailto: or tel: addresses; never javascript:, data: or other schemes.
        if ($url === '' || (preg_match('#^[a-z][a-z0-9+.-]*:#i', $url) && ! preg_match('#^(https?://|mailto:|tel:)#i', $url)) || str_starts_with($url, '//')) {
            throw ValidationException::withMessages(['link' => 'Links must be a site path, an anchor, or an http(s), mailto: or tel: address.']);
        }

        return ['type' => 'url', 'url' => Str::limit($url, 500, '')];
    }

    private function resolveItems(array $items): array
    {
        return array_map(function ($item) {
            $link = $item['link'];
            $item['url'] = $link['type'] === 'page' ? self::PAGE_ROUTES[$link['template']].$link['name'] : $link['url'];

            if ($link['type'] === 'page' && ! $this->pages->exists($link['template'], $link['name'])) {
                $item['missing_page'] = true;
            }

            $item['children'] = $this->resolveItems($item['children'] ?? []);

            return $item;
        }, $items);
    }

    private function flatten(array $items): array
    {
        $out = [];

        foreach ($items as $item) {
            $out[] = $item;
            array_push($out, ...$this->flatten($item['children'] ?? []));
        }

        return $out;
    }

    private function extract(array $items, string $uid, ?array &$found): array
    {
        $out = [];

        foreach ($items as $item) {
            if ($item['uid'] === $uid) {
                $found = $item;

                continue;
            }

            $item['children'] = $this->extract($item['children'] ?? [], $uid, $found);
            $out[] = $item;
        }

        return $out;
    }

    private function insert(array &$items, array $item, ?string $parentUid, int $position): bool
    {
        if ($parentUid === null) {
            array_splice($items, max(0, min($position, count($items))), 0, [$item]);

            return true;
        }

        foreach ($items as &$candidate) {
            if ($candidate['uid'] === $parentUid) {
                $children = $candidate['children'] ?? [];
                array_splice($children, max(0, min($position, count($children))), 0, [$item]);
                $candidate['children'] = $children;

                return true;
            }

            $children = $candidate['children'] ?? [];
            if ($this->insert($children, $item, $parentUid, $position)) {
                $candidate['children'] = $children;

                return true;
            }
        }

        return false;
    }

    private function contains(array $items, string $uid): bool
    {
        foreach ($items as $item) {
            if ($item['uid'] === $uid || $this->contains($item['children'] ?? [], $uid)) {
                return true;
            }
        }

        return false;
    }

    private function assertId(string $id): void
    {
        if (! preg_match(PageBuilder::NAME, $id)) {
            throw ValidationException::withMessages(['menu' => 'Invalid menu name.']);
        }
    }
}
