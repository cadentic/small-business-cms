<?php

namespace App\Builder;

/**
 * The page and menu files the current Vue site reads, and how they map to builder templates and menus.
 */
final class Legacy
{
    /** builder template id => [folder under public/json, default file name] */
    public const TEMPLATES = [
        'main' => ['client_main', 'client_main_content'],
        'inner' => ['inner', 'inner'],
        'inner2' => ['inner2', 'inner2'],
        'inner3' => ['inner3', 'inner3'],
        'inner4' => ['inner4', 'inner4'],
        'innerblank' => ['innerblank', 'innerblank'],
        'innerblank2' => ['innerblank2', 'innerblank2'],
    ];

    /** Admin landing-page form route prefix => builder template id */
    public const FORMS = [
        'formA' => 'main',
        'innerForm' => 'inner',
        'innerForm2' => 'inner2',
        'innerForm3' => 'inner3',
        'innerForm4' => 'inner4',
        'innerFormBlank' => 'innerblank',
        'innerFormBlank1' => 'innerblank2',
    ];

    /** builder menu id => [path under public/, legacy layout] */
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

        return public_path('json/'.self::TEMPLATES[$template][0].'/'.$name.'.json');
    }

    public static function templateFile(string $template): ?string
    {
        if (! isset(self::TEMPLATES[$template])) {
            return null;
        }

        [$folder, $default] = self::TEMPLATES[$template];

        return public_path("json/{$folder}/{$default}.json");
    }
}
