<?php

namespace qa;

use Castor\Attribute\AsOption;
use Castor\Attribute\AsRawTokens;
use Castor\Attribute\AsTask;

use function Castor\capture;
use function Castor\context;
use function Castor\exit_code;
use function Castor\fs;
use function Castor\io;
use function Castor\parallel;

/**
 * The notes of the trees whose QA passed. A note is attached to the tree of a commit, not to the commit: a reworded or
 * redated commit keeps its tree, and so its note, while any change of a file gives another tree.
 */
const NOTES_REF = 'refs/notes/qa';

#[AsTask(
    description: 'Runs all QA tasks. In CI, and on a clean checkout, checks the formatting instead of fixing it. On a clean checkout, also audits the dependencies and notes the tree of HEAD once the QA passes. Skips a tree already noted',
    aliases: ['qa', 'ci'],
)]
function all(
    #[AsOption(description: 'Also list the lines of src/ changed since the merge base of HEAD and this revision that no test runs, as qa:coverage --since does')]
    ?string $coverageSince = null,
    #[AsOption(description: 'Run the QA even when the tree of HEAD already has its note')]
    bool $force = false,
): int {
    one_run_at_a_time();

    $started = time();
    $inCi = false !== getenv('CI');
    // The CI reads the notes itself, with git alone, before it enters the dev shell: it never notes nor skips here.
    $tree = $inCi ? null : clean_tree();

    if (null !== $tree && null === $coverageSince && !$force && passed($tree)) {
        io()->success("The QA already passed on the tree of HEAD, {$tree}. --force runs it again.");

        return 0;
    }
    if (!$inCi && null === $tree) {
        io()->note('Changes, untracked files, app/.env.test.local or app/phpunit.xml in the checkout: this run of the QA leaves no note.');
    }

    // A clean checkout runs as the CI does, so that its tree stays the one tested.
    $asInCi = $inCi || null !== $tree;

    // The formatter writes the files that the other jobs read, the stylesheet included, so it runs
    // first, alone.
    $format = format(check: $asInCi);

    // app/Makefile only migrates the test databases forward: a migration edited after it ran, or removed, leaves a
    // schema that the tree no longer builds. A run that may note the tree migrates them from scratch, as the fresh
    // clone of the CI does.
    if (null !== $tree) {
        foreach (['data_test.db', 'data_workers_test.db', 'data_e2e.db'] as $database) {
            fs()->remove(glob(context()['app_dir'] . "/var/{$database}*") ?: []);
        }
    }

    // Everything the jobs below need, built once: their own make calls then find nothing to do, and
    // parallel jobs cannot race on the same recipe.
    \make('stylesheet', 'chromium', 'test-database', 'e2e-database', 'nix-hashes');

    $coverage = null === $coverageSince ? null : prepare_coverage($coverageSince);

    $jobs = [
        'lint' => fail_on_exit_code(lint(...)),
        'analyze' => fail_on_exit_code(analyze(...)),
        'symfony_lsp' => fail_on_exit_code(symfony_lsp(...)),
        'console_lint' => fail_on_exit_code(console_lint(...)),
        'igor' => fail_on_exit_code(igor(...)),
        'translations' => fail_on_exit_code(translations(...)),
        'phpunit' => fail_on_exit_code(static fn(): int => default_suite([], $coverage)),
        'e2e' => fail_on_exit_code(static fn(): int => e2e_suite([], $coverage)),
    ];

    parallel(...$jobs);

    // Not in CI, and never a failure: the advisories depend on the day, not on the commit. They neither decide the note
    // nor stop castor push, and the workflow audit.yml, every two hours, updates the packages they name.
    if (null !== $tree && 0 !== security_audit()) {
        io()->warning('composer audit failed: castor deps:fix commits the update of the packages that have advisories.');
    }

    $exitCode = max($format, null === $coverage ? 0 : patch_coverage($coverageSince));
    if (0 === $exitCode && null !== $tree) {
        note_passed($tree, time() - $started);
    }

    return $exitCode;
}

/**
 * The tree of HEAD when the checkout holds nothing else, the only state whose QA a note can stand for: no change, no
 * untracked file, and none of the files that Git ignores and that change the tests: app/.env.test.local, and
 * app/phpunit.xml, which PHPUnit and paratest read instead of app/phpunit.dist.xml.
 */
