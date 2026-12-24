<?php

namespace runtime;

use Castor\Attribute\AsOption;
use Castor\Attribute\AsTask;

use function Castor\capture;
use function Castor\context;
use function Castor\exit_code;
use function Castor\fs;
use function Castor\http_client;
use function Castor\io;
use function Castor\run;

const PHP_RECIPE = 'infra/packages/php.nix';
const FRANKENPHP_RECIPE = 'infra/packages/frankenphp.nix';

/**
 * The fingerprints of the keys of the release managers of PHP 8.6, from https://www.php.net/gpg-keys.php: the keyring
 * comes from the host that serves the tarball, so only a key named here proves anything. Another branch of PHP has
 * other release managers.
 */
const PHP_RELEASE_MANAGERS = [
    'D95C03BC702BE9515344AE3374E44BC9067701A5',
    '016895DE9A475111D537A6E69134FF30BC5A99B5',
    '5CFF17B64DC1C244F5D0EAC3E43535E2EB19010E',
];

/**
 * The Go modules of the server that FrankenPHP compiles in, at the version that the go.mod of its release pins.
 */
const EMBEDDED_MODULES = [
    'Caddy' => 'github.com/caddyserver/caddy/v2',
    'Mercure' => 'github.com/dunglas/mercure',
];

/**
 * How long a release of Caddy or of Mercure may wait for a release of FrankenPHP before the task fails. Of their last
 * 12 releases, FrankenPHP took 10 within 4 days and one after 13: sooner, a failure would ask for a human who has
 * nothing to do but wait.
 */
const EMBEDDED_GRACE_DAYS = 7;

#[AsTask(description: 'Looks for a release of PHP, FrankenPHP, Caddy or Mercure newer than the runtime of infra/packages/, and commits the update of PHP and of FrankenPHP once they build')]
function update(
    #[AsOption(description: 'Take a new minor or major release of FrankenPHP too, which the task leaves to a human otherwise')]
    bool $all = false,
): int {
    // Each commit takes a whole recipe: a change already in it would go with the update.
    if ('' !== \qa\git('status', '--porcelain')) {
        throw new \RuntimeException('The checkout has changes: commit or stash them before castor runtime:update.');
    }

    // A component whose check fails leaves its recipe as it was, and the other goes on.
    $updates = [];
    $failures = [];
    foreach (['PHP' => php(...), 'FrankenPHP' => static fn(): ?array => frankenphp($all)] as $name => $update) {
        io()->section($name);
        try {
            $updates[$name] = $update();
        } catch (\Throwable $e) {
            restore(recipe($name));
            $failures[] = "{$name}: {$e->getMessage()}";
        }
    }
    $updates = array_filter($updates);

    // The shell of the audit, whose castor runs on this PHP: a PHP that does not build there would lock every later
    // run out, and the QA and the deploy of the CI compile the same one. FrankenPHP links PHP, and no test of the QA
    // runs it: its build, which ends on "frankenphp version", is all that checks it before the deploy. Two updates
    // that do not build together are built one at a time, and the first that builds is kept, never both: FrankenPHP
    // first, on the PHP of the recipe, so that a PHP that does not build never holds a patch of FrankenPHP back.
    $root = context()['root_dir'];
    $recipes = [];
    foreach (array_keys($updates) as $name) {
        $recipes[$name] = file_get_contents("{$root}/" . recipe($name));
    }
    $attempts = [] === $updates ? [] : [array_keys($updates)];
    if (\count($updates) > 1) {
        $attempts = [...$attempts, ['FrankenPHP'], ['PHP']];
    }
    $built = [];
    foreach ($attempts as $kept) {
        foreach ($recipes as $name => $recipe) {
            \in_array($name, $kept, true) ? file_put_contents("{$root}/" . recipe($name), $recipe) : restore(recipe($name));
        }
        if (\prod\timed('Building the runtime with the update of ' . implode(' and of ', $kept), builds(...))) {
            $built = $kept;

            break;
        }
    }
    foreach (array_diff(array_keys($updates), $built) as $name) {
        restore(recipe($name));
        $failures[] = "{$name}: the runtime does not build with {$name} {$updates[$name]['version']}"
            . ([] === $built ? '.' : ', and builds without it.');
        unset($updates[$name]);
    }

    $c = context()->withWorkingDirectory(context()['root_dir']);
    foreach ($updates as $name => $update) {
        run(['git', 'commit', '--quiet', '--message', $update['message'], '--', recipe($name)], context: $c);
        io()->note(strtok($update['message'], "\n"));
    }
    $left = \qa\git('status', '--porcelain');
    if ('' !== $left) {
        throw new \RuntimeException("The update changed files that its commits leave out:\n{$left}");
    }

    io()->section('Caddy and Mercure');
    try {
        $failures = [...$failures, ...embedded_behind(pinned(recipe('FrankenPHP'), 'version'))];
    } catch (\Throwable $e) {
        $failures[] = "Caddy and Mercure: {$e->getMessage()}";
    }

    if ([] !== $failures) {
        // After the commits, which are good: the workflow of the audit pushes them, then fails on this.
        io()->error(['A human has to look at the runtime:', ...$failures]);

        return 1;
    }

    io()->success([] === $updates
        ? 'The runtime is at the last releases.'
        : 'Committed the update: once pushed to main, it goes through the whole QA of the CI before the deploy.');

    return 0;
}

