<?php

namespace App\Http\Controllers;

use App\Support\JsonStore;
use Illuminate\Http\Request;

class SaveFormDataController extends Controller
{
    /** Settings files the admin panel may overwrite in public/json. */
    private const ADMIN_FILES = [
        'personnalization',
        'tab12-search',
        'theme-data',
        'theme-colors',
    ];

    /** Files any visitor's page may write (the top bar search box). */
    private const PUBLIC_FILES = [
        'main-topbar-search',
    ];

    public function save(string $file, Request $request)
    {
        $isAdmin = $request->session()->get('role') === 'admin';

        if (! in_array($file, self::PUBLIC_FILES, true) && ! ($isAdmin && in_array($file, self::ADMIN_FILES, true))) {
            abort(403, "File {$file} is not writable!");
        }

        $content = $request->getContent();

        if (strlen($content) > 1024 * 1024 || ! json_validate($content)) {
            abort(422, 'The data must be valid JSON under 1 MB.');
        }

        JsonStore::write(JsonStore::publicPath("{$file}.json"), $content);

        return response()->noContent();
    }
}
