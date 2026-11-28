<?php
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

return [
    'dsn' => 'mysql:host=YOUR_MYSQL_HOST;dbname=YOUR_DATABASE;charset=utf8mb4',
    'db_user' => 'YOUR_MYSQL_USER',
    'db_password' => 'YOUR_MYSQL_PASSWORD',
    'admin_hash' => '',
];
