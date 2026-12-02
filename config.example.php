<?php
/*
 * Copy this file to config.php for local setup.
 * Keep config.php private; it may contain deployment credentials.
 */
return [
    'app_url' => getenv('APP_URL') ?: '',
    'fingerprint_device_token' => getenv('FINGERPRINT_DEVICE_TOKEN') ?: '',

    'mail' => [
        'mode'       => getenv('MAIL_MODE') ?: 'log',
        'host'       => getenv('MAIL_HOST') ?: 'smtp.gmail.com',
        'port'       => (int)(getenv('MAIL_PORT') ?: 587),
        'encryption' => getenv('MAIL_ENCRYPTION') ?: 'tls',
        'username'   => getenv('MAIL_USERNAME') ?: '',
        'password'   => getenv('MAIL_PASSWORD') ?: '',
        'from_email' => getenv('MAIL_FROM_EMAIL') ?: '',
        'from_name'  => getenv('MAIL_FROM_NAME') ?: "Oppa's Samgyeopsal",
    ],
];
