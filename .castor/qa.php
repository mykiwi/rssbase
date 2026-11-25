<?php

namespace qa;

use Castor\Attribute\AsOption;
use Castor\Attribute\AsRawTokens;
use Castor\Attribute\AsTask;

use function Castor\capture;
use function Castor\context;
use function Castor\exit_code;
use function Castor\io;
use function Castor\parallel;

#[AsTask(
    description: 'Runs all QA tasks. In CI, checks the formatting instead of fixing it and audits the dependencies',
    aliases: ['qa', 'ci'],
)]
function all(): int
{
    $inCi = false !== getenv('CI');

    // The formatter writes the files that the other jobs read, the stylesheet included, so it runs
    // first, alone.
    $format = format(check: $inCi);

    // Everything the jobs below need, built once: their own make calls then find nothing to do, and
    // parallel jobs cannot race on the same recipe.
    \make('stylesheet', 'chromium', 'test-database', 'e2e-database', 'nix-hashes');

    $jobs = [
        'lint' => fail_on_exit_code(lint(...)),
        'analyze' => fail_on_exit_code(analyze(...)),
        'symfony_lsp' => fail_on_exit_code(symfony_lsp(...)),
        'console_lint' => fail_on_exit_code(console_lint(...)),
        'translations' => fail_on_exit_code(translations(...)),
        'phpunit' => fail_on_exit_code(phpunit(...)),
        'e2e' => fail_on_exit_code(e2e(...)),
    ];

    if ($inCi) {
        $jobs['security_audit'] = fail_on_exit_code(security_audit(...));
    }

    parallel(...$jobs);

    return $format;
}

/**
 * parallel() marks a job as failed only when it throws, not when it returns a non-zero exit code.
 *
 * @param callable(): int $task
 */
function fail_on_exit_code(callable $task): \Closure
{
    return static function () use ($task): void {
        $exitCode = $task();

        if (0 !== $exitCode) {
            throw new \RuntimeException(\sprintf('Exited with code %d.', $exitCode));
        }
    };
}

#[AsTask(description: 'Formats PHP and Twig files with Mago')]
function format(
    #[AsOption(description: 'Fail if files need formatting, without writing them')]
    bool $check = false,
): int {
    io()->section('Formatting with Mago...');

    $mode = $check ? ['--check'] : [];

    return max(exit_code(['mago', 'format', ...$mode]), exit_code(['mago', 'twig:fmt', ...$mode]));
}

#[AsTask(description: 'Lints PHP and Twig files with Mago')]
function lint(): int
{
    io()->section('Linting with Mago...');

    \make('vendor');

    return max(exit_code(['mago', 'lint']), exit_code(['mago', 'twig:lint']));
}

#[AsTask(description: 'Runs the Mago static analyzer')]
function analyze(): int
{
    io()->section('Analyzing with Mago...');

    \make('vendor');

    return exit_code(['mago', 'analyze']);
}

#[AsTask(description: 'Checks Symfony-specific problems (routes, services, templates...) with symfony-lsp')]
function symfony_lsp(): int
{
    io()->section('Checking with symfony-lsp...');

    \make('vendor');

    return exit_code(['symfony-lsp', 'check']);
}

#[AsTask(description: 'Lints the container, the templates and the YAML files with the Symfony console')]
function console_lint(): int
{
    io()->section('Linting with the Symfony console...');

    \make('vendor');

    return max(
        exit_code(['bin/console', 'lint:container']),
        // Unlike Mago, it compiles the templates with the Twig environment of the application: it
        // sees an unknown filter, function or component.
        exit_code(['bin/console', 'lint:twig', 'templates']),
        exit_code(['bin/console', 'lint:yaml', 'config', 'translations', '--parse-tags']),
    );
}

#[AsTask(description: 'Checks the ICU syntax of the translations, that no message is missing or unused in a language, and the spaces of French punctuation')]
function translations(): int
{
    io()->section('Checking the translations...');

    \make('vendor');

    $exitCode = exit_code(['bin/console', 'lint:translations']);

    /** @var list<string> $locales */
    $locales = json_decode(
        capture(['bin/console', 'debug:container', '--parameter', 'kernel.enabled_locales', '--format', 'json']),
        associative: true,
        flags: \JSON_THROW_ON_ERROR,
    )['kernel.enabled_locales'];

    foreach ($locales as $locale) {
        // One run per state: without an option, the command also fails on a message identical to
        // its fallback, like a word that both languages share. Only the messages of the application:
        // the security domain of Symfony holds messages that the application never shows.
        foreach (['--only-missing', '--only-unused'] as $state) {
            $exitCode = max($exitCode, exit_code(['bin/console', 'debug:translation', $locale, $state, '--domain', 'messages']));
        }
    }

    return max($exitCode, french_spaces());
}

/**
 * French puts a space before ; : ! ? » € % and after «, and a line must not break there: with an ordinary
 * space, the browser may start the next line with the sign. The messages write the non-breaking ones as
 * YAML escapes, which stay visible in the file: \u202F, or \u00A0 before a colon.
 */
function french_spaces(): int
{
    $file = 'translations/messages+intl-icu.fr.yaml';
    $breakable = [];

    foreach (file(context()['app_dir'] . "/{$file}", \FILE_IGNORE_NEW_LINES) ?: [] as $index => $line) {
        // "::" opens the skeleton of an ICU argument, as in {at, date, ::ddMMyy}: it is no French punctuation.
        if (1 === preg_match('/ (?:[;!?»€%]|:(?!:))|« /u', $line)) {
            $breakable[] = $index + 1;
        }
    }

    if ([] === $breakable) {
        return 0;
    }

    io()->error(\sprintf(
        'An ordinary space before ; : ! ? » € %% or after « in %s, line %s: write \\u202F instead, or \\u00A0 before a colon, in a double-quoted message.',
        $file,
        implode(', ', $breakable),
    ));

    return 1;
}