/**
 * Moves the recipe to the last release of the branch of PHP that it builds, with the hash of its tarball, when php.net
 * has one and a release manager signed it.
 *
 * @return array{version: string, message: string}|null null when the recipe is at the last release
 */
function php(): ?array
{
    $current = pinned(PHP_RECIPE, 'version');
    $branch = implode('.', \array_slice(explode('.', $current), 0, 2));

    // An unknown branch answers 200 too, with an error and no version.
    $release = http_client()->request('GET', 'https://www.php.net/releases/index.php', ['query' => ['json' => '', 'version' => $branch]])->toArray();
    $version = $release['version'] ?? throw new \RuntimeException("php.net names no release of PHP {$branch}.");
    // It goes between the quotes of the recipe, where anything but a release number would be Nix code of php.net.
    if (!\is_string($version) || 1 !== preg_match('/^\d+\.\d+\.\d+$/D', $version)) {
        throw new \RuntimeException('php.net names a release of PHP that is no release number: ' . json_encode($version) . '.');
    }
    if (!str_starts_with($version, "{$branch}.")) {
        throw new \RuntimeException("php.net names PHP {$version} as the last release of {$branch}.");
    }
    // Not an older one either: the pages of php.net come from a cache.
    if (version_compare($version, $current, '<=')) {
        io()->writeln("PHP {$current} is the last release of {$branch}.");

        return null;
    }

    // The archive that the recipe of nixpkgs downloads.
    $tarball = "php-{$version}.tar.bz2";
    $sha256 = array_column($release['source'] ?? [], 'sha256', 'filename')[$tarball] ?? null;
    if (1 !== preg_match('/^[0-9a-f]{64}$/', $sha256 ?? '')) {
        throw new \RuntimeException("php.net gives no sha256 of {$tarball}.");
    }
    pin(PHP_RECIPE, 'version', $version);
    pin(PHP_RECIPE, 'hash', 'sha256-' . base64_encode(hex2bin($sha256)));

    // Nix refuses a download that has another hash than the one of php.net.
    $source = capture(['nix', 'build', '.#php.unwrapped.src', '--no-link', '--print-out-paths'], context: context()->withWorkingDirectory(context()['root_dir']));
    $key = release_manager($version, trim($source));
    // The signature covers the bytes of the tarball, not its name: an older release, signed too, would pass under the
    // number of the new one. The signed sources name their own release.
    $header = run(
        ['tar', '--extract', '--bzip2', '--to-stdout', '--file', trim($source), "php-{$version}/main/php_version.h"],
        context: context()->withPty(false)->withQuiet()->withAllowFailure(),
    )->getOutput();
    if (!str_contains($header, "#define PHP_VERSION \"{$version}\"\n")) {
        throw new \RuntimeException("The tarball that php.net serves as PHP {$version} holds the sources of another release.");
    }

    $security = \in_array('security', $release['tags'] ?? [], true);
    io()->note("PHP {$current} replaced by {$version}" . ($security ? ', a security release' : ''));

    return ['version' => $version, 'message' => implode("\n", [
        $security
            ? "🔒️ fix(deps): update PHP from {$current} to {$version}, a security release"
            : "⬆️ chore(deps): update PHP from {$current} to {$version}",
        '',
        "castor runtime:update found PHP {$version} on php.net" . ($security ? ', which marks it as a security release.' : '.'),
        'Its tarball has the sha256 that php.net gives, and a good signature of the key',
        "{$key} of a release manager of PHP {$branch}.",
        'The shell of the audit and FrankenPHP built with it before this commit.',
        '',
        "Changelog: https://www.php.net/ChangeLog-" . strtok($version, '.') . ".php#{$version}",
        '',
    ])];
}

