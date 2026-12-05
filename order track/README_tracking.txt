SMART SERVE — ADD CUSTOMER ORDER TRACKING

1. Copy track_order.php into:
   C:\xampp\htdocs\smart_serve\track_order.php

2. Create this CSS file:
   C:\xampp\htdocs\smart_serve\assets\css\tracking.css
   Paste the supplied tracking.css into it.
   (The PHP tracking page already links this stylesheet.)

3. Add a navigation link in index.php. Find:
   <nav class="nav-links" id="navLinks">
   Add this after the Menu link:
   <a href="<?= BASE_URL ?>/track_order.php">Track order</a>

4. Start Apache and MySQL in XAMPP. No database import/change is needed if you're using the Smart Serve schema supplied earlier.

5. Test:
   http://localhost/smart_serve/track_order.php
   Place an order, note the SS... token from the confirmation page, and enter it with the same email used at checkout.

6. In the admin dashboard, change the order status and click Save. Search again on the tracking page to see the new status.

The customer must provide both the token and order email. This page refreshes when searched; it does not auto-refresh. Use HTTPS and stronger protections before public deployment.
