<?php
// Site configuration for satisfactory.example.com. Copied to ../config.php on the first deploy and never overwritten.
return [
    'site_url' => 'https://satisfactory.example.com',
    'site_name' => 'Satisfactory Architect',
    'mail_from' => 'noreply@example.com',
    // Accounts with one of these e-mail addresses become admins once the address is confirmed.
    'admin_emails' => [],
    'registration_open' => true,
    // Multi-user collaboration (collab/): WebSocket URL of the Node.js server and the shared secret for its access tokens
    // (the same value as COLLAB_SECRET in the server's config.env, min. 32 characters). Empty = feature off.
    'collab_url' => '',
    'collab_secret' => '',
    // Outgoing mail through an authenticated mailbox (Plesk blocks sendmail for PHP scripts on this server).
    // Without smtp_password the site falls back to PHP mail().
    'smtp_host' => 'localhost',
    'smtp_port' => 587,
    'smtp_secure' => 'tls',          // tls = STARTTLS, ssl = port 465, none
    'smtp_user' => 'noreply@example.com',
    'smtp_password' => '',
];
