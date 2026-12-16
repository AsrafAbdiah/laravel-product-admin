# BandarOS

[![CI](https://github.com/AsrafAbdiah/laravel-product-admin/actions/workflows/ci.yml/badge.svg)](https://github.com/AsrafAbdiah/laravel-product-admin/actions/workflows/ci.yml)

Inventory management for small shops: a multi-tenant SaaS built with Laravel 13.

Each shop (team) gets its own products, categories, stock history and members, fully isolated from other shops.

![BandarOS demo: the landing page, then finding low stock, recording a delivery, and seeing it in the stock history and audit log](docs/screenshots/demo.gif)

<sub>Demo: the landing page → the dashboard flags low stock → filter the product list → record a delivery for an item running out → it's in the stock history with its reason, and in the audit log → dark mode.</sub>

<table>
  <tr>
    <td width="50%"><img src="docs/screenshots/landing.jpg" alt="Public landing page with the shop model and floating stock, team and audit cards"></td>
    <td width="50%"><img src="docs/screenshots/dashboard.jpg" alt="Dashboard with the setup checklist and stock totals"></td>
  </tr>
  <tr>
    <td align="center"><sub>Landing page</sub></td>
    <td align="center"><sub>Dashboard: setup checklist and stock totals</sub></td>
  </tr>
  <tr>
    <td width="50%"><img src="docs/screenshots/products.jpg" alt="Product list with SKU codes, filters, stock badges and bulk actions"></td>
    <td width="50%"><img src="docs/screenshots/team.jpg" alt="Team page with plan usage, members and roles"></td>
  </tr>
  <tr>
    <td align="center"><sub>Products: SKUs, filters, stock badges, bulk actions</sub></td>
    <td align="center"><sub>Team: plan usage, members and roles</sub></td>
  </tr>
  <tr>
    <td width="50%"><img src="docs/screenshots/dashboard-dark.jpg" alt="Dashboard in dark mode"></td>
    <td width="50%" align="center"><img src="docs/screenshots/mobile.jpg" alt="Product list on a phone" width="45%"></td>
  </tr>
  <tr>
    <td align="center"><sub>Dark mode</sub></td>
    <td align="center"><sub>Mobile</sub></td>
  </tr>
</table>

## Features

- **Inventory:** products with photos (lists load small WebP thumbnails; products without a photo get a tile with their initials), SKU codes (unique per shop), categories, search by name or SKU, filters and sorting; trash with restore; Excel/CSV import and export
- **Stock:** every change has a reason (received, sold, damaged or lost, returned by customer, or a stock count) and an optional note such as an invoice number, so the history shows why stock moved; each product has its own low-stock level
- **Teams and roles:** sign up creates your shop; invite members by email; Owner, Admin, Staff and Viewer roles (spatie/laravel-permission in teams mode); switch between shops
- **Security:** two-factor login, email verification, password reset (Fortify); nonce-based Content-Security-Policy and security headers; session management; per-team API rate limits; audit log of every change; expiring API tokens, revoked on password change; spreadsheet exports protected against formula injection; user text escaped in emails
- **Privacy (PDPA):** download your personal data as Excel; delete your account, which also takes your name out of shared shops' audit logs; leave a shop, hand it over to another member, or delete it with everything in it
- **Automation:** low-stock alerts (in-app and email), background imports and exports, weekly stock summary email, scheduled clean-up
- **Plans:** Free (100 products, 2 members, no import) and Pro (unlimited); payments not connected yet
- **REST API** with Sanctum tokens (read-only or read-write), documented with Swagger at `/api/documentation`
- **UI:** warm editorial design system (Instrument Serif, Plus Jakarta Sans, JetBrains Mono; terracotta brand from the logo), an editorial hero with GSAP entrance motion, sidebar app shell, Ctrl+K command palette, dark mode, toasts, confirm dialogs, mobile layouts, keyboard and screen reader support, branded emails and error pages (Blade, Tailwind 4, Alpine.js)
- **Platform admin** (`/admin`, for BandarOS staff): every shop at a glance (sign-ups per week, Free vs Pro, estimated monthly revenue), search and filter shops, change a shop's plan, suspend it, and "log in as" a member to help them, with every action in that shop's audit log
- **Onboarding:** a public website (landing page, pricing built from the real plan limits, terms, privacy) and a "Get your shop set up" checklist for new shops

## Getting started

Requirements: PHP 8.3+ (gd, exif, zip, intl, pdo_mysql, fileinfo), Composer, MySQL/MariaDB, Node 20+.

```bash
composer install
npm install && npm run build
cp .env.example .env && php artisan key:generate
# create a MySQL database "laravel_product_admin" (or edit DB_* in .env)
php artisan migrate --seed
php artisan storage:link
php artisan l5-swagger:generate
php artisan serve
```

For background work and scheduled tasks, also run `php artisan queue:work` and `php artisan schedule:work`. Emails go to `storage/logs/laravel.log` locally. Dates are stored in UTC and shown in Malaysian time; set `BANDAROS_TIMEZONE` for another time zone.

### Demo accounts (password: `password`)

| Email | Shop | Role |
|---|---|---|
| admin@example.com | BandarOS Demo Store (Pro) | Owner |
| manager@example.com | BandarOS Demo Store | Admin |
| staff@example.com | BandarOS Demo Store | Staff |
| user@example.com | BandarOS Demo Store | Viewer |
| siti@example.com | Kedai Kopi Siti (Free) | Owner |
| platform@example.com | none: BandarOS staff | Platform admin (`/admin`) |

## Roles

| Permission | Owner | Admin | Staff | Viewer |
|---|:-:|:-:|:-:|:-:|
| View products, dashboard, export | ✓ | ✓ | ✓ | ✓ |
| Create and edit products, adjust stock, import | ✓ | ✓ | ✓ | |
| Delete, trash, categories | ✓ | ✓ | | |
| Invite members, change roles, audit log | ✓ | ✓ | | |
| Change the plan, hand over or delete the shop | ✓ | | | |
| Leave the shop | after handing over | ✓ | ✓ | ✓ |

## API

Log in with `POST /api/login` (or create a token under Account settings > API tokens) and send `Authorization: Bearer <token>`. Accounts with two-factor login must also send `code` (the 6-digit code, or a recovery code), and the email address must be verified. Requests act on your current shop. Read-only tokens get 403 on anything that changes data.

A till or online store can record each sale as it happens:

```http
POST /api/products/42/stock-adjustments
{ "reason": "sold", "quantity": 2, "note": "Order 5531" }
```

The reasons are `received`, `sold`, `damaged`, `returned` and `counted` (sets stock to the number counted). Taking away more than is in stock gets a 422.

Tokens expire: login tokens after 30 days, personal tokens after 30 days, 90 days or a year (your choice). Changing or resetting your password revokes all of them. Full interactive docs are at `/api/documentation`.

## How it works

- **Multi-tenancy:** a `BelongsToTeam` trait adds a global scope (`team_id = current team`) and fills `team_id` on new rows. `SetCurrentTeam` middleware sets the team for each request, and runs *before* route model binding, so another shop's records return 404. Validation rules are team-scoped too (`TeamRule`).
- **Authorization:** policies check the role's permissions in the current team plus plan limits, and return clear "upgrade" messages.
- **Stock history:** a model observer records every stock change, labelled with Laravel `Context` (an import, a sale, a delivery...). Adjusting stock locks the product's row in a transaction (`lockForUpdate`), so two sales at the same moment can't overwrite each other, and stock never goes below zero. The low-stock alert fires only when stock *crosses* the product's own level, not on every change below it.
- **Audit log:** spatie/laravel-activitylog, scoped per team. Entries that name another person also keep a template (`removed :member`) and that person's id, so the name can be erased later without losing the entry.
- **Deleting accounts and shops:** runs in one transaction with the shop's row locked, so a shop always has exactly one owner and nobody can join one while it is being deleted. Files are removed only after the commit, since they can't be rolled back. A test searches every table for the person's name and email afterwards.
- **Photos:** uploading one also saves a 200px WebP copy for lists, turned the right way up using the photo's EXIF data. Run `php artisan bandaros:make-thumbnails` once for photos uploaded before this existed.
- **Platform admin:** `/admin` deliberately skips the `team` middleware so it can see every shop, and has its own gate instead: anyone who isn't a platform admin gets a 404, and two-factor login is required unless `BANDAROS_ADMIN_REQUIRES_2FA=false` (as in the local demo). Make an admin with `php artisan bandaros:make-admin you@example.com`. "Log in as" asks for the admin's password again, shows a banner, ends by itself after 30 minutes, blocks password, 2FA and API-token changes, and is written to the shop's own audit log so its owner can see it. Members of a suspended shop are blocked on the web and the API.
- **Tests:** 366 PHPUnit tests, including tenant-isolation and role-matrix suites. Pint and Larastan (level 5) run in CI (`.github/workflows/ci.yml`).

```bash
php artisan test
vendor/bin/pint --test
vendor/bin/phpstan analyse
```

## Deploying

Set `APP_URL`, `DB_*`, `MAIL_*` and `QUEUE_CONNECTION=database` in `.env`. Run `php artisan migrate --force`, `php artisan storage:link` and `php artisan optimize`; keep a queue worker running (e.g. Supervisor); add one cron entry: `* * * * * php artisan schedule:run`. Serve over HTTPS so HSTS is sent.

## Roadmap

Passkey login, Stripe billing for Pro, product variants, multi-location stock.