/**
 * @return string the fingerprint of the key of the release manager who signed the tarball
 */
function release_manager(string $version, string $tarball): string
{
    $directory = sys_get_temp_dir() . '/rssbase-php-signature-' . bin2hex(random_bytes(4));
    fs()->mkdir($directory);
    try {
        foreach (['keyring.asc' => 'php-keyring.gpg', 'signature.asc' => "php-{$version}.tar.bz2.asc"] as $file => $name) {
            file_put_contents("{$directory}/{$file}", http_client()->request('GET', "https://www.php.net/distributions/{$name}")->getContent());
        }

        // One line for each good signature of a key of the keyring: its fingerprint.
        $signers = run(
            ['sqv', '--keyring', "{$directory}/keyring.asc", '--signature-file', "{$directory}/signature.asc", $tarball],
            context: context()->withPty(false)->withQuiet()->withAllowFailure(),
        )->getOutput();
    } finally {
        fs()->remove($directory);
    }

    $managers = array_intersect(PHP_RELEASE_MANAGERS, explode("\n", trim($signers)));
    if ([] === $managers) {
        throw new \RuntimeException("The tarball of PHP {$version} has no good signature of a release manager: compare https://www.php.net/gpg-keys.php with PHP_RELEASE_MANAGERS in .castor/runtime.php.");
    }

    return current($managers);
}

/**
 * Moves the recipe to the last release of FrankenPHP, with the hashes of its source and of its Go modules.
 *
 * @return array{version: string, message: string}|null null when the recipe is at the last release
 */
function frankenphp(bool $all): ?array
{
    $repository = 'https://github.com/php/frankenphp';
    $current = pinned(FRANKENPHP_RECIPE, 'version');

    // The page of the last release redirects to it: the last one published, never a pre-release nor a tag without a
    // release, and without the API of GitHub, which answers 60 requests an hour for the address of the whole spindle.
    $response = http_client()->request('GET', "{$repository}/releases/latest", ['max_redirects' => 0]);
    $location = $response->getHeaders(false)['location'][0] ?? '';
    if (1 !== preg_match('#/releases/tag/v(\d+\.\d+\.\d+)$#', $location, $match)) {
        throw new \RuntimeException("GitHub names no last release of FrankenPHP: status {$response->getStatusCode()}, redirected to \"{$location}\".");
    }
    $version = $match[1];
    if (version_compare($version, $current, '<=')) {
        io()->writeln("FrankenPHP {$current} is the last release.");

        return null;
    }

    $change = \deps\semver_change($current, $version);
    if (!$all && 'patch' !== $change) {
        throw new \RuntimeException("FrankenPHP {$version} is a {$change} release, left to a human: run castor runtime:update --all, try the server with castor start, then push.");
    }

    $before = embedded($current);
    pin(FRANKENPHP_RECIPE, 'version', $version);
    // Never the hash of the old source: fetchFromGitHub names its output "source" whatever the tag, so Nix finds the
    // old source by that hash, and builds the old release under the new version without a word.
    pin(FRANKENPHP_RECIPE, 'hash', 'sha256-AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=');
    // The Go modules after the source they are read from. A go.mod that asks for a newer Go than the one of the
    // recipe fails here, with the message of Go.
    \prod\download_hashes(['frankenphp.src', 'frankenphp.goModules'], check: false);
    $after = embedded($version);

    io()->note("FrankenPHP {$current} replaced by {$version}");

    $modules = [];
    foreach ($after as $name => $module) {
        $modules[] = "{$name} {$module}" . ($module === $before[$name] ? '' : " ({$before[$name]} before)");
    }

    return ['version' => $version, 'message' => implode("\n", [
        "⬆️ chore(deps): update FrankenPHP from {$current} to {$version}",
        '',
        "castor runtime:update found FrankenPHP {$version}, a {$change} release, as the last release on GitHub.",
        'It compiles ' . implode(' and ', $modules) . '.',
        'It built with the PHP of the recipe before this commit. No test of the QA runs it' . ($all ? '.' : ': the deploy is its first run.'),
        '',
        "Release notes: {$repository}/releases/tag/v{$version}",
        "See changes: {$repository}/compare/v{$current}...v{$version}",
        '',
    ])];
}

