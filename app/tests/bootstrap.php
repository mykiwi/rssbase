<?php

declare(strict_types=1);

use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__) . '/vendor/autoload.php';

if (method_exists(Dotenv::class, 'bootEnv')) {
    new Dotenv()->bootEnv(dirname(__DIR__) . '/.env');
}

// The browsers of the e2e suite, which app/Makefile builds with Nix: the ones Playwright downloads cannot start on NixOS.
$_ENV['PLAYWRIGHT_BROWSERS_PATH'] ??= dirname(__DIR__) . '/var/playwright-browsers';

if ($_SERVER['APP_DEBUG']) {
    umask(0o000);
}
