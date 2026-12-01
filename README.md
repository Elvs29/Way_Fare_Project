# WayFare — Panabo City

WayFare is a PHP/MySQL XAMPP application for static Panabo tricycle routes and fare records. The main app runs directly from this folder; the `laravel/` directory contains Laravel integration counterparts. Passenger, driver, and admin dashboards are separate authenticated pages with server-side role checks. There is no role-preview switcher, live GPS tracking, or online payment flow.

## Start in XAMPP

1. Start **Apache** and **MySQL** in the XAMPP Control Panel.
2. Open `http://localhost/Way_Fare_Project/`. Direct entry points are `/login` and `/register`; role dashboards also work at `/passenger/dashboard`, `/driver/dashboard`, and `/admin/overview.php` (with `/admin/dashboard.php` retained as an Overview alias).
3. On first request, `database/bootstrap.php` creates the MySQL database named `wayfare` and installs the tables and sample rows from `database/database.sql` using XAMPP's default `root` account with a blank password.
4. In phpMyAdmin, open `http://localhost/phpmyadmin/` and select the **wayfare** database. XAMPP stores its live database files under `C:\xampp\mysql\data\wayfare`; do not edit those files by hand. The SQL source stays in this project so the app can initialize or recreate the schema.

If you configured a MySQL password or another database name, set `WAYFARE_DB_HOST`, `WAYFARE_DB_NAME`, `WAYFARE_DB_USER`, and `WAYFARE_DB_PASS` for PHP or update the defaults in `database/bootstrap.php`. The MySQL account needs permission to create the database and tables on first load.

## Local sign-in accounts

These accounts are seeded for local setup. All require a password change on first sign-in.

| Role | Email | Initial password |
| --- | --- | --- |
| Admin | `admin@wayfare.local` | `Admin@WayFare2026` |
| Passenger | `passenger@wayfare.local` | `Passenger@WayFare2026` |
| Driver | `driver@wayfare.local` | `Driver@WayFare2026` |

Registration supports passengers, drivers, and admins. Driver details start with pending verification. Admins can verify or reject Driver profiles from the Driver approval panel. Only active, verified Drivers can answer ride requests. To create an Admin account, select **Admin** in Register and enter the current password of an existing active Admin in the authorization field. This prevents an unauthenticated visitor from granting themselves Admin access.

## Route and tariff data

The database contains all 40 Panabo barangays and the three route corridors supplied for the project. The New Pandan-Gredu-Panabo Public Market-DNSC route includes the kilometer markers provided. For the Gredu-Cagangohan and San Francisco-Public Market routes, the examples did not include the intermediate landmark kilometer markers. Those markers are shown as unavailable and cannot be selected as fare endpoints; the calculators use the supplied full-route totals. No extra routes or kilometers are guessed.

More corridors can be loaded by importing a complete route dataset into MySQL. The Admin route directory has no manual route creation or approval form; Admins can temporarily suspend or reactivate a preloaded route. Booked endpoint pairs are summarized automatically from passenger requests.

The default fare matrix mirrors the shared Panabo schedule: PHP 15 regular or PHP 13 discounted for the first 3 km, then PHP 2 per started succeeding kilometer. The stored 13.33% discount applies to the base fare, producing PHP 13 from PHP 15; succeeding kilometer charges stay unchanged. Admins can update the matrix, which activates immediately. Passenger and Driver dashboards poll for the new matrix every 12 seconds. Historical logs retain their original fare snapshots.

## Role-protected pages

- `/passenger/dashboard.php` — only the signed-in passenger's fare records and summaries.
- `/driver/dashboard.php` — only the signed-in driver's verified trip log.
- `/admin/dashboard.php` — route and fare management, account status controls, global reports, and CSV export.
- `dashboard.php` — redirects a signed-in account to its own role dashboard.

Every role page checks the active user and role on the server. Fare-log and ride-request writes recalculate fares on the server, take identity from the session, and apply CSRF validation. Passengers can request rides on active routes; verified Drivers can accept or decline, and a request can be claimed only once. Passenger and Driver dashboards refresh ride statuses automatically. The Admin booking feed shows booking details as requested; the Passenger and Driver action endpoints remain role-restricted. Passengers can cancel their pending requests. The Admin account-management form creates passenger or driver accounts; Admin registration is separately authorized by an existing Admin password.

## Laravel integration files

`laravel/app/Http/Middleware/RoleMiddleware.php`, `laravel/routes/web.php`, the Laravel controllers, `User` model, and `FareQuote` service provide Laravel counterparts using the same MySQL schema. Copy these into a Laravel project that uses this schema, register the `role` middleware alias, and add Blade views in `resources/views` before pointing a Laravel app at these routes. The standalone PHP app in the project root is the runnable XAMPP implementation.

For deployment, replace local seed credentials, use a least-privilege MySQL account, serve over HTTPS, and bundle Tailwind/CSS assets locally.
