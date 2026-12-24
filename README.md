# small-business-cms

A small business CMS: public landing pages, an admin panel to edit them, employee and
business registration with agreement PDFs, support tickets, enquiries and invoices.

- **Back end:** Laravel 13 (PHP 8.3 or newer). Data is kept in JSON files, so no database is needed.
- **Front end:** Vue 2.7 with Vuetify 2 (site and admin panel) and React 16 (registration forms), built with Vite.

## Repository layout

This is a monorepo with npm workspaces:

| Folder | What it is |
| --- | --- |
| `apps/api` | Laravel 13 app: JSON content, page and menu builder API, registrations, tickets, invoices. Its web root is `apps/api/public`. |
| `apps/web` | Nuxt 4 front end with server rendering (being built; it reads the content through the Laravel API). |
| `packages/content-schema` | Shared JSON schemas, types and checks for pages, sections, templates, menus and site settings. |

The Laravel app's current Vue 2 build in `apps/api` installs on its own (not as a workspace) until Nuxt replaces it,
so its Vue 2 packages never mix with Nuxt's Vue 3.

## Requirements

- PHP 8.3 or newer and Composer
- Node.js 26.15.1 (the current LTS, pinned in `.nvmrc`) with npm 11

### Node with nvm

```sh
# Install nvm 0.40.8, or update an older nvm the same way
curl -o- https://raw.githubusercontent.com/nvm-sh/nvm/v0.40.8/install.sh | bash
# Open a new terminal, then from the repository root:
nvm install      # installs the version in .nvmrc
nvm use
npm install -g npm@11
node -v          # v26.15.1
```

## Setup

```sh
npm run setup                     # npm install for the workspaces, then composer and npm install in apps/api
cp apps/api/.env.example apps/api/.env
php apps/api/artisan key:generate
npm run build:api                 # the current Vue 2 front end (apps/api/public/build)
npm run dev:api                   # Laravel on http://127.0.0.1:8000
```

Fill in the mail, MSG91 and Twilio settings in `apps/api/.env` as needed. Never commit `.env`.

## Tests

```sh
npm test            # Laravel tests, content schema checks and Nuxt tests
npm run test:api    # Laravel only
```

## Nuxt front end (apps/web)

The public pages are rendered on the server by Nuxt from the page builder JSON. The Nuxt server is the
site's front door: it answers the pages, `sitemap.xml`, `robots.txt`, `llms.txt` and `llms-full.txt`,
and passes every other address (the JSON API, files, sign-in, registration, tickets, invoices and the
screens not moved yet) on to Laravel, so the whole site runs on one address.

```sh
cp apps/web/.env.example apps/web/.env    # NUXT_LARAVEL_URL and NUXT_PUBLIC_SITE_URL
npm run dev:api                           # Laravel on http://127.0.0.1:8000
npm run dev:web                           # Nuxt on http://localhost:3000
```

### Page and menu builder screens

Sign in at `/login` with an admin account, then open `/builder`:

- **Pages:** every page by template. Drag sections by their handle to reorder them; edit a section with plain
  fields or as JSON; link a shared section, copy one, save a section as shared, or make a linked section this
  page's own copy. The Details and SEO tab holds the title, draft or published status, SEO fields and FAQ entries.
- **Shared sections:** edit once and every page that links the section changes; see which pages use it.
- **Templates:** the starting sections for each kind of page; new pages copy them.
- **Menus:** drag items to reorder, drop them under another item to nest (up to 4 levels), and link items to
  builder pages or addresses.
- **Site and SEO:** site-wide defaults, organisation details and the llms.txt summary.

### Running in production

1. Run Laravel as today (PHP-FPM with the web root at `apps/api/public`), reachable from the Nuxt server,
   for example on `http://127.0.0.1:8000`.
2. Build Nuxt with `npm run build:web` and start its Node server, for example with systemd or pm2:

   ```sh
   NUXT_LARAVEL_URL=http://127.0.0.1:8000 NUXT_PUBLIC_SITE_URL=https://www.example.com PORT=3000 \
     node apps/web/.output/server/index.mjs
   ```

3. Point your public web server (nginx, Apache or a load balancer) at the Nuxt server on port 3000.
4. Set `TRUSTED_PROXIES=127.0.0.1` in `apps/api/.env` so Laravel trusts the forwarded host and scheme.

### SEO

Each page's title, description, share image, canonical address, noindex and FAQ entries come from its
`seo` fields, with `site.json` filling the gaps. The server renders the meta tags, Open Graph and Twitter
tags, a canonical link and JSON-LD (Organization, WebSite, WebPage, BreadcrumbList and, when a page has
FAQ entries or FAQ sections, FAQPage). `sitemap.xml` lists published pages that are not noindex, and
`llms.txt` / `llms-full.txt` are built from the same pages.

## Where the data lives

| Data | Folder | Served to browsers? |
| --- | --- | --- |
| Page content, menus, themes, tickets | `public/json` | Yes, the front end reads these |
| Admin accounts, registrations, signatures, agreement PDFs, enquiries, invoices, products | `storage/app/private` | No |

## Page and menu builder

Everything stays in JSON files under `apps/api/public/json/builder`:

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

1. Back up `public/json` before you pull. After this version the Laravel web root is `apps/api/public`, so point your web server there.
2. Pull, then run `composer install`, `npm install --ignore-scripts` and `npm run build` (or use the committed `public/build`).
3. Run `php artisan app:move-private-data` once. It moves accounts, registrations, enquiries,
   invoices and products from `public/json` to `storage/app/private`, deletes the old shared
   email code file and turns any plain-text admin password into a hash.
4. Set a new admin password with `php artisan app:admin-user`, because the old one was public.

