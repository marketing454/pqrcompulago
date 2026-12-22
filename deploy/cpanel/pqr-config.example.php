<?php

// Store this file as pqr-config.php in the account home, outside the site's document root.
return [
    'APP_ENV' => 'production',
    'SITE_URL' => 'https://pqr.example.com',
    'DB_HOST' => 'localhost',
    'DB_NAME' => 'account_pqr',
    'DB_USER' => 'account_pqr',
    'DB_PASSWORD' => '',
    'UPLOAD_DIR' => __DIR__ . '/pqr-private/uploads',
    'PRIVATE_MAIL_DIR' => __DIR__ . '/pqr-private/mail',
    'RATE_LIMIT_DIR' => __DIR__ . '/pqr-private/rate-limit',
];
