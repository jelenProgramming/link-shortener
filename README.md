# Shortify API

Laravel backend for a URL shortener. You give it a long URL, it gives you a short slug, and every
visit of the short link is logged (referrer, user agent, truncated IP) so the dashboard can show
clicks by day, top referrers and recent visits.

- Frontend (React + Vite): [link-shortener-web](https://github.com/jelenProgramming/link-shortener-web), live at https://linkshort-web-six.vercel.app
- Stack: PHP 8.4, Laravel 13, Sanctum (bearer tokens), SQLite locally / Postgres in production

## Endpoints

Public:

```
POST   /api/register          { name, email, password }  -> { user, token }
POST   /api/login             { email, password }        -> { user, token }
POST   /api/links             { url, slug? }  create a link (owned by you if you send a token)
GET    /api/links/{slug}      link + stats (total, by_day, top_referers, recent)
GET    /{slug}                the redirect itself (302) and logs a click
```

Needs `Authorization: Bearer <token>`:

```
GET    /api/links             your own links with click counts
DELETE /api/links/{slug}      delete a link you own (403 if it's not yours)
GET    /api/me
POST   /api/logout
```

Creating a link while logged out works too (same as bit.ly), it just has no owner, so it never shows
up in anyone's list and nobody can delete it.

## Click data

- The IP is truncated before it's saved: last octet zeroed for IPv4, only the first 64 bits kept for
  IPv6. Good enough for rough analytics, not a precise fingerprint.
- `clicks:prune` deletes clicks older than 90 days (`--days=` to change it). It's scheduled daily in
  `routes/console.php`, so on a server it needs `php artisan schedule:run` in cron.
- `clicks.created_at` is indexed, because the stats endpoint filters the last 30 days on every request.

## Running it locally

Needs PHP 8.4 and Composer.

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
php artisan serve
```

The API is then on http://127.0.0.1:8000, which is also the default `VITE_API_URL` of the frontend.

```bash
php artisan test                  # feature tests: auth, link CRUD, ownership, redirect + clicks, prune
php artisan clicks:prune --days=90
```

## Deploying

The `Dockerfile` builds a PHP 8.4 image and serves the app with PHP's built-in server through
`router.php` (why not `artisan serve` is explained in that file). Set `APP_KEY`, and for a database
that survives redeploys `DB_CONNECTION=pgsql` + `DB_URL`. The allowed frontend origins are in
`config/cors.php`.
