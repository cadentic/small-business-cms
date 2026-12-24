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