/**
 * @param list<string> $rawTokens
 */
#[AsTask(description: 'Runs the PHPUnit "default" suite', aliases: ['phpunit'])]
function phpunit(#[AsRawTokens] array $rawTokens = []): int
{
    io()->section('Running PHPUnit...');

    // The functional tests render pages, which need the stylesheet, and write to the database.
    \make('stylesheet', 'test-database');

    // paratest runs it in one process per core: tests/bootstrap.php gives each its own databases and directories. They
    // share one container, compiled here once rather than by every process in its first test.
    exit_code(['bin/console', 'cache:warmup', '--env=test', '--quiet']);
    $log = context()->workingDirectory . '/var/phpunit/default.junit.xml';
    $exitCode = exit_code(['vendor/bin/paratest', '--testsuite', 'default', '--log-junit', $log, ...$rawTokens]);
    slow_tests($log);

    return $exitCode;
}

/**
 * The report of ergebnis/phpunit-slow-test-detector, from the JUnit log that paratest merges: the extension gives up in
 * the workers of paratest, which run PHPUnit without output. Same limits by default: 500 ms, the 10 slowest.
 *
 * @param float $limit in seconds
 */
function slow_tests(string $log, float $limit = 0.5): void
{
    if (!is_file($log)) {
        return;
    }

    $durations = [];
    foreach (simplexml_load_file($log)->xpath('//testcase') ?: [] as $test) {
        $duration = (float) $test['time'];
        if ($duration > $limit) {
            $durations["{$test['class']}::{$test['name']}"] = $duration;
        }
    }

    if ([] === $durations) {
        return;
    }

    arsort($durations);
    io()->writeln(\sprintf('Detected %d tests where the duration exceeded %.3f s:', \count($durations), $limit));
    foreach (\array_slice($durations, 0, 10) as $test => $duration) {
        io()->writeln(\sprintf('  %6.3f %s', $duration, $test));
    }
}

/**
 * @param list<string> $rawTokens
 */
#[AsTask(description: 'Runs the PHPUnit "e2e" suite in Chromium, with requests handled by the test kernel', aliases: ['e2e'])]
function e2e(#[AsRawTokens] array $rawTokens = []): int
{
    io()->section('Running the browser tests...');

    \make('stylesheet', 'chromium', 'e2e-database');

    // castor qa runs this suite at the same time as the default one. It has its own database, which app/Makefile
    // migrates, which tests/bootstrap.php copies for each process of paratest with a directory of article contents and
    // a cache.app pool, where the counters of the rate limiters live: a test of one suite that resets them would clear
    // them in the middle of a test of the other. It has its own cache dir, so that the two suites do not compile the
    // same container at once. Four processes: each one runs a Chromium.
    $context = context()->withEnvironment([
        'DATABASE_URL' => 'sqlite:///%kernel.project_dir%/var/data_e2e.db',
        'ARTICLES_DIR' => '%kernel.project_dir%/var/articles_e2e',
        'APP_CACHE_DIR' => 'var/cache/e2e',
        'APP_SHARE_DIR' => 'var/share/e2e',
    ]);
    exit_code(['bin/console', 'cache:warmup', '--env=test', '--quiet'], $context);

    $log = context()->workingDirectory . '/var/phpunit/e2e.junit.xml';
    $exitCode = exit_code(
        ['vendor/bin/paratest', '--testsuite', 'e2e', '--processes', '4', '--log-junit', $log, ...$rawTokens],
        $context,
    );
    // A browser test drives Chromium through several pages: 500 ms would list them all. Before the tries below,
    // which write their own log.
    slow_tests($log, limit: 3.0);

    // In CI, a busy runner can make a browser test miss the time it waits for the page: the failed tests run again,
    // alone, up to three times. The warning names them, so that a test that fails for real stays visible.
    for ($try = 1; 0 !== $exitCode && false !== getenv('CI') && $try <= 3; ++$try) {
        $failed = failed_tests($log);
        if ([] === $failed) {
            break;
        }

        io()->warning(\sprintf("Try %d of 3 of the failed tests:\n%s", $try, implode("\n", $failed)));
        $filter = '/^(?:' . implode('|', array_map(static fn(string $test): string => preg_quote($test, '/'), $failed)) . ')\b/';
        $exitCode = exit_code(['bin/phpunit', '--testsuite', 'e2e', '--filter', $filter, '--log-junit', $log], $context);
    }

    return $exitCode;
}

/**
 * @return list<string> the tests of the JUnit log that failed or errored, as Class::method
 */
function failed_tests(string $log): array
{
    if (!is_file($log)) {
        return [];
    }

    $failed = [];
    foreach (simplexml_load_file($log)->xpath('//testcase[failure or error]') ?: [] as $test) {
        $failed[] = "{$test['class']}::" . explode(' with data set', (string) $test['name'])[0];
    }

    return array_values(array_unique($failed));
}

#[AsTask(description: 'Audits the Composer dependencies for security advisories')]
function security_audit(): int
{
    io()->section('Running Composer audit...');

    return exit_code(['composer', 'audit']);
}