/**
 * @return array<string, string> the version of Caddy and of Mercure that a release of FrankenPHP compiles, by name
 */
function embedded(string $frankenphp): array
{
    // The go.mod of the module of the server, which the build of the recipe reads in the source of the same tag.
    $mod = http_client()->request('GET', "https://proxy.golang.org/github.com/dunglas/frankenphp/caddy/@v/v{$frankenphp}.mod")->getContent();

    $versions = [];
    foreach (EMBEDDED_MODULES as $name => $module) {
        if (1 !== preg_match('/^\s*' . preg_quote($module, '/') . ' v(\S+)/m', $mod, $match)) {
            throw new \RuntimeException("The go.mod of FrankenPHP {$frankenphp} requires no {$module}.");
        }
        $versions[$name] = $match[1];
    }

    return $versions;
}

/**
 * Caddy and Mercure reach the server through a release of FrankenPHP only: a module moved alone brings versions of
 * its dependencies that no release of FrankenPHP was tested with. So a release of theirs is only reported.
 *
 * @return list<string> the releases that waited for FrankenPHP for too long
 */
function embedded_behind(string $frankenphp): array
{
    $late = [];
    foreach (embedded($frankenphp) as $name => $compiled) {
        $proxy = 'https://proxy.golang.org/' . EMBEDDED_MODULES[$name];

        // The releases that FrankenPHP does not compile. The list of the proxy holds the pre-releases too.
        preg_match_all('/^v(\d+\.\d+\.\d+)$/m', http_client()->request('GET', "{$proxy}/@v/list")->getContent(), $releases);
        $missing = array_filter($releases[1], static fn(string $release): bool => version_compare($release, $compiled, '>'));
        if ([] === $missing) {
            io()->writeln("{$name} {$compiled} is the last release.");

            continue;
        }
        usort($missing, version_compare(...));
        [$first, $last] = [$missing[0], end($missing)];

        // The wait is the one of the first of them: counted from the last one, each new release would start it again.
        $released = http_client()->request('GET', "{$proxy}/@v/v{$first}.info")->toArray()['Time'];
        $days = intdiv(time() - (new \DateTimeImmutable($released))->getTimestamp(), 86400);
        $message = "{$name} {$first} is {$days} " . (1 === $days ? 'day' : 'days') . ' old'
            . ($first === $last ? '' : ", {$last} is the last release")
            . ", and FrankenPHP {$frankenphp} compiles {$name} {$compiled}";
        if ($days < EMBEDDED_GRACE_DAYS) {
            io()->warning("{$message}: only a release of FrankenPHP brings it.");

            continue;
        }
        $late[] = "{$message}: read its release notes, and patch the go.mod of FrankenPHP in " . FRANKENPHP_RECIPE . ' when a fix cannot wait.';
    }

    return $late;
}

function builds(): bool
{
    return 0 === exit_code(
        ['nix', 'build', '.#devShells.x86_64-linux.ci-audit', '.#frankenphp', '--no-link'],
        context: context()->withWorkingDirectory(context()['root_dir'])->withPty(false),
    );
}

function recipe(string $component): string
{
    return ['PHP' => PHP_RECIPE, 'FrankenPHP' => FRANKENPHP_RECIPE][$component];
}

function restore(string $recipe): void
{
    \qa\git('checkout', '--', $recipe);
}

/**
 * @return string the value of an attribute that the recipe sets once, as: version = "8.6.1";
 */
function pinned(string $recipe, string $attribute): string
{
    if (1 !== preg_match_all(pattern($attribute), file_get_contents(context()['root_dir'] . "/{$recipe}"), $matches)) {
        throw new \RuntimeException("{$recipe} does not set {$attribute} exactly once.");
    }

    return $matches[1][0];
}

function pin(string $recipe, string $attribute, string $value): void
{
    $current = pinned($recipe, $attribute);
    $file = context()['root_dir'] . "/{$recipe}";
    file_put_contents($file, preg_replace_callback(
        pattern($attribute),
        static fn(array $match): string => str_replace("\"{$current}\"", "\"{$value}\"", $match[0]),
        file_get_contents($file),
    ));
}

function pattern(string $attribute): string
{
    return '/^\s+' . preg_quote($attribute, '/') . ' = "([^"]+)";$/m';
}