function clean_tree(): ?string
{
    if ('' !== git('status', '--porcelain') || is_file(context()['app_dir'] . '/.env.test.local') || is_file(context()['app_dir'] . '/phpunit.xml')) {
        return null;
    }

    return git('rev-parse', 'HEAD^{tree}');
}

function passed(string $tree): bool
{
    return 0 === exit_code(['git', 'notes', '--ref', NOTES_REF, 'show', $tree], context: context()->withQuiet());
}

/**
 * Notes the tree, unless the checkout changed during the QA: another session may edit or commit in it meanwhile, and
 * the files tested were then not all those of the tree.
 */
function note_passed(string $tree, int $duration): void
{
    if (clean_tree() !== $tree) {
        io()->warning('The checkout changed during the QA: no note for this run.');

        return;
    }

    $commit = git('rev-parse', 'HEAD');
    git('notes', '--ref', NOTES_REF, 'add', '--force', '--message', "castor qa passed on {$commit} in {$duration} s", $tree);
    io()->success("QA passed: the tree of HEAD, {$tree}, is noted in " . NOTES_REF . '.');
}

function git(string ...$arguments): string
{
    return capture(['git', ...$arguments], context: context()->withWorkingDirectory(context()['root_dir']));
}

/**
 * Two runs of the tests at once share the copies of the test databases, which app/Makefile may rebuild during the
 * other run, the counters of the rate limiters and the logs of var/phpunit: each fails tests of the other. The second
 * one waits for the first. The lock lasts until the process of castor ends.
 */
function one_run_at_a_time(): void
{
    /** @var resource|null $lock */
    static $lock = null;
    if (null !== $lock) {
        return;
    }

    // A fresh clone has no var/ yet.
    fs()->mkdir(context()->workingDirectory . '/var');
    $lock = fopen(context()->workingDirectory . '/var/qa.lock', 'c') ?: throw new \RuntimeException('Cannot open var/qa.lock.');
    if (!flock($lock, \LOCK_EX | \LOCK_NB)) {
        io()->note('Another run of the tests is in progress: waiting for its end.');
        flock($lock, \LOCK_EX);
    }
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

    // Its bridge compiles the container of the application, beside its own code: 128 MB, the default of PHP, no longer
    // hold the configuration of symfony/ai-bundle. The tests have the same limit (phpunit.dist.xml).
    return exit_code(['symfony-lsp', 'check', '--php-command=["php","-d","memory_limit=512M"]']);
}

#[AsTask(description: 'Audits with Igor the state that the services keep from one request of a worker to the next')]
function igor(): int
{
    io()->section('Auditing the state of the services with Igor...');

    \make('vendor');

    // Igor reads the map of the services that the bundle of igor-php/igor-php writes when the dev container compiles.
    exit_code(['bin/console', 'cache:warmup', '--env=dev', '--quiet']);

    return exit_code(['igor', '.']);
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
    one_run_at_a_time();

    return default_suite($rawTokens);
}

/**
 * @param list<string> $arguments of paratest
 * @param string|null $coverage the files to measure, as turbocov.collect_paths takes them
 */
function default_suite(array $arguments, ?string $coverage = null): int
{
    io()->section('Running PHPUnit...');

    // The functional tests render pages, which need the stylesheet, and write to the database.
    \make('stylesheet', 'test-database');

    // paratest runs it in one process per core: tests/bootstrap.php gives each its own databases and directories. They
    // share one container, compiled here once rather than by every process in its first test.
    exit_code(['bin/console', 'cache:warmup', '--env=test', '--quiet']);
    $log = context()->workingDirectory . '/var/phpunit/default.junit.xml';
    $wholeSuite = [] === $arguments;
    [$php, $arguments] = measure($coverage, 'default', $arguments);
    $exitCode = exit_code(
        ['php', ...$php, 'vendor/bin/paratest', '--testsuite', 'default', '--log-junit', $log, ...$arguments],
        context()->withEnvironment(telemetry('default')),
    );
    slow_tests($log);
    test_reports('default', compareDurations: $wholeSuite && null === $coverage);

    return $exitCode;
}

/**
 * The file of the traces and the metrics of a suite, as OTLP JSON lines, for the extension of
 * flow-php/phpunit-telemetry-bridge (phpunit.dist.xml). The extension appends to it: each run starts from an empty file,
 * and the tries of the failed browser tests add their lines to the run.
 *
 * @return array{FLOW_PHPUNIT_OTEL_ENDPOINT: string}
 */
