# CPESCDO ORAS · Online Reservation and Appointment System

CPESCDO ORAS is a React 18/Vite client portal and PHP 8.1+/MySQL scheduling API for CPESCDO, Tagum City. The public homepage is `/`, service catalogue `/services`, and the availability calendar `/schedule`. Clients can register at `/signup`, sign in at `/login`, and manage bookings under `/my`. Admins use `/admin/login`; the calendar is `/admin/dashboard` and the review queue is `/admin/requests`. A superadmin manages division-head accounts at `/admin/accounts`; there is no public admin registration or admin link in the public navigation.

## Local XAMPP setup

1. Start **Apache** and **MySQL** in the XAMPP Control Panel.
2. Create the `schedpro` database and import `database/schema.sql` for a fresh install. To upgrade an existing database, back it up and apply the existing migrations in their required order. Apply `database/migrations/20261205_booking_file_prebook_scope.sql` after `database/migrations/20261204_booking_prebooking.sql`, then apply `database/migrations/20261222_booking_signed_noc.sql`; these distinguish post-NOC client documents from the department-head-signed NOC.
3. Create the least-privilege database account using `database/app_user.sql`. Do not use MySQL root for the API.
4. Copy `schedpro-api` to `C:\xampp\htdocs\schedpro-api`. Create the external environment file `C:\xampp\schedpro.env` from `schedpro-api/.env.example`; set a unique database password, exact allowed origin, `APP_PUBLIC_URL` to the client-facing website URL used in decision emails, log path, and `SCHEDPRO_UPLOAD_DIR=C:/xampp/schedpro-uploads`. Keep uploads and configuration outside `htdocs`.
5. Configure `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_ENCRYPTION`, and `MAIL_FROM` in `C:\xampp\schedpro.env` for one SMTP sender account. Emails use **CPESCDO ORAS** as their sender display name. That single sender delivers each code to the email address the client used to sign up or log in; these settings do not limit delivery to the sender's own inbox. For Gmail, enable 2-Step Verification, create a Google App Password, then use `smtp.gmail.com`, port `587`, and `tls`; use your Gmail address for `MAIL_USERNAME` and `MAIL_FROM`, and the App Password for `MAIL_PASSWORD` (never your normal Gmail password). Keep these secrets outside `htdocs` and never commit them. Signup verification and every client login require an emailed six-digit code (10-minute expiry, five attempts), even in development mode. `APP_ENV=development` only enables the existing localhost-only password-recovery test path; it does not bypass sign-in verification.
6. In `C:\xampp\php\php.ini`, enable the `zip` extension for DOCX/XLSX package validation and DOCX previews. Configure uploads to accept five files of up to 5 MB each (`file_uploads=On`, `upload_max_filesize=5M`, `post_max_size=26M`, `max_file_uploads=5`). Restart Apache and ensure the Apache account can write to the upload and log directories.
7. Install the Composer dependencies from the API directory if needed:

   ```powershell
   Set-Location C:\xampp\htdocs\schedpro-api
   & C:\xampp\php\php.exe C:\xampp\php\composer.phar install --no-interaction
   ```

   For a fresh install, create the initial superadmin with `& C:\xampp\php\php.exe .\setup\create-admin.php` (run from `C:\xampp\htdocs\schedpro-api`). This script is CLI-only, and Apache denies the `setup` directory. Existing admin accounts become superadmins when the migration is applied. There is no public admin registration endpoint.
8. Open a terminal in `frontend` and run:

   ```sh
   npm install
   npm run dev
   ```

   Open `http://localhost:5173/`. Vite proxies `/api` to XAMPP so API calls and role-specific HttpOnly session cookies use the same origin.

## Google sign-in setup

