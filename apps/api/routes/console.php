<?php

use App\Access\Accounts;
use App\Access\Permissions;
use App\Access\Roles;
use App\Billing\Billing;
use App\Builder\Legacy;
use App\Builder\MenuBuilder;
use App\Builder\PageBuilder;
use App\Support\Backup;
use App\Support\JsonStore;
use App\Support\SupportMail;
use App\Support\SupportMailbox;
use App\Support\Tickets;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Str;

/*
| Create an admin account, or change an admin's password.
| The password is stored as a bcrypt hash in storage/app/private/admin.json.
*/
Artisan::command('app:admin-user {email} {--name=} {--roles=super_admin : Comma-separated role ids}', function (string $email) {
    $password = $this->secret('Password for '.$email);

    if (strlen((string) $password) < 10) {
        $this->error('Use a password of at least 10 characters.');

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
            'role' => 'admin',
            'roles' => array_values(array_filter(explode(',', (string) $this->option('roles')))),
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
        'transaction_history.json',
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

    // Sample transactions for a new install.
    if (! file_exists(JsonStore::privatePath('transaction_history.json'))) {
        File::ensureDirectoryExists(JsonStore::privatePath());
        File::copy(database_path('sample-data/transaction_history.json'), JsonStore::privatePath('transaction_history.json'));
        $this->line('Added the sample transaction history.');
    }

    // Support tickets: from public/json (readable by anyone who guessed a number) to one
    // private file per ticket, each with a secret link for the customer.
    $history = JsonStore::readArray(JsonStore::publicPath('contact-us-history.json'));
    $moved = 0;
    foreach (File::glob(JsonStore::publicPath('tickets/*.json')) as $file) {
        $number = basename($file, '.json');
        $thread = JsonStore::readArray($file);
        $first = $thread[0] ?? [];
        $entry = collect($history['tickets'] ?? [])->first(fn ($t) => (string) ($t['ticket_number'] ?? '') === $number) ?? [];
        $created = $entry['created_date'] ?? null;

        if (! preg_match('/^\d{6,12}$/', $number) || Tickets::find($number)) {
            continue;
        }

        $messages = [];
        foreach ($thread as $i => $m) {
            $m = is_array($m) && array_is_list($m) ? ($m[0] ?? []) : $m;
            $staff = ($m['replier'] ?? '') === 'admin';
            $body = $staff
                ? trim(strip_tags((string) ($m['reply'] ?? '')))
                : trim(implode("\n\n", array_filter([$m['details'] ?? null, $m['additional'] ?? null, $m['assistance'] ?? null, $m['informations'] ?? null, $m['documents'] ?? null, $m['contacts'] ?? null])));
            $messages[] = ['id' => JsonStore::id(), 'from' => $staff ? 'staff' : 'customer', 'author' => $staff ? 'Support' : ($first['name'] ?? ''), 'at' => null, 'body' => $body];
        }

        $token = Str::random(40);
        JsonStore::writePretty(Tickets::path($number), [
            'number' => $number,
            'token_hash' => hash('sha256', $token),
            'token_enc' => Crypt::encryptString($token),
            'subject' => $first['subject'] ?? ($entry['subject'] ?? ''),
            'name' => $first['name'] ?? '',
            'email' => $first['email'] ?? null,
            'company' => $first['company'] ?? null,
            'category' => $first['category'] ?? null,
            'country' => $first['country'] ?? null,
            'owner' => null,
            'status' => strtolower((string) ($entry['status'] ?? '')) === 'closed' ? 'closed' : 'open',
            'created_at' => $created,
            'updated_at' => $created,
            'closed_at' => $entry['closed_date'] ?? null ?: null,
            'messages' => $messages,
        ]);
        File::delete($file);
        $moved++;
    }
    if ($moved) {
        $this->line("Moved {$moved} support tickets to the private data folder.");
    }
    if (is_file(JsonStore::publicPath('contact-us-history.json')) && isset($history['tickets'])) {
        unset($history['tickets']);
        JsonStore::writePretty(JsonStore::publicPath('contact-us-history.json'), $history);
        $this->line('Took the ticket list out of contact-us-history.json (its titles stay).');
    }

    // Invoices saved by the old form (one invoice.json) become one file each, marked as
    // issued under their typed number, with totals worked out again on the server.
    $old = JsonStore::readArray(JsonStore::privatePath('invoice.json'));
    if ($old !== [] && ! is_file(JsonStore::privatePath('invoice.json.migrated'))) {
        $seller = Billing::seller();
        foreach ($old as $n => $inv) {
            $detail = $inv['invoice_detail'] ?? [];
            $billing = $detail['billing_detail'] ?? [];
            $invoice = [
                'id' => JsonStore::id(), 'status' => 'issued', 'legacy' => true,
                'number' => (string) ($detail['invoice_no'] ?? 'OLD-'.($n + 1)), 'financial_year' => null, 'owner' => null,
                'customer' => ['ref' => '', 'name' => (string) ($billing['customer'] ?? ''), 'email' => '', 'gstin' => '', 'address' => (string) ($billing['billing_address'] ?? ''), 'state' => (string) ($billing['place_of_supply'] ?? ''), 'state_code' => ''],
                'place_of_supply' => '', 'issue_date' => $billing['issued_date'] ?? null, 'due_date' => $billing['expiry_date'] ?? null, 'currency' => 'INR',
                'items' => array_map(fn ($i) => ['description' => (string) ($i['description'] ?? ''), 'hsn_sac' => '', 'quantity' => (float) ($i['quantity'] ?? 1), 'unit' => '', 'unit_price' => (float) ($i['rate'] ?? 0), 'gst_rate' => (float) ($detail['tax'] ?? 0)], $inv['items'] ?? []),
                'notes' => (string) ($detail['customer_notes'] ?? ''), 'terms' => (string) ($detail['terms_and_conditions'] ?? ''),
                'created_at' => now()->toIso8601String(), 'created_by' => null, 'updated_at' => now()->toIso8601String(),
                'history' => [['at' => now()->toIso8601String(), 'by' => null, 'event' => 'moved from the old invoice list']],
            ];
            JsonStore::writePretty(Billing::path($invoice['id']), Billing::withTotals($invoice, $seller));
        }
        File::move(JsonStore::privatePath('invoice.json'), JsonStore::privatePath('invoice.json.migrated'));
        $this->line('Moved '.count($old).' invoices to the new invoice files (the old list is kept as invoice.json.migrated).');
    }
    if (! is_file(JsonStore::privatePath('products.json')) && is_file(JsonStore::privatePath('product.json'))) {
        JsonStore::writePretty(JsonStore::privatePath('products.json'), Billing::products());
        $this->line('Products now have a price, GST rate and HSN or SAC code (fill them in on the Products screen).');
    }

    // The first admin accounts become super admins, as roles start.
    $seeded = 0;
    JsonStore::update(JsonStore::privatePath('admin.json'), function (array $admins) use (&$seeded) {
        foreach ($admins as $i => $a) {
            if (! isset($a['roles'])) {
                $admins[$i]['roles'] = Accounts::roles('staff', $a);
                $seeded++;
            }
        }

        return $admins;
    });
    if ($seeded) {
        $this->line("Gave {$seeded} admin accounts their roles (admins are super admins).");
    }
    if (! is_file(Roles::path())) {
        JsonStore::writePretty(Roles::path(), Permissions::DEFAULT_ROLES);
        $this->line('Created roles.json with the default roles.');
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
Artisan::command('app:builder-import {--force : Replace builder files that already exist} {--from= : Folder laid out like the old public/ folder (default database/legacy-content; "public" for this app\'s public/)}', function (PageBuilder $pages, MenuBuilder $menus) {
    $force = (bool) $this->option('force');
    $from = $this->option('from');
    Legacy::$from = $from === 'public' ? public_path() : ($from ?: null);

    // Shared footers: identical footers across page types become one library section.
    $footers = [];
    foreach (Legacy::TEMPLATES as $template => $_) {
        $data = json_decode((string) @file_get_contents(Legacy::templateFile($template)), true);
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
        $data = Legacy::inDisplayOrder($template, $data);
        $sections = [];
        foreach ($data as $key => $props) {
            $hash = md5(json_encode($props));
            $sections[] = $key === 'footer' && isset($refs[$hash])
                ? ['key' => 'footer', 'ref' => $refs[$hash]]
                : ['key' => (string) $key, 'type' => (string) $key, 'props' => $props];
        }

        return $sections;
    };

    foreach (Legacy::TEMPLATES as $template => [$folder, $default]) {
        $data = json_decode((string) @file_get_contents(Legacy::templateFile($template)), true);
        if (! is_array($data)) {
            continue;
        }

        if ($force || ! is_file($pages->root("templates/{$template}.json"))) {
            $pages->saveTemplate($template, ['name' => Str::headline($template).' page', 'sections' => $toSections($data, $template)]);
            $this->line("Template {$template}");
        }

        foreach (File::glob(Legacy::path("json/{$folder}/*.json")) as $file) {
            $name = basename($file, '.json');
            if (! preg_match(PageBuilder::NAME, $name) || ($pages->exists($template, $name) && ! $force)) {
                continue;
            }

            $pageData = json_decode((string) file_get_contents($file), true);
            if (! is_array($pageData) || array_is_list($pageData)) {
                continue;
            }

            File::delete($pages->root("pages/{$template}/{$name}.json"));
            $pages->createPage($template, $name);
            $pages->savePage($template, $name, ['sections' => $toSections($pageData, $template)]);
            $pages->publish($template, $name, 'import');
            $this->line("Page {$template}/{$name}");
        }
    }

    foreach (array_keys(Legacy::MENUS) as $menu) {
        if ($force || ! is_file($menus->root("{$menu}.json"))) {
            $menus->importLegacy($menu) && $this->line("Menu {$menu}");
        }
    }

    $this->info('Done.');
})->purpose('Bring page and menu files in the old CMS layout into the page and menu builder');

Artisan::command('app:backup', function () {
    $path = Backup::make();
    $this->info('Backup written to '.$path.' ('.number_format(filesize($path) / 1024, 1).' KB). Keeping the newest '.config('cms.backup_keep').'.');
})->purpose('Zip the data and content folders into the backup folder (CMS_BACKUP_PATH)');

/*
| Turns new mail in the support mailbox into tickets (CMS_SUPPORT_MAIL_*). The scheduler
| runs it every five minutes while the mailbox is set up and switched on.
*/
Artisan::command('app:support-mail {--limit=50}', function (SupportMailbox $mailbox) {
    if (! SupportMail::enabled()) {
        $this->warn('Support by email is switched off (CMS_SUPPORT_MAIL_ENABLED).');

        return 0;
    }
    if (! $mailbox->configured()) {
        $this->warn('The support mailbox is not set up (CMS_SUPPORT_MAIL_IMAP_HOST and _USERNAME).');

        return 0;
    }

    try {
        $done = $mailbox->check(fn (array $mail) => SupportMail::ingest($mail, 'imap'), (int) $this->option('limit'));
    } catch (Throwable $e) {
        Log::error('Support mailbox could not be read: '.$e->getMessage());
        $this->error('The support mailbox could not be read: '.$e->getMessage());

        return 1;
    }

    $counts = collect($done)->countBy('action');
    $this->info(sprintf('%d new tickets, %d replies, %d skipped.', $counts['created'] ?? 0, $counts['replied'] ?? 0, $counts['skipped'] ?? 0));

    return 0;
})->purpose('Turn new mail in the support mailbox into support tickets');

// Runs with `php artisan schedule:run` every minute from cron, or `php artisan schedule:work`.
Schedule::command('app:backup')->dailyAt('02:30')->withoutOverlapping();
Schedule::command('app:support-mail')->everyFiveMinutes()->withoutOverlapping()
    ->when(fn () => SupportMail::enabled() && app(SupportMailbox::class)->configured());
