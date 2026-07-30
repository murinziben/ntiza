# NTIZA — Digital Agriculture Platform

NTIZA connects farmers to agricultural equipment, expert consultants, and training
resources through a centralized web platform. Farmers can book equipment or expert
services, pay via mobile money (MTN/Airtel), and track bookings; equipment owners,
experts, agents, and admins each have their own dashboard.

## Tech Stack
- PHP (procedural, PDO for MySQL)
- MySQL / MariaDB
- HTML/CSS/JavaScript (no framework)
- PHPMailer (bundled in `vendor/`)
- Xentripay (mobile money payment gateway)

## Requirements
- PHP 8.0+
- MySQL 5.7+ / MariaDB
- Apache (with `mod_rewrite`) — e.g. via XAMPP
- A Xentripay sandbox account (optional, only needed to test payments)

## Local Setup (XAMPP)

1. **Clone the repo** into your XAMPP `htdocs` folder, so the project lives at
   `htdocs/ntiza`:
   ```bash
   cd C:/xampp/htdocs   # or /Applications/XAMPP/htdocs on Mac
   git clone <YOUR_REPO_URL> ntiza
   ```

2. **Start Apache and MySQL** from the XAMPP control panel.

3. **Create the database**:
   - Open `http://localhost/phpmyadmin`
   - Create a new database named `ntiza_db`
   - Go to the **Import** tab, select the `database/ntiza_db.sql` file from this repo,
     and click **Go**.

4. **Check your config** — open `config/database.php`. The local branch should
   already match a default XAMPP setup:
   ```php
   define('DB_HOST', 'localhost');
   define('DB_NAME', 'ntiza_db');
   define('DB_USER', 'root');
   define('DB_PASS', '');
   ```
   Adjust only if your MySQL setup uses a different user/password.

5. **Check `config/constants.php`** — the local `SITE_URL` should already read:
   ```php
   define('SITE_URL', 'http://localhost/ntiza');
   ```

6. **Visit the site**: open `http://localhost/ntiza` in your browser.

7. **Test accounts** — [list your seeded test logins here, e.g.]
   - Admin: `admin@example.com` / `password`
   - Farmer: `farmer@example.com` / `password`
   - (Add whatever test users exist in your `ntiza_db.sql` seed data)

## Payment Testing (Xentripay Sandbox)

Payment (mobile money) is pre-configured with Xentripay **sandbox** keys in
`config/constants.php`. In sandbox mode, no real money moves — you can simulate a
farmer booking equipment and paying via the mobile money flow on the booking page.
To use your own Xentripay sandbox account instead, sign up at
[xentripay.com](https://xentripay.com), and replace the `XENTRIPAY_API_KEY` and
`XENTRIPAY_WEBHOOK_SECRET` values in `config/constants.php`.

## Deployment

This project is deployed at: **[PASTE YOUR LIVE URL HERE]**

To deploy elsewhere:
1. Upload all files to your host's web root.
2. Import `database/ntiza_db.sql` via your host's phpMyAdmin.
3. Update the `IS_LIVE` branch in `config/database.php` with your host's DB
   credentials.
4. Update the live `SITE_URL` branch in `config/constants.php` with your live
   domain/subdomain.

## Project Structure
```
ntiza/
├── admin/        # Admin dashboard (users, equipment, bookings, reports)
├── agent/        # Booking agent dashboard
├── auth/         # Login, register, logout
├── config/       # DB connection, constants, session
├── database/     # SQL schema/dump
├── expert/       # Expert dashboard (availability, consultations, earnings)
├── farmer/       # Farmer dashboard (bookings, payments, profile)
├── functions/    # Shared helper functions (auth, payment, email, etc.)
├── includes/     # Shared header/footer/navbar templates
├── languages/    # English / Kinyarwanda translations
├── owner/        # Equipment owner dashboard
├── pages/        # Public pages (about, contact, equipment, experts, training)
└── vendor/       # PHPMailer library
```

## Known Limitations
- Card payments are not yet implemented (mobile money only).
- [Add any other known issues/limitations here honestly — the rubric explicitly
  rewards mentioning known bugs rather than hiding them.]