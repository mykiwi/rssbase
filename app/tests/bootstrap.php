<?php

declare(strict_types=1);

use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__) . '/vendor/autoload.php';

if (method_exists(Dotenv::class, 'bootEnv')) {
    new Dotenv()->bootEnv(dirname(__DIR__) . '/.env');
}

// paratest runs each suite in several processes, numbered by TEST_TOKEN. Each one writes to its own copy of the
// databases of the suite, which app/Makefile migrates, to its own article contents and to its own cache.app pool, where
// the counters of the rate limiters live. The container reads these paths at run time: the processes share it. After
// Dotenv: the processes inherit SYMFONY_DOTENV_VARS from paratest, which loaded .env, so Dotenv would replace values set
// before it. These files live in memory when /dev/shm exists: on disk, the syncs of SQLite made the suite twice as slow.
$worker = getenv('TEST_TOKEN');
if (is_string($worker) && '' !== $worker) {
    $project = dirname(__DIR__);
    $file = static function (string $name) use ($project): string {
        $url = $_SERVER[$name] ?? null;
        if (!\is_string($url)) {
            throw new LogicException("{$name} names no SQLite database.");
        }

        $url = str_replace(['%kernel.project_dir%', '%kernel.environment%'], [$project, $_SERVER['APP_ENV']], $url);

        return substr($url, \strlen('sqlite:///'));
    };
    $root = is_dir('/dev/shm') && is_writable('/dev/shm')
        ? '/dev/shm/rssbase-' . hash('xxh3', $project)
        : "{$project}/var/paratest";
    // Named by the database of the suite: castor qa runs the default and e2e suites at once, with the same tokens.
    $dir = "{$root}/" . basename($file('DATABASE_URL'), suffix: '.db') . "/{$worker}";
    if (!is_dir($dir)) {
        mkdir($dir, recursive: true);
    }

    $environment = [
        'ARTICLES_DIR' => "{$dir}/articles",
        'CACHE_APP_DIR' => "{$dir}/pools",
    ];
    foreach (['DATABASE_URL', 'WORKERS_DATABASE_URL'] as $name) {
        $copy = "{$dir}/" . basename($file($name));
        copy($file($name), $copy);
        $environment[$name] = "sqlite:///{$copy}";
    }

    foreach ($environment as $name => $value) {
        $_SERVER[$name] = $value;
        $_ENV[$name] = $value;
    }
}

// The browsers of the e2e suite, which app/Makefile builds with Nix: the ones Playwright downloads cannot start on NixOS.
$_ENV['PLAYWRIGHT_BROWSERS_PATH'] ??= dirname(__DIR__) . '/var/playwright-browsers';

if ($_SERVER['APP_DEBUG']) {
    umask(0o000);
}
