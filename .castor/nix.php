<?php

namespace nix;

use Castor\Attribute\AsTask;

use function Castor\capture;
use function Castor\context;
use function Castor\fs;
use function Castor\io;
use function Castor\run;

#[AsTask(
    description: 'Pushes the dev shell and the downloads of the lock files to the Cachix cache, for the machines that trust it to download PHP, FrankenPHP and the vendors instead of building them',
)]
function cache(): void
{
    ['CACHIX_CACHE' => $cache, 'CACHIX_AUTH_TOKEN' => $token] = \settings('CACHIX_CACHE', 'CACHIX_AUTH_TOKEN');

    io()->section("Pushing the dev shell and the downloads to {$cache}.cachix.org");

    $c = context()->withWorkingDirectory(context()['root_dir']);
    $directory = sys_get_temp_dir() . '/rssbase-dev-shell-' . bin2hex(random_bytes(4));
    fs()->mkdir($directory);
    try {
        // The profile is a link to the dev shell in the store. cachix pushes what it leads to, except
        // what cache.nixos.org already holds.
        run(['nix', 'develop', '--profile', "{$directory}/profile", '--command', 'true'], context: $c);
        // The fixed-output derivations of app.nix, which castor prod:hashes builds in each QA.
        $downloads = explode(
            "\n",
            trim(capture([
                'nix',
                'build',
                '.#app.composerVendor',
                '.#app.importmapVendor',
                '.#playwright-browsers',
                '--no-link',
                '--print-out-paths',
            ], context: $c)),
        );
        run(['cachix', 'push', $cache, "{$directory}/profile", ...$downloads], context: $c->withEnvironment([
            'CACHIX_AUTH_TOKEN' => $token,
        ]));
    } finally {
        fs()->remove($directory);
    }
}
