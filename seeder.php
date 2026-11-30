<?php

declare(strict_types=1);

// Replaces demo data (categories, customers, products, orders). Admin accounts are kept.
// Usage (Docker): docker compose exec app php database/seed.php --yes
// Usage (XAMPP):  php database\seed.php --yes
// Refuses to run in production (APP_ENV=production) and outside the CLI.

use App\Support\PasswordHasher;
use Core\Config;
use Core\Database;
use Core\Env;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/vendor/autoload.php';

// Same credentials as the app (.env / environment), never hard-coded
Env::load(BASE_PATH . '/.env');
Config::load(BASE_PATH . '/config');

if (Config::get('app.env') === 'production') {
    fwrite(STDERR, "Refusing to seed: APP_ENV is 'production'." . PHP_EOL);
    exit(1);
}

if (!in_array('--yes', $argv ?? [], true)) {
    fwrite(STDOUT, 'This DELETES all orders, products, categories and customers. Re-run with --yes.' . PHP_EOL);
    exit(1);
}

try {
    $seederClass = 'DemoSeeder';
    $hasherClass = 'App\\Support\\PasswordHasher';
    $counts = $seederClass::run(Database::connection(), new $hasherClass());
    
} catch (Throwable $e) {
    fwrite(STDERR, PHP_EOL . "\033[41m\033[37m ERROR \033[0m Seeding failed, nothing was changed: "
        . $e->getMessage() . PHP_EOL);
    exit(1);
}

fwrite(STDOUT, PHP_EOL . "\033[42m\033[30m SUCCESS \033[0m Demo data seeded (admin accounts kept)" . PHP_EOL);
foreach ($counts as $table => $count) {
    fwrite(STDOUT, \sprintf("  \033[32m✔\033[0m %-10s %d", $table, $count) . PHP_EOL);
}