function telemetry(string $suite): array
{
    $file = telemetry_file($suite);
    fs()->remove($file);

    return ['FLOW_PHPUNIT_OTEL_ENDPOINT' => $file];
}

function telemetry_file(string $suite): string
{
    return context()->workingDirectory . "/var/phpunit/{$suite}.telemetry.jsonl";
}

/**
 * The reports of the spans of a run: the tests close to the memory limit, then those that slowed down since the last
 * runs. Only a run of the whole suite compares its durations and keeps them, without the coverage, which slows some
 * tests more than others.
 */
function test_reports(string $suite, bool $compareDurations): void
{
    $tests = test_runs($suite);
    if ([] === $tests) {
        io()->note(\sprintf('No span of a test in var/phpunit/%s.telemetry.jsonl: the memory and the durations of this run are not checked.', $suite));

        return;
    }

    memory_report($tests);

    if ($compareDurations) {
        slower_tests($suite, $tests);
    }
}

/**
 * The tests of the run of a suite, from the spans of its telemetry file: the duration of each, and the peak of the
 * memory used during it, which the extension resets before each test, and its result. A test of #[RunInSeparateProcess]
 * has a span too, but of the parent process: a duration of zero, and not its memory.
 *
 * @return array<string, array{duration: float, peak: int, passed: bool}> by the id of the test, Class::method#data set
 */
