<?php

return [

    /*
    | Where the private JSON data lives (accounts, registrations, tickets, enquiries,
    | invoices). Point it at a persistent volume in production; it defaults to
    | storage/app/private.
    */
    'data_path' => env('CMS_DATA_PATH') ?: null,

    /*
    | The public site's address (the Nuxt front end), used for links in emails.
    */
    'site_url' => env('CMS_SITE_URL') ?: null,

    /*
    | Extra addresses for staff notices, on top of every staff account that holds the
    | permission. Leave empty to rely on staff accounts only.
    */
    'notify' => [
        'registrations.approve' => env('CMS_REGISTRATIONS_EMAIL') ?: null,
        'tickets.reply' => env('CMS_SUPPORT_EMAIL') ?: null,
        'enquiries.reply' => env('CMS_ENQUIRIES_EMAIL') ?: null,
    ],

    /*
    | Daily backups of the data folders (see `php artisan app:backup`).
    */
    /*
    | Where builder pages, shared sections, templates, menus, published copies and
    | page history are kept. It is outside the public web folder, so drafts can
    | only be read through the API. Point it at a persistent disk in production.
    */
    'content_path' => env('CMS_CONTENT_PATH'),

    /*
    | How many published versions of each page are kept for restoring.
    */
    'page_history' => (int) env('CMS_PAGE_HISTORY', 10),

    'backup_path' => env('CMS_BACKUP_PATH') ?: null,
    'backup_keep' => (int) (env('CMS_BACKUP_KEEP') ?: 14),

];
