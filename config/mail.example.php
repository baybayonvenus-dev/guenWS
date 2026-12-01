<?php
// Copy this file to config/mail.php and fill in a Gmail address and its 16-character App Password
// (Google Account > Security > 2-Step Verification > App passwords). Keep config/mail.php private.
// Without config/mail.php the site runs in demo mode: account codes and booking updates are written to storage/mail-outbox.log.
return [
    'host' => 'smtp.gmail.com',
    'port' => 587,
    'username' => 'your-address@gmail.com',
    'password' => 'xxxx xxxx xxxx xxxx',
    'from_name' => 'Lagalag Mountain Resort',
    'cafile' => 'C:/xampp/apache/bin/curl-ca-bundle.crt', // XAMPP's PHP has no CA list; Apache ships one
    // Optional trusted public base URL (https://...) for booking-status links in booking emails.
    // Can also be set via LAGALAG_SITE_URL. Leave empty for local/XAMPP setups (localhost URLs are ignored).
    'site_url' => '',
];
