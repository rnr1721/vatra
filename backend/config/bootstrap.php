<?php

declare(strict_types=1);

use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';

// With variables_order without "E", as in the usual php.ini, the web server does not see the environment,
// and settings such as DATABASE_URL would silently fall back to .env.
$_ENV += getenv();

(new Dotenv())->bootEnv(dirname(__DIR__).'/.env');
