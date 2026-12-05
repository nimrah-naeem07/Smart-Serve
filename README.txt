SMART SERVE — SETUP GUIDE
=========================

REQUIREMENTS
- XAMPP (Apache + MySQL)
- PHP with PDO MySQL enabled
- Browser
- Optional: MySQL Workbench

INSTALLATION
1. Extract the smart_serve folder into:
   C:\xampp\htdocs\smart_serve

2. Open XAMPP Control Panel and start Apache and MySQL.

3. Import the database:
   - Open http://localhost/phpmyadmin
   - Choose Import
   - Select database/smart_serve.sql
   - Click Import/Go
   The SQL creates the smart_serve database and sample categories, food items, and pickup slots.

4. Check config.php:
   $host = 'localhost';
   $dbname = 'smart_serve';
   $dbuser = 'root';
   $dbpass = '';
   If your MySQL root account has a password, update $dbpass.

5. Open:
   http://localhost/smart_serve/

ADMIN LOGIN (DEMO ONLY)
URL: http://localhost/smart_serve/admin/login.php
Username: admin
Password: smartserve123

FEATURES INCLUDED
- Responsive landing page with light, black and orange theme
- CSS animations, scroll reveal effects, hover effects, mobile navigation
- Food menu from MySQL, category filters, search
- Shopping cart and pre-order form
- Pickup slot selection
- Unique pickup token / order confirmation
- Transaction-safe stock validation and inventory decrement
- Admin dashboard with daily metrics, orders, status updates, stock list
- Feedback table schema included

IMPORTANT LIMITATIONS
- Demo credentials are hard-coded. Replace them with secure user management before public deployment.
- Online payment is not integrated. "Online" is only a demo choice and payment status stays Pending.
- Pickup slot capacity is not yet enforced.
- Feedback table exists; feedback submission UI is not implemented in this starter.
- Admin dashboard supports order status changes and inventory viewing, but not full add/edit/delete menu management yet.
- Add CSRF protection, stronger authorization, rate limiting, and environment-based secrets before production.
- Images use external Unsplash URLs and Google Fonts; an internet connection is needed for those remote assets.
