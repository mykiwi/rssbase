<?php

namespace nix;

use Castor\Attribute\AsTask;

use function Castor\capture;
use function Castor\context;
use function Castor\exit_code;
use function Castor\fs;
use function Castor\io;
use function Castor\run;

#[AsTask(
    description: 'Pushes the dev shell and the downloads of the lock files to the Cachix cache, for the machines that trust it to download PHP, FrankenPHP and the vendors instead of building them',
)]
function cache(): void
{
    push_to_cache('.');
}

/**
 * @param string $flake the flake whose dev shell and downloads go to the cache: the checkout, or a commit
 */
function push_to_cache(string $flake): void
{
    ['CACHIX_CACHE' => $cache, 'CACHIX_AUTH_TOKEN' => $token] = \settings('CACHIX_CACHE', 'CACHIX_AUTH_TOKEN');

    io()->section("Pushing the dev shell and the downloads to {$cache}.cachix.org");

    with_cached_paths($flake, static fn(string $shell, array $downloads) => run(['cachix', 'push', $cache, $shell, ...$downloads], context: context()->withEnvironment([
        'CACHIX_AUTH_TOKEN' => $token,
    ])));
}

/**
 * Builds the production image of a commit and pushes it to the cache, which the CI reads: its deploy downloads the
 * image instead of building it, 15 s at the median, with the 120 MB of the tools of the build.
 *
 * @param string $flake the commit, which the CI builds, as git+file://<root>?rev=<commit>
 */
function push_image_to_cache(string $flake): void
{
    ['CACHIX_CACHE' => $cache, 'CACHIX_AUTH_TOKEN' => $token] = \settings('CACHIX_CACHE', 'CACHIX_AUTH_TOKEN');
    $c = context()->withWorkingDirectory(context()['root_dir'])->withPty(false);

    $stream = \prod\timed('Building the production image for the CI', static fn(): string => trim(run([
        'nix',
        'build',
        "{$flake}#docker-image-prod",
        '--no-link',
        '--print-out-paths',
    ], context: $c)->getOutput()));
    // What the image leads to, except what a cache holds already: the release, and the layers and the script that
    // stream the image.
    \prod\timed("Pushing it to {$cache}.cachix.org", static fn() => run(['cachix', 'push', $cache, $stream], context: $c->withEnvironment([
        'CACHIX_AUTH_TOKEN' => $token,
    ])));
}

/**
 * Whether the binary caches hold what the CI would build otherwise: the packages of the dev shell and the downloads.
 * Not the environment of the dev shell itself, which no cache holds and which the CI writes in an instant.
 */
function in_cache(string $flake): bool
{
    ['CACHIX_CACHE' => $cache] = \settings('CACHIX_CACHE');

    return with_cached_paths($flake, static function (string $shell, array $downloads) use ($cache): bool {
        $packages = array_diff(explode("\n", trim(capture(['nix-store', '--query', '--references', $shell]))), [$shell]);
        $absent = absent_from("https://{$cache}.cachix.org", [...$packages, ...$downloads]);

        return [] === absent_from('https://cache.nixos.org', $absent);
    });
}

/**
 * @param list<string> $paths
 *
 * @return list<string> those that the binary cache does not hold
 */
function absent_from(string $cache, array $paths): array
{
    if ([] === $paths) {
        return [];
    }

    // An absent path is null, without an error. Nix keeps the answers of a binary cache for an hour when a path is
    // absent and a month when it is there: the question is asked again, as the CI will.
    $info = json_decode(
        capture([
            'nix',
            'path-info',
            '--option',
            'narinfo-cache-negative-ttl',
            '0',
            '--option',
            'narinfo-cache-positive-ttl',
            '0',
            '--json',
            '--json-format',
            '1',
            '--store',
            $cache,
            ...$paths,
        ], context: context()->withQuiet()),
        associative: true,
        flags: \JSON_THROW_ON_ERROR,
    );

    return array_keys(array_filter($info, static fn(?array $path): bool => null === $path));
}

/**
 * Builds the dev shell and the downloads of the lock files, and gives their store paths to $use.
 *
 * @template T
 *
 * @param string $flake as nix develop takes it
 * @param callable(string, list<string>): T $use
 *
 * @return T
 */
function with_cached_paths(string $flake, callable $use): mixed
{
    $c = context()->withWorkingDirectory(context()['root_dir']);
    $directory = sys_get_temp_dir() . '/rssbase-dev-shell-' . bin2hex(random_bytes(4));
    fs()->mkdir($directory);
    try {
        // nix develop gives no path of the dev shell but a profile, a link to it in the store, which also keeps it
        // from the garbage collector while $use runs. cachix pushes what it leads to, except what
        // cache.nixos.org already holds.
        run(['nix', 'develop', $flake, '--profile', "{$directory}/profile", '--command', 'true'], context: $c);
        // The fixed-output derivations of app.nix, which castor prod:hashes builds in each QA.
        $downloads = explode(
            "\n",
            trim(capture([
                'nix',
                'build',
                "{$flake}#app.composerVendor",
                "{$flake}#app.importmapVendor",
                "{$flake}#playwright-browsers",
                '--no-link',
                '--print-out-paths',
            ], context: $c)),
        );

        return $use(realpath("{$directory}/profile") ?: throw new \RuntimeException('nix develop wrote no profile.'), $downloads);
    } finally {
        fs()->remove($directory);
    }
}
