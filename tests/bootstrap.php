<?php

declare(strict_types=1);

use Dotenv\Dotenv;

require __DIR__.'/../vendor/autoload.php';

/*
 * A worktree points its tests at its own database through .env.testing.local.
 * The load is mutable because phpunit.xml has already set DB_DATABASE.
 */
Dotenv::createUnsafeMutable(dirname(__DIR__), '.env.testing.local')->safeLoad();
