<?php

namespace App\Providers;

use App\Access\Access;
use App\Access\Permissions;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        // PDFs (agreements, invoices) are built from our own templates: no scripts, PHP or remote files.
        config([
            'dompdf.options.enable_javascript' => false,
            'dompdf.options.enable_remote' => false,
            'dompdf.options.enable_php' => false,
        ]);

        // One gate per permission. The app has no Laravel users, so the user argument is
        // optional and the session's account decides (see App\Access\Access).
        foreach (array_keys(Permissions::ALL) as $permission) {
            Gate::define($permission, fn ($user = null) => Access::can($permission));
        }

        // Record-level checks: staff with the "see all" permission, or the record's owner.
        Gate::define('invoice.view', fn ($user = null, array $invoice = []) => Access::can('invoices.view') || (Access::can('own.invoices') && Access::owns($invoice)));
        Gate::define('ticket.view', fn ($user = null, array $ticket = []) => Access::can('tickets.view') || (Access::can('own.tickets') && Access::owns($ticket)));
    }
}
