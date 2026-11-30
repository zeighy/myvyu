<?php
declare(strict_types=1);

// Simple PSR-4 style autoloader for MyVyu\*
spl_autoload_register(static function (string $class): void {
    $prefix = 'MyVyu\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $relative = substr($class, strlen($prefix));
    $file = __DIR__ . '/' . str_replace('\\', '/', $relative) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

// Ensure default timezone is sane
date_default_timezone_set(\MyVyu\Helpers::safeTimezone(getenv('TZ') ?: 'America/New_York'));

// Initialize DB & schema on boot
\MyVyu\Database::pdo();
