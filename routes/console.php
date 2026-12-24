<?php

use App\Support\JsonStore;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;

/*
| Create an admin account, or change an admin's password.
| The password is stored as a bcrypt hash in storage/app/private/admin.json.
*/
Artisan::command('app:admin-user {email} {--name=} {--role=admin}', function (string $email) {
    $password = $this->secret('Password for '.$email);

    if (strlen((string) $password) < 8) {
        $this->error('Use a password of at least 8 characters.');

        return 1;
    }

    $path = JsonStore::privatePath('admin.json');
    $admins = JsonStore::read($path);
    $found = false;

    foreach ($admins as $admin) {
        if (strcasecmp($admin->email, $email) === 0) {
            $admin->password = Hash::make($password);
            $admin->name = $this->option('name') ?: $admin->name;
            $found = true;
        }
    }

    if (! $found) {
        $admins[] = [
            'email' => $email,
            'name' => $this->option('name') ?: $email,
            'password' => Hash::make($password),
            'role' => $this->option('role'),
        ];
    }

    JsonStore::write($path, $admins);
    $this->info($found ? 'Password changed.' : 'Admin account created.');
})->purpose('Create an admin account or change its password');

/*
| One-off move of private data out of the web root after upgrading.
| Moves accounts, registrations, enquiries, invoices and products from
| public/json to storage/app/private and hashes any plain-text admin passwords.
*/
Artisan::command('app:move-private-data', function () {
    $items = [
        'admin.json',
        'employeeregistration',
        'businessregistration',
        'enquiry.json',
        'invoice.json',
        'product.json',
    ];

    foreach ($items as $item) {
        $from = JsonStore::publicPath($item);
        $to = JsonStore::privatePath($item);

        if (! file_exists($from)) {
            continue;
        }

        if (file_exists($to)) {
            $this->warn("Skipped {$item}: it already exists in storage/app/private.");

            continue;
        }

        File::ensureDirectoryExists(dirname($to));
        File::move($from, $to);
        $this->line("Moved {$item}");
    }

    $emailOtp = JsonStore::publicPath('emailotp.json');
    if (file_exists($emailOtp)) {
        File::delete($emailOtp);
        $this->line('Deleted emailotp.json (email codes now live in each visitor\'s session).');
    }

    $adminPath = JsonStore::privatePath('admin.json');
    $admins = JsonStore::read($adminPath);
    $changed = false;

    foreach ($admins as $admin) {
        if (! str_starts_with((string) $admin->password, '$2y$')) {
            $admin->password = Hash::make((string) $admin->password);
            $changed = true;
        }
    }

    if ($changed) {
        JsonStore::write($adminPath, $admins);
        $this->line('Hashed the plain-text admin passwords.');
    }

    $this->info('Done.');
})->purpose('Move private JSON data out of public/ (run once after upgrading)');

/*
| Brings the current page and menu files into the page and menu builder.
| Templates come from each page type's default file; footers that several
| page types share become one shared section that every page links to.
*/
Artisan::command('app:builder-import {--force : Replace builder files that already exist}', function (App\Builder\PageBuilder $pages, App\Builder\MenuBuilder $menus) {
    $force = (bool) $this->option('force');

    // Shared footers: identical footers across page types become one library section.
    $footers = [];
    foreach (App\Builder\Legacy::TEMPLATES as $template => $_) {
        $data = json_decode((string) @file_get_contents(App\Builder\Legacy::templateFile($template)), true);
        if (isset($data['footer'])) {
            $footers[md5(json_encode($data['footer']))]['props'] = $data['footer'];
            $footers[md5(json_encode($data['footer']))]['templates'][] = $template;
        }
    }

    $library = collect($pages->library());
    $refs = [];
    $n = 1;
    foreach ($footers as $hash => $footer) {
        $existing = $library->first(fn ($s) => $s['type'] === 'footer' && $s['props'] == $footer['props']);
        $shared = $existing ?? $pages->addLibrarySection($n === 1 ? 'Footer' : "Footer {$n}", 'footer', $footer['props']);
        $refs[$hash] = $shared['id'];
        $n++;
        $this->line("Shared section {$shared['id']} used by: ".implode(', ', $footer['templates']));
    }

    $toSections = function (array $data, string $template) use ($refs) {
        $data = App\Builder\Legacy::inDisplayOrder($template, $data);
        $sections = [];
        foreach ($data as $key => $props) {
            $hash = md5(json_encode($props));
            $sections[] = $key === 'footer' && isset($refs[$hash])
                ? ['key' => 'footer', 'ref' => $refs[$hash]]
                : ['key' => (string) $key, 'type' => (string) $key, 'props' => $props];
        }

        return $sections;
    };

    foreach (App\Builder\Legacy::TEMPLATES as $template => [$folder, $default]) {
        $data = json_decode((string) @file_get_contents(App\Builder\Legacy::templateFile($template)), true);
        if (! is_array($data)) {
            continue;
        }

        if ($force || ! is_file($pages->root("templates/{$template}.json"))) {
            $pages->saveTemplate($template, ['name' => Illuminate\Support\Str::headline($template).' page', 'sections' => $toSections($data, $template)]);
            $this->line("Template {$template}");
        }

        foreach (File::glob(public_path("json/{$folder}/*.json")) as $file) {
            $name = basename($file, '.json');
            if (! preg_match(App\Builder\PageBuilder::NAME, $name) || ($pages->exists($template, $name) && ! $force)) {
                continue;
            }

            $pageData = json_decode((string) file_get_contents($file), true);
            if (! is_array($pageData) || array_is_list($pageData)) {
                continue;
            }

            File::delete($pages->root("pages/{$template}/{$name}.json"));
            $pages->withoutLegacyExport(function ($pages) use ($template, $name, $pageData, $toSections) {
                $pages->createPage($template, $name);
                $pages->savePage($template, $name, ['sections' => $toSections($pageData, $template)]);
            });
            $this->line("Page {$template}/{$name}");
        }
    }

    foreach (array_keys(App\Builder\Legacy::MENUS) as $menu) {
        if ($force || ! is_file($menus->root("{$menu}.json"))) {
            $menus->importLegacy($menu) && $this->line("Menu {$menu}");
        }
    }

    $this->info('Done.');
})->purpose('Bring the current page and menu files into the page and menu builder');
