# Sahabat Perjalanan

A Laravel 13 application for Sahabat Perjalanan, a car-rental business in Depok.

## Local setup

1. Copy `.env.example` to `.env` if you do not already have a local `.env`.
2. Set `DB_CONNECTION=mysql`, `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD` to the MySQL credentials configured in Laragon. The project does not assume that creating the database in a client connected Laravel to it.
3. Generate an application key with `php artisan key:generate`.
4. Install frontend packages with `npm install`, then build assets with `npm run build`.
5. To create the application tables and load the official fleet prices, run `php artisan migrate --seed` only after confirming the database settings and backing up any existing database.
6. To provision the admin account, set `ADMIN_NAME`, `ADMIN_EMAIL`, and a strong `ADMIN_PASSWORD` in the local `.env` before seeding. The seeder does not create an admin with hard-coded credentials.
7. Run `php artisan storage:link` to publish public vehicle images. Payment proofs remain on a separate private disk.
8. Start the application with `php artisan serve`.

The local `.env` is intentionally not changed by this project setup; configure and verify the actual MySQL credentials locally before running migrations.

## Business data

- Fleet prices are sourced from the client price list and stored in `pricings`.
- Pricing fields left empty mean the rate is not available; chauffeur rates are not inferred from self-drive rates.
- The admin can update rates at `/admin/login` after an admin account has been provisioned.
- Daily, weekly, and monthly figures are displayed exactly as provided.
- Booking duration is the calendar-day difference, with same-day pickup/return counting as one day. Available 30-day, 7-day, and 1-day tariffs are combined to find the lowest total for the duration. This 30-day monthly-package convention is an application rule and should be confirmed by the business before live bookings.
- Booking requests are pending admin review, use an exclusive private tracking token, snapshot the rate at submission, and hold overlapping dates for the configured `BOOKING_HOLD_HOURS` (default 24 hours). Rejected, cancelled, completed, and expired bookings do not block availability.
- Manual transfer proof uploads use a private disk and are reviewable only by admins. Bank account details are not invented; customers are directed to ask the official WhatsApp contact.
- Run `php artisan schedule:work` during local development, or configure Laravel's scheduler to invoke `php artisan schedule:run` every minute in production, so expired booking holds are released automatically.
- Rental terms, the operating address, and the official WhatsApp contact are shown on the customer pages.
