<?php

namespace prod;

use Castor\Attribute\AsOption;
use Castor\Attribute\AsTask;

use function Castor\context;
use function Castor\io;
use function Castor\run;

#[AsTask(description: 'Builds the production image from the flake, refreshing the download hashes of infra/packages/app.nix, and loads it into Docker')]
function build(): string
{
    hashes();

    io()->section('Building the production image');

    $c = context()->withWorkingDirectory(context()['root_dir']);
    $stream = trim(
        run(['nix', 'build', '.#docker-image-prod', '--no-link', '--print-out-paths'], context: $c->withPty(false))->getOutput(),
    );

    $loaded = run("{$stream} 2>/dev/null | docker load --quiet", context: $c->withQuiet())->getOutput();
    if (!preg_match('/^Loaded image: (\S+)$/m', $loaded, $matches)) {
        throw new \RuntimeException("docker load did not name the image it loaded:\n{$loaded}");
    }

    $image = $matches[1];
    run(['docker', 'tag', $image, 'rssbase:latest'], context: $c);
    io()->success("Loaded {$image}, also tagged rssbase:latest");

    return $image;
}

/**
 * A changed composer.lock or importmap.php changes what the fixed-output derivations of app.nix
 * download. Their name holds a hash of the lock, so Nix rebuilds them instead of reusing the old
 * downloads, and fails on the pinned hash: the new one is taken from that failure.
 */
#[AsTask(description: 'Writes the download hashes of the lock files to infra/packages/app.nix. In CI, only checks them')]
function hashes(
    #[AsOption(description: 'Fail on a stale hash, without writing it')]
    bool $check = false,
): void {
    $check = $check || false !== getenv('CI');

    io()->section('Checking the download hashes of infra/packages/app.nix');

    $c = context()->withWorkingDirectory(context()['root_dir'])->withPty(false)->withAllowFailure()->withQuiet();
    $file = context()['root_dir'] . '/infra/packages/app.nix';

    // In this order: the importmap download installs the Composer vendors first.
    foreach (['composerVendor', 'importmapVendor'] as $derivation) {
        $process = run(['nix', 'build', ".#app.{$derivation}", '--no-link'], context: $c);
        if ($process->isSuccessful()) {
            continue;
        }

        $error = $process->getErrorOutput();
        if (!preg_match('/specified:\s+(sha256-\S+)\s+got:\s+(sha256-\S+)/', $error, $matches)) {
            throw new \RuntimeException("Building {$derivation} failed:\n{$error}");
        }

        [, $old, $new] = $matches;
        if ($check) {
            throw new \RuntimeException("The hash of {$derivation} in {$file} is stale, {$new} is expected: run castor prod:hashes and commit it.");
        }

        $source = file_get_contents($file);
        if (1 !== substr_count($source, "\"{$old}\"")) {
            throw new \RuntimeException("{$file} does not hold {$old} exactly once.");
        }
        file_put_contents($file, str_replace("\"{$old}\"", "\"{$new}\"", $source));
        io()->note("{$derivation}: {$old} replaced by {$new}");

        run(['nix', 'build', ".#app.{$derivation}", '--no-link'], context: $c->withAllowFailure(false)->withQuiet(false));
    }
}