1. In the [Firebase Console](https://console.firebase.google.com/), create or select a project. Under **Authentication → Sign-in method**, enable **Google**. Add `localhost` and your production hostname under **Authentication → Settings → Authorized domains**. For the VS Code forwarded frontend used here, add `mrjtglg3-5173.asse.devtunnels.ms` (hostname only, no scheme or path).
2. Register a **Web app** in that project and copy its API key, auth domain, project ID, and app ID into `frontend/.env.local` (create the file from `frontend/.env.example`). Restart Vite after changing environment values.
3. Set `FIREBASE_WEB_API_KEY` and `FIREBASE_AUTH_DOMAIN` in `C:\xampp\schedpro.env` to the matching Firebase web app values. Client Google sign-in follows the existing email-code flow. Admin accounts use local usernames and passwords; they do not require Google sign-in or a Google email. Ensure PHP's `openssl` extension and `allow_url_fopen` are enabled; the API uses cURL when available and otherwise falls back to verified HTTPS streams.
4. For an existing database, apply `database/migrations/20261120_client_firebase_auth.sql` before enabling client Google sign-in. Admin accounts do not use Google authentication. Fresh installs already include the client Firebase UID columns and division choices.

### Localhost development

The frontend is intended to run at `http://localhost:5173/`, with `/api` proxied to Apache on `http://127.0.0.1/schedpro-api`. Start Apache and MySQL in the XAMPP Control Panel before using client login, signup, or booking APIs. Google sign-in also requires `localhost` to be present in the configured Firebase project's **Authentication → Settings → Authorized domains**; keep `VITE_FIREBASE_AUTH_DOMAIN` set to the Firebase project's `*.firebaseapp.com` domain.

The Firebase web API key is public configuration, not a service-account credential. Do not add a service-account JSON file or private key to the frontend, repository, or chat. Client email/password login and signup remain available. A Google account with a verified email matching an existing client account is linked automatically after the email-code challenge. If you switch Firebase projects, the same Google account receives a new Firebase UID; the API replaces the old link only after that matching email address is verified. A new Google account must provide a phone number and accept the Privacy Notice before the PHP client session is created.

Verification-code issuance is limited to 30 requests per IP address per 15 minutes. When several users access a local development server through one tunnel or proxy, they may share the same IP-based limit.

When an admin approves or declines a booking, CPESCDO ORAS sends a decision email to that booking client's email address using the configured SMTP sender. The email includes the `APP_PUBLIC_URL` website link. New booking submissions do not trigger email; the existing in-app notifications continue to work. If SMTP delivery fails, the decision and in-app notification are still saved, and the admin interface reports that the email could not be sent.

Approved Career Development requests (`Career guidance`) also generate and attach a personalized DOCX confirmation letter to the client's decision email. The generated letter uses the supplied header and footer images; other divisions do not receive this attachment. PHP's `zip` extension is required. To generate a sample confirmation letter and a blank letterhead template locally, run:

```powershell
Set-Location C:\xampp\htdocs\schedpro-api
& C:\xampp\php\php.exe .\bin\generate_career_letter_samples.php
```

The sample files are written to `schedpro-api/examples`.

### Production deployment checklist

- **Hosting:** GitHub is suitable for the source, but GitHub Pages cannot run the PHP API or MySQL. Use a PHP 8.1+/MySQL host with HTTPS. For the supplied live URL, publish the frontend at `/cpescdo-oras/` and make the API reachable on the same origin at `/schedpro-api`. The frontend supports a subpath base; the server must rewrite unknown `/cpescdo-oras/*` browser routes to that directory's `index.html`. The included `.htaccess` does this on Apache; ask the city-managed hosting administrator for the equivalent rewrite rule if the server is Nginx or IIS.
- **Backend configuration:** Copy `schedpro-api/.env.example` to a protected file outside the web root (for XAMPP, `C:\xampp\schedpro.env`). Set `APP_ENV=production`, `APP_ALLOWED_ORIGIN=https://tagumcity.gov.ph` (origin only, no path or trailing slash), and `APP_PUBLIC_URL=https://tagumcity.gov.ph/cpescdo-oras`. Set unique production database credentials, SMTP sender credentials, Firebase web API key/domain, and external log/upload paths. Never use development credentials or commit this file.
- **Managed-host settings:** The PHP API reads the environment file from its configured `SCHEDPRO_ENV_FILE` path or a parent-directory `schedpro.env` location. Ask the host administrator to set `SCHEDPRO_ENV_FILE` if those defaults do not match the host. Replace the XAMPP-specific log/upload paths in the example with real writable directories outside the public web root, and confirm PHP sees HTTPS when TLS is terminated by a reverse proxy so session cookies are marked `Secure`.
- **Frontend configuration:** Copy `frontend/.env.production.example` to `frontend/.env.production`. Confirm `VITE_BASE_PATH=/cpescdo-oras/` and `VITE_API_BASE_PROD=/schedpro-api`, then set the production Firebase web-app values. The Firebase domains currently used by this project are allowed by the static CSP; update `frame-src` in `frontend/public/.htaccess` if using a different Firebase project.
- **Database and administrator:** Create the production database, import `database/schema.sql` for a fresh database or apply all required migrations to an existing one, and create a least-privilege database user. Install PHP dependencies with Composer (`composer install --no-dev --no-interaction --optimize-autoloader`). Create the first superadmin through the CLI-only `setup/create-admin.php` script; never expose setup or create an admin through a public endpoint.
- **PHP and web server:** Enable PDO MySQL, OpenSSL, ZIP, and fileinfo. Configure `file_uploads=On`, `upload_max_filesize=5M`, `post_max_size=26M`, and `max_file_uploads=5`; ensure the web-server account can write to the external upload and log directories. For Apache, enable `mod_rewrite`, `mod_headers`, and `.htaccess` overrides, and keep the included frontend `.htaccess` in the deployed `/cpescdo-oras/` directory. Nginx and IIS ignore `.htaccess`; the host administrator must configure equivalent SPA fallback and security headers.
- **Email and reminders:** Configure and verify SMTP delivery before enabling client signup/login. Run `php bin/send_booking_reminders.php --dry-run` from the API directory, then schedule `php bin/send_booking_reminders.php` once daily using the host's scheduler (Windows Task Scheduler on XAMPP).
- **Build and verify:** From `frontend`, run `npm ci` and `npm run build`, then deploy `dist`. Run the PHP test suite and the manual client/admin workflow in [TESTING.md](./TESTING.md) using dedicated test accounts before accepting real bookings.

## Routes and API

- Guest: `/`, `/services`, `/schedule`, `/signup`, `/login`, `/forgot-password`. Public calendar endpoints return only date, time, and booked/open status. An authenticated client sees the service name and pending/approved status only for their own booking; other clients still see “Booked” only.
- Client: `/my/dashboard`, `/my/bookings`, `/my/notifications`; client sessions use a cookie separate from the admin session. From an open weekday, clients request the full 8:00 AM–5:00 PM office day. A client with a booking can request another service on that same date, but each service can be requested only once per day.
- Admin: `/admin`, `/admin/login`, `/admin/dashboard`, `/admin/requests`, `/admin/users`, `/admin/notifications`; superadmin-only `/admin/accounts`. Division heads have the same scheduling, booking-review, and client-record permissions as the superadmin, but only the superadmin can create, edit, deactivate, or delete division-head accounts. Completed booking requests include reviewer identity for superadmins only.
- Public API: `GET /services/list.php`, `GET /meeting-types/list.php`, public schedule list/day with `public=1`, and month-scoped schedule suggestions (`GET /schedules/suggestions.php?month=YYYY-MM`).
- Client API: `/auth/client/*` (including client Google sign-in and signup-email verification codes for password recovery), `/bookings/create.php`, `/bookings/mine.php`, `/bookings/cancel.php`, role-scoped `/notifications/*`, and owner-checked `/files/download.php` and `/files/receipt.php`.
- Admin API: local username/password authentication through `/auth/login.php`, `/admin/requests/*`, full schedule list/day, role-scoped `/notifications/*`, and authorized file downloads. `/admin/accounts/*` requires an active superadmin session. An optional PDF/JPG/PNG receipt can be uploaded with approval and is only delivered to the booking owner.

All API responses use `{ success, data, message }` except authenticated file downloads. State changes require a role-appropriate CSRF token. Client availability is generated for weekdays only, as full days from 8 AM to 5 PM; weekend dates are blank and booking requests for them are rejected. The initial LRA request shows the original requirements: Letter of Intent, BIR Form 2303, Business Permit, and job-vacancy details. The single SRA offering is Special Overseas Recruitment Activity; its initial requirements are Letter of Intent, latest valid company license, and an approved DMW job order. For pending LRA/SRA requests, admins can verify the original documents and download an editable, A4-sized NOC DOCX using the CPESCDO letterhead, with the employer and activity date prefilled and editable. Separate LRA and SRA letter bodies follow their respective supplied references. Before issuing the NOC, the admin adds the department head's e-signature and uploads the scanned signed copy (PDF or supported image, up to 5 MB); the system then stores it privately, attaches it to the post-NOC email, and makes it available in the client's booking account. LRA clients submit a Mayor's Permit and Accounting Office receipt; SRA clients submit those plus the applicable DMW permit/document. Original-request and signed-NOC files do not count toward the post-NOC client-document requirements, and LRA/SRA requests cannot be finalized until those requirements are reviewed. Booking creation validates and stores attachments privately, locks the day in a database transaction, and rejects overlaps with schedules or approved appointments. Pending requests remain open until approved; approval rechecks availability under the same date lock.

## Validation and tests

Run the frontend production build from `frontend`:

```sh
npm run build
```

Run PHP syntax checks using XAMPP PHP:

```powershell
Get-ChildItem .\schedpro-api -Recurse -Filter *.php | ForEach-Object { & C:\xampp\php\php.exe -l $_.FullName }
```

Run the backend suite from `schedpro-api` with Composer dependencies installed:

```powershell
Set-Location C:\xampp\htdocs\schedpro-api
& C:\xampp\php\php.exe vendor\bin\phpunit tests
```

Follow [TESTING.md](./TESTING.md) for the manual end-to-end guide, and [SECURITY.md](./SECURITY.md) for the security checklist and threat boundaries.
