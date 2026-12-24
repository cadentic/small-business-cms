<?php

namespace App\Builder;

/**
 * The page and menu files of the old CMS (before the page builder), and how they map to
 * builder templates and menus. They are only read by `php artisan app:builder-import`.
 * A copy of the files as they stood at the upgrade is kept in database/legacy-content;
 * on a live server that still has newer ones in public/, import with --from=public.
 */
final class Legacy
{
    /** Folder laid out like the old public/ folder (json/..., menu.json). */
    public static ?string $from = null;

    public static function path(string $relative): string
    {
        return rtrim(self::$from ?? database_path('legacy-content'), '/').'/'.ltrim($relative, '/');
    }

    /** builder template id => [folder under json/, default file name] */
    public const TEMPLATES = [
        'main' => ['client_main', 'client_main_content'],
        'inner' => ['inner', 'inner'],
        'inner2' => ['inner2', 'inner2'],
        'inner3' => ['inner3', 'inner3'],
        'inner4' => ['inner4', 'inner4'],
        'innerblank' => ['innerblank', 'innerblank'],
        'innerblank2' => ['innerblank2', 'innerblank2'],
    ];

    /** Old admin form address (/admin/{form}/{page}) => builder template id, for redirects */
    public const FORMS = [
        'formA' => 'main',
        'innerForm' => 'inner',
        'innerForm2' => 'inner2',
        'innerForm3' => 'inner3',
        'innerForm4' => 'inner4',
        'innerFormBlank' => 'innerblank',
        'innerFormBlank1' => 'innerblank2',
    ];

    /** builder menu id => [path, old layout] */
    public const MENUS = [
        'main' => ['menu.json', 'stages'],
        'main-site' => ['json/menu.json', 'stages'],
        'main-new' => ['json/menu_new.json', 'stages'],
        'offcanvas' => ['json/offcanvas_menu.json', 'offcanvas'],
        'toolbar' => ['json/toolbar_menu.json', 'toolbar'],
    ];

    /**
     * The main page type orders its sections on screen by each section's numeric "id"
     * (CSS order). Other page types use a fixed layout, so their file order is kept.
     */
    public const ORDERED_BY_ID = ['main'];

    /** The old-layout page data with its sections in on-screen order. */
    public static function inDisplayOrder(string $template, array $data): array
    {
        if (! in_array($template, self::ORDERED_BY_ID, true)) {
            return $data;
        }

        $keys = array_keys($data);
        usort($keys, function ($a, $b) use ($data, $keys) {
            $ia = is_numeric($data[$a]['id'] ?? null) ? (float) $data[$a]['id'] : PHP_INT_MAX;
            $ib = is_numeric($data[$b]['id'] ?? null) ? (float) $data[$b]['id'] : PHP_INT_MAX;

            return [$ia, array_search($a, $keys, true)] <=> [$ib, array_search($b, $keys, true)];
        });

        return array_combine($keys, array_map(fn ($k) => $data[$k], $keys));
    }

    public static function pageFile(string $template, string $name): ?string
    {
        if (! isset(self::TEMPLATES[$template])) {
            return null;
        }

        return self::path('json/'.self::TEMPLATES[$template][0].'/'.$name.'.json');
    }

    public static function templateFile(string $template): ?string
    {
        if (! isset(self::TEMPLATES[$template])) {
            return null;
        }

        [$folder, $default] = self::TEMPLATES[$template];

        return self::path("json/{$folder}/{$default}.json");
    }
}
