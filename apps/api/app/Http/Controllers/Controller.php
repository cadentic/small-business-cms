<?php

namespace App\Http\Controllers;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

abstract class Controller
{
    /** File types the page builder may upload into public/ (no SVG, which can carry scripts). */
    protected const UPLOAD_EXTENSIONS = [
        'jpg', 'jpeg', 'png', 'gif', 'webp',
        'mp4', 'webm', 'ogg', 'mov',
    ];

    /**
     * Move an uploaded file into a folder under public/ and return its stored name.
     *
     * The name keeps the original file name (the front end refers to files by
     * name) but is reduced to safe characters, and only image and video types
     * are accepted, so nothing executable can be written to the web root.
     */
    protected function storeUpload(UploadedFile $file, string $publicDir): string
    {
        $extension = strtolower($file->getClientOriginalExtension());

        if (! in_array($extension, self::UPLOAD_EXTENSIONS, true)
            || ! preg_match('#^(image|video)/#', (string) $file->getMimeType())) {
            abort(422, 'Only image and video uploads are allowed.');
        }

        $base = Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME), '_') ?: Str::random(12);
        $name = $base.'.'.$extension;

        $dir = public_path(trim($publicDir, '/'));
        File::ensureDirectoryExists($dir);
        $file->move($dir, $name);

        return $name;
    }
}
