# Smart Serve

A campus cafeteria pre-ordering system built with PHP and MySQL. Students order ahead and choose a pickup time, and staff manage orders, the menu and stock from an admin dashboard.

> **Status:** suitable for local use and demos. Online payment is simulated and takes no real money. See [Before going public](#before-going-public).

## Contents

- [Features](#features)
- [Tech stack](#tech-stack)
- [Getting started](#getting-started)
- [Using it on a phone](#using-it-on-a-phone)
- [Upgrading an existing database](#upgrading-an-existing-database)
- [How ordering works](#how-ordering-works)
- [Configuration](#configuration)
- [Project structure](#project-structure)
- [Security](#security)
- [Before going public](#before-going-public)
- [Troubleshooting](#troubleshooting)

## Features

**Customers**

- Browse, search and filter the menu
- Order ahead for a pickup slot, paying by cash or simulated online payment
- Get a unique pickup token and track the order's status
- Cancel an order while it is still pending
- Earn reward points and spend them on a discount
- Review completed orders
- Install the website as an app on a phone, or use the separate mobile app

**Staff**

- See today's orders, sales and low-stock items
- Search orders and update their status
- Add, edit and delete menu items, with photos
- View sales analytics, payment history and food waste records
- Delete reviews and reset customer passwords

## Tech stack

| Part | Used |
|---|---|
| Backend | PHP with PDO (no framework) |
| Database | MySQL |
| Frontend | HTML, CSS and plain JavaScript |
| Charts | Chart.js, loaded from a CDN |

There is nothing to build and no packages to install. Fonts, charts and the sample food photos need an internet connection.

## Getting started

You need PHP 8 or newer, with the `pdo_mysql` and `mbstring` extensions, and MySQL. The project has been tested with PHP 8.6 on macOS. It has not yet been tested on XAMPP or Windows.

The site must be served at `/smart_serve`, so the folder name matters in the steps below.

### Option A: macOS with Homebrew

1. Install PHP and MySQL, then start MySQL:

   ```bash
   brew install php mysql
   brew services start mysql
   ```

2. Get the project:

   ```bash
   mkdir -p ~/smart-serve-web
   cd ~/smart-serve-web
   git clone https://github.com/nimrah-naeem07/Smart-Serve.git smart_serve
   cd smart_serve
   ```

3. Import the database. This creates `smart_servedb` with a sample menu and pickup slots:

   ```bash
   mysql -u root --default-character-set=utf8mb4 < database/smart_servedb.sql
   ```

   If your MySQL user has a password, add `-p` here and set `$dbpass` in `config.php`.

4. Create an admin account. You will be asked for a password of at least 12 characters:

   ```bash
   php tools/create_admin.php admin
   ```

5. Start the site:

   ```bash
   php -S localhost:8000 -t ~/smart-serve-web tools/router.php
   ```

   Always include `tools/router.php`, because it blocks access to private files.

| Page | Address |
|---|---|
| Website | <http://localhost:8000/smart_serve/> |
| Admin | <http://localhost:8000/smart_serve/admin/login.php> |

Press `Ctrl+C` to stop the site, and run `brew services stop mysql` to stop MySQL.

### Option B: XAMPP on Windows

1. Put the project in `C:\xampp\htdocs\smart_serve`.
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. Open <http://localhost/phpmyadmin>, choose **Import**, and select `database/smart_servedb.sql`.
4. Create an admin account from a Command Prompt:

   ```bat
   cd C:\xampp\htdocs\smart_serve
   C:\xampp\php\php.exe tools\create_admin.php admin
   ```

5. Open <http://localhost/smart_serve/>. The admin login is at <http://localhost/smart_serve/admin/login.php>.

Online payment is off under Apache by default. To turn on the simulation for a demo, add `SetEnv SMART_SERVE_DEMO_PAYMENTS 1` to the Apache configuration and restart Apache.

## Using it on a phone

**Install the website as an app (PWA).** Phones only allow the full version of this over HTTPS, so host the site first. Then:

- **Android (Chrome):** open the site, then choose **Install app** or **Add to Home screen** from the menu.
- **iPhone (Safari):** tap **Share**, then **Add to Home Screen**.

On the computer running the site, Chrome can also install it from `localhost`. Ordering needs a connection. Without one, the app shows an offline page, and personal pages are never stored on the device.

If you change `BASE_URL`, also change the paths in `manifest.json` and `offline.html`.

**Mobile app (React Native).** The Android and iPhone app is a separate project, `Smart-Serve-App`, with its own README. It uses the JSON API in `api/index.php`, and customers log in with the same account as on the website. After updating the website files, run `php tools/upgrade_database.php` once, because the app needs the `api_tokens` table.

The website and the API share their rules for orders, points, payments and accounts in `includes/customer_actions.php`. Make changes there so both stay the same.

## Upgrading an existing database

Back up the database first, then run the upgrade. It is safe to run more than once.

```bash
mysqldump -u root smart_servedb > ~/smart_servedb_backup.sql
php tools/upgrade_database.php
```

Keep backups private and outside the project folder, because they contain customer details.

## How ordering works

An order normally moves through these statuses:

`Pending` → `Preparing` → `Ready` → `Completed`

It can also become `Cancelled`, or `Uncollected` if nobody picks it up.

- **Pickup times:** orders are for the same day only. Each slot closes when it starts, so nobody can order after the day's last slot has started.
- **Slot capacity:** each slot takes 10 orders a day by default.
- **Order limits:** a customer can have up to 3 open orders and 20 items on order.
- **Reward points:** new accounts start with 10 points. A completed order earns 10 more, unless it used a reward. Spending 50 points takes Rs. 50 off an order.
- **Cancelling:** customers can cancel only while an order is pending. Paid online orders are refunded in full at that stage, or with a 20% fee if staff cancel later. Refunds are simulated too.
- **Uncollected orders:** the food is added to the waste records. A customer with 4 uncollected orders can no longer place new ones.
- **Unpaid online orders:** these stay open until someone cancels them. If the customer pays at the counter, staff can choose **Switch to cash**.

## Configuration

Most settings are in `config.php`:

| Setting | Default | Purpose |
|---|---|---|
| `$host`, `$dbname`, `$dbuser`, `$dbpass` | `localhost`, `smart_servedb`, `root`, blank | Database connection |
| `BASE_URL` | `/smart_serve` | Path the site is served from |
| `date_default_timezone_set()` | `Asia/Karachi` | Time zone for orders and slots |
| `MAX_OPEN_ORDERS`, `MAX_OPEN_ITEMS` | 3, 20 | Order limits per customer |
| `REWARD_POINTS_EARNED`, `REWARD_POINTS_COST`, `REWARD_DISCOUNT` | 10, 50, 50 | Reward points |
| `CANCEL_FEE_PENDING`, `CANCEL_FEE_PREPARING` | 0, 20 | Cancellation fee, in percent |

Categories and pickup slots can only be changed in the database. For example, to add an evening slot:

```sql
INSERT INTO pickup_slots (slot_label, capacity) VALUES ('09:00 PM – 09:15 PM', 10);
```

Keep slot labels in this format, because the start time is read from the label.

## Project structure

```text
smart_serve/
├── index.php                Home page, menu and cart
├── place_order.php          Checks and saves orders
├── order_success.php        Order confirmation
├── pay_online.php           Simulated online payment
├── customer_auth.php        Customer sign-up and login
├── customer_dashboard.php   Customer account and order history
├── feedback.php             Reviews
├── config.php               Settings and shared functions
├── manifest.json, sw.js     Installable website (PWA)
├── offline.html             Shown when there is no connection
├── admin/                   Dashboard, analytics and payments
├── api/                     JSON API for the mobile app
├── order track/             Order tracking
├── assets/                  Styles, scripts, images and uploaded photos
├── database/                Database setup file
├── includes/                Shared customer rules and page parts
└── tools/                   Admin setup, database upgrade and local router
```

## Security

- Passwords are stored as hashes, and repeated failed logins are temporarily blocked.
- Changing a password logs out that account's other sessions.
- Forms that change data are protected against forged requests (CSRF).
- Customers can only manage their own orders and reviews.
- Prices, stock, points and slot capacity are checked on the server, including when several orders arrive at once.
- The mobile app logs in with a random token that expires after 60 days. Only a hash of it is stored, and changing the password ends every other login.
- Uploaded photos are checked by their contents, not just their file name.
- `.htaccess` (Apache) and `tools/router.php` (PHP's built-in server) block private files. Other servers, such as nginx, need their own rules for `.git`, `database`, `tools` and `includes`.

## Before going public

- [ ] Serve the site over HTTPS
- [ ] Connect a real payment provider
- [ ] Keep `SMART_SERVE_DEMO_PAYMENTS` off, because it marks orders as paid without taking money
- [ ] Use a real web server, not `php -S`
- [ ] Create a separate MySQL user with a strong password and only the access it needs
- [ ] Keep database credentials out of the code
- [ ] Set up regular database backups
- [ ] Make sure you have permission to use every menu photo

## Troubleshooting

| Problem | What to do |
|---|---|
| "Database connection failed" | Check that MySQL is running and that the details in `config.php` are correct |
| Page not found, or missing styles | Make sure the site is served at `/smart_serve` |
| "No pickup times are left today" | Every slot has started or is full. Try tomorrow or add a later slot |
| Forgotten admin password | Run `php tools/create_admin.php admin` again to set a new one |
| Forgotten customer password | In the admin dashboard, open **Customer Reward Points** and choose **Reset**. Check the customer's identity first |
| "Too many failed attempts" | Wait 15 minutes and try again |
| Online payment is missing under XAMPP | This is the default. See [Option B](#option-b-xampp-on-windows) |
