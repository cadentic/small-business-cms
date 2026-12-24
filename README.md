# small-business-cms

A small business CMS: public landing pages, an admin panel to edit them, employee and
business registration with agreement PDFs, support tickets, enquiries and invoices.

- **Back end:** Laravel 13 (PHP 8.3 or newer). Data is kept in JSON files, so no database is needed.
- **Front end:** Vue 2.7 with Vuetify 2 (site and admin panel) and React 16 (registration forms), built with Vite.

## Setup

```sh
composer install
cp .env.example .env
php artisan key:generate
npm install --ignore-scripts
npm run build
php artisan serve
```

Fill in the mail, MSG91 and Twilio settings in `.env` as needed. Never commit `.env`.

## Where the data lives

| Data | Folder | Served to browsers? |
| --- | --- | --- |
| Page content, menus, themes, tickets | `public/json` | Yes, the front end reads these |
| Admin accounts, registrations, signatures, agreement PDFs, enquiries, invoices, products | `storage/app/private` | No |

## Page and menu builder

Everything stays in JSON files under `public/json/builder`:

| File | What it holds |
| --- | --- |
| `templates/{template}.json` | The starting list of sections for each kind of page (main, inner, inner2 to inner4, innerblank, innerblank2) |
| `pages/{template}/{name}.json` | A page: title, status (published or draft), SEO fields and its `sections` list in display order |
| `sections.json` | Shared sections. A page links one with `{"ref": "footer"}`; editing it changes every page that links it |
| `menus/{menu}.json` | A menu tree: each item has a label, optional icon, a link (to a builder page or an address) and `children` |
| `site.json` | Site-wide SEO defaults (name, address, description, share image, organisation, llms.txt summary) |

A section on a page is either its own content (`{"uid", "key", "type", "props"}`), a link to a shared
section (`{"uid", "key", "ref"}`), or a copy of one (`"copied_from"`). New pages start from their template.
Every save also writes the page or menu in the old layout (`public/json/inner/page1.json`, `json/toolbar_menu.json` and so on),
so the current pages keep working, and saves from the old admin forms are brought back into the builder.

The JSON API lives under `/api/builder` (reads are public, writes need an admin session):
`site`, `templates`, `sections` (with `/usage`), `pages/{template}/{name}` (with `/order`, `/sections`, `/sections/{uid}/detach` and `/share`)
and `menus/{menu}` (with `/move`).

To bring the existing page and menu files into the builder (already done in this repository): `php artisan app:builder-import`.

## Default admin account

The default admin account is **support@ndedge.com** (name `cadentic_admin`).
Its password is not kept in this repository. Set or change it on the server with:

```sh
php artisan app:admin-user support@ndedge.com --name=cadentic_admin
```

## Upgrading a server that ran the old (Laravel 5.8) version

1. Back up `public/json` before you pull.
2. Pull, then run `composer install`, `npm install --ignore-scripts` and `npm run build` (or use the committed `public/build`).
3. Run `php artisan app:move-private-data` once. It moves accounts, registrations, enquiries,
   invoices and products from `public/json` to `storage/app/private`, deletes the old shared
   email code file and turns any plain-text admin password into a hash.
4. Set a new admin password with `php artisan app:admin-user`, because the old one was public.

## Tests

```sh
php artisan test
```
