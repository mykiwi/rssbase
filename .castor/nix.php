<?php

namespace nix;

use Castor\Attribute\AsTask;

use function Castor\context;
use function Castor\fs;
use function Castor\io;
use function Castor\run;

#[AsTask(description: 'Pushes the dev shell to the Cachix cache, for the machines that trust it to download PHP and FrankenPHP instead of compiling them')]
function cache(): void
{
    ['CACHIX_CACHE' => $cache, 'CACHIX_AUTH_TOKEN' => $token] = \settings('CACHIX_CACHE', 'CACHIX_AUTH_TOKEN');

    io()->section("Pushing the dev shell to {$cache}.cachix.org");

    $c = context()->withWorkingDirectory(context()['root_dir']);
    $directory = sys_get_temp_dir() . '/rssbase-dev-shell-' . bin2hex(random_bytes(4));
    fs()->mkdir($directory);
    try {
        // The profile is a link to the dev shell in the store. cachix pushes what it leads to, except
        // what cache.nixos.org already holds.
        run(['nix', 'develop', '--profile', "{$directory}/profile", '--command', 'true'], context: $c);
        run(['cachix', 'push', $cache, "{$directory}/profile"], context: $c->withEnvironment(['CACHIX_AUTH_TOKEN' => $token]));
    } finally {
        fs()->remove($directory);
    }
}