function test_runs(string $suite): array
{
    $file = telemetry_file($suite);
    if (!is_file($file)) {
        return [];
    }

    $tests = [];
    foreach (file($file, \FILE_IGNORE_NEW_LINES | \FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        // The lines of metrics, which only bin/phpunit writes, hold no spans.
        foreach (json_decode($line, true)['resourceSpans'] ?? [] as $resource) {
            foreach ($resource['scopeSpans'] as $scope) {
                foreach ($scope['spans'] as $span) {
                    $attributes = array_column($span['attributes'], 'value', 'key');
                    // The spans of the suites and of the classes have no id of a test.
                    $id = $attributes['flow.phpunit.test.id']['stringValue'] ?? null;
                    if (null === $id) {
                        continue;
                    }

                    $tests[$id] = [
                        'duration' => ((int) $span['endTimeUnixNano'] - (int) $span['startTimeUnixNano']) / 1e9,
                        'peak' => (int) ($attributes['flow.phpunit.test.memory.peak']['intValue'] ?? 0),
                        'passed' => 'passed' === ($attributes['test.case.result.status']['stringValue'] ?? null),
                    ];
                }
            }
        }
    }

    return $tests;
}

/**
 * The tests that used more than half of the memory_limit of phpunit.dist.xml, so that the suite learns it before
 * one of them dies on it: a warning past 80 %.
 *
 * @param array<string, array{duration: float, peak: int, passed: bool}> $tests
 */
function memory_report(array $tests): void
{
    $configuration = simplexml_load_file(context()->workingDirectory . '/phpunit.dist.xml');
    $limit = ini_parse_quantity((string) ($configuration?->xpath('//php/ini[@name="memory_limit"]/@value')[0] ?? '-1'));
    if ($limit <= 0) {
        return;
    }

    $peaks = array_map(static fn(array $test): int => $test['peak'], $tests);
    $heavy = array_filter($peaks, static fn(int $peak): bool => $peak > ($limit / 2));
    if ([] === $heavy) {
        return;
    }

    arsort($heavy);
    $title = \sprintf('%d tests used more than half of the memory_limit of %d MB:', \count($heavy), $limit >> 20);
    if (max($heavy) > (0.8 * $limit)) {
        io()->warning($title);
    } else {
        io()->writeln($title);
    }

    foreach (\array_slice($heavy, 0, 10) as $test => $peak) {
        io()->writeln(\sprintf('  %4d MB %3d %% %s', $peak >> 20, intdiv(100 * $peak, $limit), $test));
    }
}

/**
 * The tests that took twice as long as in the slowest of the last five runs of the suite, once three of them hold it. One
 * run is not enough to compare with: the duration of a test doubles by chance from one run to the next. The speed of the
 * machine is set aside: under load, every test is slower, by the median of the ratios of the tests of both runs. A test
 * of less than 0.5 s is left out, and so is a failed one, which may have waited for its timeout. The runs are in
 * var/phpunit/<suite>.durations.json, without the durations of the tests reported: a test that stays slow is reported for
 * three runs, until less than three of the last ones hold it, then its new duration counts.
 *
 * @param array<string, array{duration: float, peak: int, passed: bool}> $tests
 */
function slower_tests(string $suite, array $tests): void
{
    $durations = array_map(
        static fn(array $test): float => round($test['duration'], 3),
        array_filter($tests, static fn(array $test): bool => $test['passed']),
    );
    if ([] === $durations) {
        return;
    }

    $file = context()->workingDirectory . "/var/phpunit/{$suite}.durations.json";
    $runs = is_file($file) ? json_decode((string) file_get_contents($file), true) : [];
    // An interrupted run may have left a damaged file: the history starts again, the tests that passed do not fail on it.
    /** @var list<array<string, float>> $runs */
    $runs = \is_array($runs) ? array_values(array_filter($runs, is_array(...))) : [];

    $previous = [];
    foreach ($runs as $run) {
        $speed = speed($run, $durations);
        foreach ($run as $test => $duration) {
            $previous[$test][] = $duration * $speed;
        }
    }

    $slowest = array_map(max(...), array_filter($previous, static fn(array $durations): bool => \count($durations) >= 3));
    $slower = array_filter(
        $durations,
        static fn(float $duration, string $test): bool => $duration >= 0.5 && isset($slowest[$test]) && $duration >= 2 * $slowest[$test],
        \ARRAY_FILTER_USE_BOTH,
    );
    fs()->dumpFile($file, json_encode([...\array_slice($runs, -4), array_diff_key($durations, $slower)]));
    if ([] === $slower) {
        return;
    }

    arsort($slower);
    io()->warning(\sprintf('%d tests took twice as long as in the slowest of the last %d runs:', \count($slower), \count($runs)));
    foreach (\array_slice($slower, 0, 10) as $test => $duration) {
        io()->writeln(\sprintf('  %6.3f s instead of %.3f s %s', $duration, $slowest[$test], $test));
    }
}

/**
 * How many times longer the tests of a run take than those of a previous one, at the median. Below 0.1 s, the ratio of
 * two durations measures the clock more than the machine.
 *
 * @param array<string, float> $previous
 * @param array<string, float> $durations
 */
function speed(array $previous, array $durations): float
{
    $ratios = [];
    foreach (array_intersect_key($durations, $previous) as $test => $duration) {
        if ($previous[$test] >= 0.1) {
            $ratios[] = $duration / $previous[$test];
        }
    }

    sort($ratios);

    return $ratios[intdiv(\count($ratios), 2)] ?? 1.0;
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
    one_run_at_a_time();

    return e2e_suite($rawTokens);
}

/**
 * @param list<string> $arguments of paratest
 * @param string|null $coverage the files to measure, as turbocov.collect_paths takes them
 */
function e2e_suite(array $arguments, ?string $coverage = null): int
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
        ...telemetry('e2e'),
    ]);
    exit_code(['bin/console', 'cache:warmup', '--env=test', '--quiet'], $context);

    $log = context()->workingDirectory . '/var/phpunit/e2e.junit.xml';
    $wholeSuite = [] === $arguments;
    [$php, $arguments] = measure($coverage, 'e2e', $arguments);
    // The slowest classes first, by the history of PHPUnit (var/phpunit/test-run-history), so that the four processes end
    // together: alone, the suite takes 20 s instead of 24 s. Next to the rest of castor qa, the processor is the limit
    // and the gain is about 1 s. Without a history, as in CI, the order stays the default one. The default suite gains
    // nothing: its tests that run in a process of their own last 0.6 s each, of which the history counts a tenth.
    $exitCode = exit_code(
        [
            'php',
            ...$php,
            'vendor/bin/paratest',
            '--testsuite',
            'e2e',
            '--processes',
            '4',
            '--order-by',
            'duration-descending',
            '--log-junit',
            $log,
            ...$arguments,
        ],
        $context,
    );
    // A browser test drives Chromium through several pages: 500 ms would list them all. Before the tries below,
    // which write their own log and no coverage.
    slow_tests($log, limit: 3.0);
    test_reports('e2e', compareDurations: $wholeSuite && null === $coverage);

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

