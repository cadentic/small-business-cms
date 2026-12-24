# small-business-cms

A small business CMS: landing pages built from reusable sections, a drag-and-drop page and menu builder,
employee and business registration with agreement PDFs, support tickets, enquiries and invoices.

- **API:** Laravel 13 (PHP 8.3 or newer). Content and data are kept in JSON files, so no database is needed.
- **Front end:** Nuxt 4 with server rendering, Vue 3 and Vuetify 4. It renders every page, including the admin screens.

## Repository layout

This is a monorepo with npm workspaces:

| Folder | What it is |
| --- | --- |
| `apps/api` | Laravel 13 JSON API: page and menu builder content, sign-in, registrations, tickets, enquiries, invoices and uploads. Web root `apps/api/public`. |
| `apps/web` | Nuxt 4 front end with server rendering. It reads and saves everything through the Laravel API. |
| `packages/content-schema` | Shared JSON schemas, types and checks for pages, sections, templates, menus and site settings. |

## Requirements

- PHP 8.3 or newer with the gd extension, and Composer
- Node.js 26.15.1 (the current LTS, pinned in `.nvmrc`) with npm 12

### Node with nvm

```sh
# Install nvm 0.40.8, or update an older nvm the same way
curl -o- https://raw.githubusercontent.com/nvm-sh/nvm/v0.40.8/install.sh | bash
# Open a new terminal, then from the repository root:
nvm install      # installs the version in .nvmrc
nvm use
npm install -g npm@12
node -v          # v26.15.1
npm -v           # 12.x
```

## Setup and development

```sh
npm run setup                             # npm install for the workspaces, then composer install in apps/api
cp apps/api/.env.example apps/api/.env    # fill in mail, MSG91 and Twilio as needed; never commit .env
php apps/api/artisan key:generate
php apps/api/artisan app:move-private-data   # creates the private data folder (and sample transactions)
php apps/api/artisan app:admin-user you@example.com --name=Admin
cp apps/web/.env.example apps/web/.env    # NUXT_LARAVEL_URL and NUXT_PUBLIC_SITE_URL
npm run dev:api                           # Laravel on http://127.0.0.1:8000
npm run dev:web                           # Nuxt on http://localhost:3000 (open this one)
```

The Nuxt server is the site's front door. It renders the pages and answers `sitemap.xml`, `robots.txt`,
`llms.txt` and `llms-full.txt`, and passes everything else (the JSON API, form posts, `/json` content
files and uploads) on to Laravel, so the whole site runs on one address.

## Tests

```sh
npm test             # Laravel tests, content schema checks and Nuxt server-rendering tests
npm run test:api     # Laravel only
npm run test:web     # Nuxt only
```

## Screens

| Address | Who | What |
| --- | --- | --- |
| `/`, `/client_main/...`, `/client_inner/...` and the other page types | Everyone | Pages from the page builder |
| `/login` | Everyone | Sign in. Admins go to `/admin`, employees and businesses to `/account` |
| `/employeeregistration`, `/businessregistration` | Everyone | Sign-up with email code, signature and project details |
| `/enquiry`, `/contact-us`, `/contact`, `/searchfaq`, `/download`, `/forgot-password`, `/whatsapp` | Everyone | Enquiries, support tickets and help pages |
| `/account` | Employees and businesses | Account details, approval status, project, invoices and tickets |
| `/createinvoice`, `/allinvoices` | Signed-in users | Invoices |
| `/admin` | Admins | Dashboard: pages, shared sections, tickets, sign-ups waiting, invoices, enquiries, transactions |
| `/builder/...` | Admins | Page builder, shared sections, templates, menus, images and videos, site and SEO, tickets, registrations, enquiries, products |

The old admin addresses still work: `/admin/formA/{page}`, `/admin/innerForm/{page}` and the other landing-page
forms open the same page in the page builder, `/employee` opens `/account`, and the rest of `/admin/...` opens the dashboard.

### Page and menu builder

- **Pages:** drag sections by their handle to reorder them; edit a section with plain fields or as JSON; upload
  or pick an image or video with the picture button next to a field; link a shared section, copy one, save a
  section as shared, or make a linked section this page's own copy. The Details and SEO tab holds the title,
  draft or published status, SEO fields and FAQ entries.
- **Shared sections:** edit once and every page that links the section changes; see which pages use it.
- **Templates:** the starting sections for each kind of page; new pages copy them.
- **Menus:** drag items to reorder, drop them under another item to nest (up to 4 levels), and link items to
  builder pages or addresses.
