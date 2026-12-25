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

    /*
    | Spam protection on the public forms (enquiry, support ticket, sign-up, email codes).
    | People who aren't signed in must confirm their email with a code first.
    */
    'forms' => [
        'min_seconds' => (int) env('CMS_FORM_MIN_SECONDS', 3),
        'max_links' => (int) env('CMS_FORM_MAX_LINKS', 3),
        'per_email_hour' => (int) env('CMS_FORM_PER_EMAIL_HOUR', 10),
        'codes_per_email_hour' => (int) env('CMS_EMAIL_CODES_PER_HOUR', 5),
        'code_minutes' => (int) env('CMS_EMAIL_CODE_MINUTES', 10),
        'verified_minutes' => (int) env('CMS_EMAIL_CODE_KEEP_MINUTES', 60),
    ],

    /*
    | The "not a robot" check on public forms: altcha (default, runs on this site, no
    | cookies), turnstile (Cloudflare, for visitors who allow it; others get ALTCHA) or none.
    */
    'captcha' => [
        'provider' => env('CMS_CAPTCHA', 'altcha'),
        'altcha_cost' => (int) env('CMS_ALTCHA_COST', 1000),
        'altcha_min' => (int) env('CMS_ALTCHA_MIN', 300),
        'altcha_max' => (int) env('CMS_ALTCHA_MAX', 1500),
    ],

    /*
    | Support tickets from email, next to the support form (see README, "Support by email").
    */
    'support_mail' => [
        'enabled' => (bool) env('CMS_SUPPORT_MAIL_ENABLED', false),
        // The support address customers write to; ticket emails ask for replies to go here.
        'address' => env('CMS_SUPPORT_MAIL_ADDRESS'),
        'per_sender_hour' => (int) env('CMS_SUPPORT_MAIL_PER_SENDER_HOUR', 10),
        'imap' => [
            'host' => env('CMS_SUPPORT_MAIL_IMAP_HOST'),
            'port' => (int) env('CMS_SUPPORT_MAIL_IMAP_PORT', 993),
            'encryption' => env('CMS_SUPPORT_MAIL_IMAP_ENCRYPTION', 'ssl'),
            'validate_cert' => (bool) env('CMS_SUPPORT_MAIL_IMAP_VALIDATE_CERT', true),
            'username' => env('CMS_SUPPORT_MAIL_IMAP_USERNAME'),
            'password' => env('CMS_SUPPORT_MAIL_IMAP_PASSWORD'),
            'folder' => env('CMS_SUPPORT_MAIL_IMAP_FOLDER', 'INBOX'),
            'done_folder' => env('CMS_SUPPORT_MAIL_IMAP_DONE_FOLDER'),
        ],
        // At least 16 characters; sent as X-Inbound-Secret or the basic auth password.
        'webhook_secret' => env('CMS_SUPPORT_MAIL_WEBHOOK_SECRET'),
    ],

    /*
    | The MCP connector at /api/mcp (see README, "MCP connector").
    */
    'mcp' => [
        'enabled' => (bool) env('CMS_MCP_ENABLED', true),
        'allowed_origins' => env('CMS_MCP_ALLOWED_ORIGINS', ''),
        'per_minute' => (int) env('CMS_MCP_PER_MINUTE', 60),
        'writes_per_minute' => (int) env('CMS_MCP_WRITES_PER_MINUTE', 20),
    ],

];
