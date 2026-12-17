<?php
declare(strict_types=1);
return [
    'admin_user' => getenv('HSJAR_ADMIN_USER') ?: 'admin',
    'admin_password_hash' => getenv('HSJAR_ADMIN_PASSWORD_HASH') ?: '',
    'db' => __DIR__ . '/data/hsjar.sqlite'
];
