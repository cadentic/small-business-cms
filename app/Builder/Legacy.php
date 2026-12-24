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