#[AsTask(
    description: 'Measures the line coverage of src/ by the "default" and "e2e" suites with turbocov, as HTML in var/coverage/html',
    aliases: ['coverage'],
)]
function coverage(
    #[AsOption(description: 'List instead the lines changed since the merge base of HEAD and this revision, with the working tree and the untracked files, that no test runs. HEAD: the current changes, HEAD~: with the last commit, main: the branch')]
    ?string $since = null,
): int {
    one_run_at_a_time();

    \make('stylesheet', 'chromium', 'test-database', 'e2e-database');

    $coverage = prepare_coverage($since);
    if (null === $coverage) {
        return 0;
    }

    parallel(
        fail_on_exit_code(static fn(): int => default_suite([], $coverage)),
        fail_on_exit_code(static fn(): int => e2e_suite([], $coverage)),
    );

    return null === $since ? coverage_report() : patch_coverage($since);
}

function coverage_dir(): string
{
    return context()->workingDirectory . '/var/coverage';
}

/**
 * Empties var/coverage and gives the files that the suites measure, as turbocov.collect_paths takes them: src/, or
 * its PHP files that changed since the merge base of HEAD and $since, as phpcov patch-coverage compares them. turbocov
 * puts no probe in the other files, which then run at full speed.
 *
 * @return string|null null when no PHP file of src/ changed
 */
function prepare_coverage(?string $since): ?string
{
    $dir = coverage_dir();
    fs()->remove($dir);
    fs()->mkdir("{$dir}/suites");

    if (null === $since) {
        return 'src';
    }

    $base = capture(['git', 'merge-base', 'HEAD', $since]);
    $files = array_filter([
        ...explode("\n", capture(['git', 'diff', '--name-only', '--relative', '--diff-filter=d', $base, '--', 'src/*.php'])),
        ...explode("\n", capture(['git', 'ls-files', '--others', '--exclude-standard', '--', 'src/*.php'])),
    ]);
    if ([] === $files) {
        io()->note("No PHP file of src/ changed since {$base}: no coverage to measure.");

        return null;
    }

    file_put_contents("{$dir}/changed.txt", implode("\n", $files) . "\n");

    return "@{$dir}/changed.txt";
}

/**
 * The options of PHP and the arguments of paratest that write the coverage of a suite to var/coverage/suites.
 * flake.nix loads turbocov switched off. PHP reads its settings at startup and when it compiles a file: they go to
 * paratest, which checks the driver before the run, and to each of its processes.
 *
 * @param string|null $coverage the files to measure, as turbocov.collect_paths takes them
 * @param list<string> $arguments of paratest
 *
 * @return array{list<string>, list<string>}
 */
function measure(?string $coverage, string $suite, array $arguments): array
{
    if (null === $coverage) {
        return [[], $arguments];
    }

    $php = ['-d', 'turbocov.enabled=1', '-d', "turbocov.collect_paths={$coverage}"];

    return [$php, [
        '--passthru-php=' . implode(' ', array_map(escapeshellarg(...), $php)),
        '--coverage-php',
        coverage_dir() . "/suites/{$suite}.cov",
        ...$arguments,
    ]];
}

/**
 * Merges the coverage of the suites into the HTML report, and prints its summary: the text report lists every class.
 */
function coverage_report(): int
{
    io()->section('Merging the coverage of the suites...');

    $dir = coverage_dir();
    $exitCode = exit_code(['vendor/bin/phpcov', 'merge', '--html', "{$dir}/html", '--text', "{$dir}/coverage.txt", "{$dir}/suites"]);

    if (preg_match('/^ Summary:\n(?: {2}.+\n)+/m', (string) @file_get_contents("{$dir}/coverage.txt"), $summary)) {
        io()->newLine();
        io()->write($summary[0]);
    }
    io()->writeln("Report: {$dir}/html/index.html");

    return $exitCode;
}

/**
 * Lists the changed lines of src/ that no test of the suites runs. A report, not a check: it fails only when phpcov
 * cannot compare the coverage with the changes.
 */
function patch_coverage(string $since): int
{
    io()->section('Coverage of the changes...');

    $dir = coverage_dir();
    $exitCode = exit_code(['vendor/bin/phpcov', 'merge', '--php', "{$dir}/all.cov", "{$dir}/suites"]);
    if (0 !== $exitCode) {
        return $exitCode;
    }

    $exitCode = exit_code(['vendor/bin/phpcov', 'patch-coverage', '--base', $since, "{$dir}/all.cov"]);

    // 1: some changed lines run in no test.
    return 1 === $exitCode ? 0 : $exitCode;
}

#[AsTask(description: 'Audits the Composer dependencies for security advisories')]
function security_audit(): int
{
    io()->section('Running Composer audit...');

    return exit_code(['composer', 'audit']);
}
