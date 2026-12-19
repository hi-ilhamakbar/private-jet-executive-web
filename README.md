# Private Jet Executive

A lightweight, server-rendered PHP foundation for Private Jet Executive. It is designed for conventional PHP/cPanel hosting and keeps application code separate from the public web root.

## Foundation included

- Responsive shared header, footer, navigation, typography, buttons, and layout tokens
- Brand assets in `public/assets/images/` (WebP for the site; PNG copies of the logo and hero for the PDF invoice and social sharing)
- Simple PHP routing with home, placeholder, 404, and safe generic-error views
- Per-page title, description, canonical, Open Graph, and Twitter metadata
- `robots.txt`, initial sitemap, security response headers, and a restrictive baseline CSP
- Secret-safe `.env.example` and Git ignores

## Requirements

- PHP 8.1 or newer
- Apache with `mod_rewrite` for clean URLs in the supplied `.htaccess`
- A document root that points to the `public/` directory

## Local development

From the repository root, run:

```powershell
php -S localhost:8000 -t public
```

Then open `http://localhost:8000`.

## Project structure

```text
app/Core/                 Routing and rendering primitives
public/                   Web-accessible entry point and assets
templates/layouts/        Shared document layout
templates/partials/       Shared header and footer
templates/pages/          Page views
```

## Configuration and deployment

Never commit SMTP, database, API, or server credentials. Copy `.env.example` to a secret location outside `public_html`, configure real environment variables there, and ensure it is unreadable by the web server's public path.

### cPanel deployment where document roots must remain under `public_html`

Keep the Git repository outside the public web root, for example at:

```text
/home/ACCOUNT/repositories/private-jet-executive-web
```

Copy the **contents** of its `public/` directory—not the `public` folder itself—to the domain document root, for example:

```text
/home/ACCOUNT/public_html/privatejetexecutive.com
```

In that document root, copy `runtime-config.example.php` to `runtime-config.php` and set `app_root` to the repository's absolute path. The runtime configuration is ignored by Git and blocked from direct HTTP access. The entry point also recognizes `PJE_APP_ROOT` when the server makes environment variables available.

Do not copy `app/` or `templates/` inside the domain document root; keeping them in the repository prevents public access.

For production, enable HTTPS and add `Strict-Transport-Security` at the web-server level after HTTPS is verified. Revisit CSP when third-party integrations (airport search, analytics, maps, or payment services) are introduced.

## Next implementation phase

The contact and charter pages include server-side validation, CSRF tokens, honeypot protection, session-backed arithmetic CAPTCHA, rate limiting, reference numbers, and SMTP delivery via PHPMailer.

Airport and city lookup is routed through `public/api/airports.php`. The endpoint validates each query, applies a session rate limit, releases the session lock before calling upstream, uses a short server-side cURL timeout, and forwards the request to RateHawk without exposing credentials in browser code. The cPanel deployment configuration includes this endpoint.

### SMTP production setup

Production dependencies (Dompdf and PHPMailer) are committed in `vendor/`, so the server needs no terminal or Composer: pulling the repository in cPanel Git Version Control is enough. After changing `composer.json`, refresh the folder on a development machine and commit it:

```powershell
composer update --no-dev --optimize-autoloader
```

Then delete the libraries' own test folders before committing: `find vendor -type d \( -name tests -o -name test \) -prune -exec rm -rf {} +`.

Create `/home/ACCOUNT/privatejetexecutive-config/.env` outside `public_html` by copying `.env.example`, then set the real `SMTP_PASSWORD`. Alternatively, set `PJE_ENV_PATH` to an absolute path to that file through the hosting environment. Never place the real `.env` in the repository or document root.

The application sends the customer confirmation from `MAIL_FROM`, uses `MAIL_REPLY_TO` for replies, and BCCs the addresses in `MAIL_BCC_1` and `MAIL_BCC_2`. Configure SPF, DKIM, and DMARC with the actual email provider before enabling production use.

### Invoice administration

The protected invoice workspace is available at `/admin/invoices`. Set `ADMIN_USERNAME` and a PHP password hash in the secret `.env` outside `public_html`; never store an admin password in source control. Generate a hash locally with:

```powershell
php -r "echo password_hash('choose-a-strong-password', PASSWORD_DEFAULT), PHP_EOL;"
```

Create a MySQL or MariaDB database and database user in cPanel, then place `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD` in the same secret `.env`. Import `database/migrations/001_create_invoices.sql` through phpMyAdmin before using the workspace. Existing installations should apply each newer migration once: `002_add_invoice_due_at.sql`, `003_add_invoice_recipient.sql`, then `004_add_invoice_recipient_contact.sql`. Every installation must also import `005_create_rate_limit_hits.sql`: the enquiry forms (5 per 10 minutes) and admin sign-in (10 failures per 15 minutes) count attempts per IP address in that table. Only a SHA-256 hash of the IP is stored, and rows are deleted after one day. Also import `006_create_page_views.sql` for the cookieless visitor statistics shown under Admin → Visitor statistics (page, referring site, device type, country and a daily-changing anonymous ID; no IP or cookie is stored). Then import `007_add_page_view_country.sql`. The country is looked up on the server from `data/geoip-v4.bin` and `data/geoip-v6.bin`, built from the CC0 [geo-whois-asn-country](https://www.npmjs.com/package/@ip-location-db/geo-whois-asn-country) data. To refresh it a few times a year: `npm pack @ip-location-db/geo-whois-asn-country`, unpack it, run `php tools/build-geoip.php <unpacked folder>/package`, and commit `data/`. The migration enforces invoice-number uniqueness. Invoice PDFs use the existing SMTP settings: `MAIL_FROM` should be `noreply@privatejetexecutive.com`, with `MAIL_REPLY_TO`, `MAIL_BCC_1`, and `MAIL_BCC_2` set to the required team addresses.

Invoices use Asia/Jakarta for their generated date and follow `#INV/YYMMDD/EEEEE`. The final five digits are epoch-derived; insertion occurs under a unique database key and retries a collision before a PDF is produced. Payment is due within 24 hours, except invoices issued on Friday or Saturday are due on Monday at the same local time. If the outbound flight is before that Monday (a weekend flight), the plain 24 hours apply instead, and payment is never due after the outbound flight time. Monetary values are stored as integer USD cents. PDFs are generated server-side with Dompdf and emailed to the customer. Each row in Recent invoices has Download and Resend buttons, so a failed email never needs a second invoice.

Run the checks with `php tests/run.php`.
