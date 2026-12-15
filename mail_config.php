<?php

$local = is_file(__DIR__ . '/mail_config.local.php') ? (array)(require __DIR__ . '/mail_config.local.php') : [];

return array_merge([
    'host'       => (string)(getenv('ARENAHUB_SMTP_HOST') ?: 'smtp.gmail.com'),
    'port'       => (int)(getenv('ARENAHUB_SMTP_PORT') ?: 465),
    'secure'     => (string)(getenv('ARENAHUB_SMTP_SECURE') ?: 'ssl'),
    'username'   => (string)(getenv('ARENAHUB_SMTP_USER') ?: ''),
    'password'   => (string)(getenv('ARENAHUB_SMTP_PASS') ?: ''),
    'from_email' => (string)(getenv('ARENAHUB_SMTP_FROM_EMAIL') ?: ''),
    'from_name'  => (string)(getenv('ARENAHUB_SMTP_FROM_NAME') ?: 'ArenaHub'),
    'timeout'    => 15,
], $local);
