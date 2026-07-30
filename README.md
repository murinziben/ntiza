# NTIZA — Digital Agriculture Platform

NTIZA connects farmers to agricultural equipment, expert consultants, and training
resources through a centralized web platform. Farmers can browse and book
mechanization equipment or expert consultations, pay via mobile money (MTN MoMo /
Airtel Money), and track every booking from request to completion. Equipment
owners, agricultural experts, booking agents, and platform admins each get their
own role-specific dashboard.

- **Live demo:** https://darkblue-cormorant-810151.hostingersite.com (custom domain murinziben.tech pending DNS propagation)
- **Video walkthrough:** [https://youtu.be/CAUvU6U0O_c]
- **SRS document:** [https://docs.google.com/document/d/1FA8YsGO39DDkt2ovH1cB_KgpKGFg-t-J/edit?usp=sharing&ouid=116242491105007019091&rtpof=true&sd=true]

---

## Table of Contents
1. [Tech Stack](#tech-stack)
2. [Requirements](#requirements)
3. [Option A: Run with Docker](#option-a-run-with-docker)
4. [Option B: Run with XAMPP](#option-b-run-with-xampp)
5. [Test Accounts](#test-accounts)
6. [Testing Workflow (Step-by-Step)](#testing-workflow-step-by-step)
7. [Payment Testing (Xentripay Sandbox)](#payment-testing-xentripay-sandbox)
8. [Deployment](#deployment)
9. [Project Structure](#project-structure)
10. [Known Limitations](#known-limitations)

---

## Tech Stack
- PHP 8.2 (procedural, PDO for MySQL)
- MySQL 8.0 / MariaDB
- HTML/CSS/JavaScript (no framework)
- PHPMailer (bundled in `vendor/`) for transactional email
- Xentripay (mobile money payment gateway — MTN MoMo & Airtel Money)
- Docker & Docker Compose (optional, alongside XAMPP)

## Requirements
Choose **one** of the two setups below — you don't need both.

**Option A — Docker (recommended, no local PHP/MySQL install needed)**
- Docker Desktop installed and running

**Option B — XAMPP**
- PHP 8.0+
- MySQL 5.7+ / MariaDB
- Apache with `mod_rewrite` enabled

---

## Option A: Run with Docker

1. **Clone the repo**:
   ```bash
   git clone <YOUR_REPO_URL> ntiza
   cd ntiza
   ```

2. **Add the database dump** — create `docker/initdb/` and place the SQL dump
   file inside it (this auto-imports the first time the database container is
   created):
   ```bash
   mkdir -p docker/initdb
   cp database/ntiza_db.sql docker/initdb/
   ```
   > Only ever put **one** `.sql` file in `docker/initdb/`. If both a
   > schema-only file and a full data dump are present, the import will fail on
   > duplicate table errors.

3. **Build and start everything**:
   ```bash
   docker compose up --build
   ```
   First run takes a few minutes (pulling images, installing PHP extensions,
   importing the database). Leave the terminal running — you'll see MySQL log
   `ready for connections` once it's up.

4. **Open the app**: [http://localhost:8080](http://localhost:8080)

5. **phpMyAdmin** (to inspect the database): [http://localhost:8081](http://localhost:8081)
   — user `root`, no password.

6. **Stopping / restarting**:
   ```bash
   docker compose down       # stop (keeps data)
   docker compose up         # start again later, no rebuild needed
   docker compose down -v    # stop AND wipe the database (fresh re-import next time)
   ```

---

## Option B: Run with XAMPP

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
   - Go to the **Import** tab, select `database/ntiza_db.sql` from this repo,
     and click **Go**.

4. **Config files** — `config/database.php` and `config/constants.php` already
   default to standard XAMPP settings (`root` user, no password, database
   `ntiza_db`, site at `http://localhost/ntiza`) and need no changes for local
   use.

5. **Visit the site**: [http://localhost/ntiza](http://localhost/ntiza)

---

## Test Accounts

### Admin Account
| Role  | Email              | Password    |
|-------|--------------------| ------------|
| Admin | admin@ntiza.com    | Admin@2026  |

### Sample Accounts (realistic seeded users)
| Role             | Email                  | Password     |
|------------------|------------------------|--------------|
| Farmer           | claudine@farmers.rw    | Sample@2026  |
| Equipment Owner  | mireille@owners.rw     | Sample@2026  |
| Agent            | sandrine@agents.rw     | Sample@2026  |
| Expert           | solange@experts.rw     | Sample@2026  |

### Generic Test Accounts
| Role             | Email               | Password   |
|------------------|----------------------|-----------|
| Farmer           | farmer@test.com      | Test@1234 |
| Equipment Owner  | owner@test.com       | Test@1234 |
| Agent            | agent@test.com       | Test@1234 |
| Expert           | expert@test.com      | Test@1234 |

---

## Testing Workflow (Step-by-Step)

Follow these steps to test each part of the system directly on the live platform
(or your local Docker/XAMPP instance).

### 4.1 Farmer, Booking & Payment
1. Go to the Live URL and log in using a Farmer account.
2. Click **"Book Equipment"**, select any available item, choose a date and
   duration, and submit.
3. On the payment screen, select **Airtel Money**, enter a valid Airtel test
   number, and click **Pay**.
4. Approve the mobile money prompt on the phone. The screen should
   automatically confirm payment.
5. Check **"My Bookings"** — the booking status should now show as **Paid**.
6. Optional: repeat with **MTN MoMo**. Note: MTN payment approval delivery is
   a known open issue (see [Known Limitations](#known-limitations)) and may
   not deliver a prompt at this time.

### 4.2 Equipment Owner
1. Log in using an Equipment Owner account.
2. View **"My Equipment"** and confirm listings display correctly.
3. View **"Bookings"** to see any bookings made against owned equipment.
4. View **"Earnings"** to confirm income tracking reflects completed bookings.

### 4.3 Agent
1. Log in using an Agent account.
2. View **"My Farmers"** to confirm the referred farmer list displays.
3. View **"My Bookings"** and **"Commissions"** to confirm tracking of
   agent-linked bookings.

### 4.4 Expert
1. Log in using an Expert account.
2. View **"Consultations"** to confirm request visibility.
3. View **"Availability"** and **"Earnings"** sections.

### 4.5 Admin
1. Log in using the Admin account.
2. Open **"User Management"** and confirm all roles are visible and
   manageable.
3. Open **"Booking Management"** and confirm platform-wide booking
   visibility.
4. Open **"Payment Management"** and confirm payment records are visible.
5. Open **"Reports"** to confirm platform statistics display correctly.

### 4.6 Testing Email Notifications
1. Register a new Farmer account using a real, accessible email address.
2. Complete the Farmer booking and payment steps in
   [4.1](#41-farmer-booking--payment) using Airtel Money.
3. Within a few minutes of payment success or failure, check the inbox (and
   spam folder) of the email used at registration.
4. Confirm receipt of an email titled **"Payment Confirmed"** (on success) or
   **"Payment Not Completed"** (on failure).

---

## Payment Testing (Xentripay Sandbox)

Payment (mobile money) is pre-configured with Xentripay **sandbox** keys in
`config/constants.php`. In sandbox mode, no real money moves. To use your own
Xentripay sandbox account instead, sign up at
[xentripay.com](https://xentripay.com) and replace `XENTRIPAY_API_KEY` and
`XENTRIPAY_WEBHOOK_SECRET` in `config/constants.php`.

## Deployment

This project is deployed at: **https://darkblue-cormorant-810151.hostingersite.com (custom domain murinziben.tech pending DNS propagation)**

To deploy to your own host:
1. Upload all files to your host's web root.
2. Import `database/ntiza_db.sql` via your host's phpMyAdmin.
3. In `config/database.php`, fill in your host's real credentials in the
   `IS_LIVE` branch (`DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`).
4. In `config/constants.php`, set the live `SITE_URL` branch to your actual
   domain/subdomain.

## Project Structure
```
ntiza/
├── admin/          # Admin dashboard (users, equipment, bookings, reports)
├── agent/          # Booking agent dashboard
├── auth/           # Login, register, logout
├── config/         # DB connection, constants, session
├── database/       # SQL schema/dump
├── docker/
│   └── initdb/     # SQL file(s) auto-imported on first Docker DB startup
├── expert/         # Expert dashboard (availability, consultations, earnings)
├── farmer/         # Farmer dashboard (bookings, payments, profile)
├── functions/      # Shared helper functions (auth, payment, email, etc.)
├── includes/       # Shared header/footer/navbar templates
├── languages/      # English / Kinyarwanda translations
├── owner/          # Equipment owner dashboard
├── pages/          # Public pages (about, contact, equipment, experts, training)
├── vendor/         # PHPMailer library
├── Dockerfile
└── docker-compose.yml
```

## Known Limitations
- Card payments are not yet implemented (mobile money only).
- MTN MoMo payment prompts are not always delivered reliably in sandbox mode;
  Airtel Money is the more consistently working path for demo/testing
  purposes at this time.
- [Add any other known issues/limitations here honestly.]