- **Images and videos:** upload files (jpg, png, gif, webp and videos) into `apps/api/public/uploads`.
- **Site and SEO:** site-wide defaults, organisation details and the llms.txt summary.

### SEO

Each page's title, description, share image, canonical address, noindex and FAQ entries come from its
`seo` fields, with `site.json` filling the gaps. The server renders the meta tags, Open Graph and Twitter
tags, a canonical link and JSON-LD (Organization, WebSite, WebPage, BreadcrumbList and, when a page has
FAQ entries or FAQ sections, FAQPage). `sitemap.xml` lists published pages that are not noindex, and
`llms.txt` / `llms-full.txt` are built from the same pages.

## Where the data lives

| Data | Folder (under `apps/api`) | Served to browsers? |
| --- | --- | --- |
| Pages (working copies, published copies, history), shared sections, templates, menus, site settings | `content/builder` (or `CMS_CONTENT_PATH`) | Only published pages, through the API |
| Help page content and agreement text | `public/json` | Yes |
| Uploaded images and videos | `public/uploads` (not in git) | Yes |
| Admin accounts, registrations, signatures, agreement PDFs, enquiries, invoices, products, transactions | `storage/app/private` | No |

### Builder files

| File | What it holds |
| --- | --- |
| `templates/{template}.json` | The starting list of sections for each kind of page (main, inner, inner2 to inner4, innerblank, innerblank2) |
| `pages/{template}/{name}.json` | A page's working copy: title, SEO fields, its `sections` list in display order and a `revision` that rises with each save |
| `published/{template}/{name}.json` | What visitors see: the working copy as it was published, with shared sections filled in |
| `history/{template}/{name}/*.json` | The last published versions of each page (`CMS_PAGE_HISTORY`, 10 by default), for restoring |
| `sections.json` | Shared sections. A page links one with `{"ref": "footer"}`; editing it changes every page that links it once those pages are published again |
| `menus/{menu}.json` | A menu tree: each item has a label, optional icon, a link (to a builder page or an address) and `children` |
| `site.json` | Site-wide SEO defaults (name, address, description, share image, organisation, llms.txt summary) |

A section on a page is either its own content (`{"uid", "key", "type", "props"}`), a link to a shared
section (`{"uid", "key", "ref"}`), or a copy of one (`"copied_from"`). New pages start from their template.

The JSON API lives under `/api/builder`. Reads of pages, sections, templates, menus and site settings are
public; everything else needs an admin session: `site`, `templates`, `sections` (with `/usage`),
`pages/{template}/{name}` (with `/order`, `/sections`, `/sections/{uid}/detach` and `/share`),
`menus/{menu}` (with `/move`), `dashboard`, `registrations`, `enquiries`, `transactions` and `media`.

## Running in production

1. Run Laravel with PHP-FPM and the web root at `apps/api/public`, reachable from the Nuxt server,
   for example on `http://127.0.0.1:8000`. Set `TRUSTED_PROXIES=127.0.0.1` in `apps/api/.env`.
2. Build Nuxt with `npm run build` and start its Node server, for example with systemd or pm2:

   ```sh
   NUXT_LARAVEL_URL=http://127.0.0.1:8000 NUXT_PUBLIC_SITE_URL=https://www.example.com PORT=3000 \
     node apps/web/.output/server/index.mjs
   ```

3. Point your public web server (nginx, Apache or a load balancer) at the Nuxt server on port 3000.

## Default admin account

The default admin account is **support@ndedge.com** (name `cadentic_admin`).
Its password is not kept in this repository. Set or change it on the server with:

```sh
php artisan app:admin-user support@ndedge.com --name=cadentic_admin
```

## Upgrading a server that ran the old (Laravel 5.8, Vue 2) version

1. Back up `public/json` before you pull. The Laravel web root is now `apps/api/public`.
2. Pull, then follow Setup above (`npm run setup`, `npm run build`).
3. Run `php artisan app:move-private-data` once. It moves accounts, registrations, enquiries, invoices,
   products and transactions from `public/json` to `storage/app/private`, deletes the old shared email
   code file and turns any plain-text admin password into a hash.
4. If pages or menus were edited in the old admin panel after this upgrade was made, bring them into the
   builder from your backup: `php artisan app:builder-import --force --from=/path/to/backup/public`.
   The repository keeps a copy of the old files as they stood at the upgrade in `apps/api/database/legacy-content`.
5. Set a new admin password with `php artisan app:admin-user`, because the old one was public.
