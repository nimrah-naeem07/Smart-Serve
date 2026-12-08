<?php // Lets phones install the site as an app. Include inside <head> on customer pages. ?>
<link rel="manifest" href="<?= BASE_URL ?>/manifest.json">
<meta name="theme-color" content="#fff8f2">
<meta name="apple-mobile-web-app-title" content="Smart Serve">
<link rel="apple-touch-icon" href="<?= BASE_URL ?>/assets/icons/apple-touch-icon.png">
<script>
if ('serviceWorker' in navigator) navigator.serviceWorker.register(<?= json_encode(BASE_URL . '/sw.js') ?>).catch(() => {});
</script>
