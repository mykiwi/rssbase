<?php

namespace deps;

use Castor\Attribute\AsTask;

use function Castor\context;
use function Castor\exit_code;
use function Castor\io;
use function Castor\run;

#[AsTask(description: 'Audits composer.lock and commits the smallest update of its vulnerable packages that fixes them, with the download hashes of infra/packages/')]
function fix(): int
{
    $advisories = advisories();
    if ([] === $advisories) {
        // An abandoned package fails the audit too: no update fixes it.
        return exit_code(['composer', 'audit', '--locked']);
    }

    $lock = context()['app_dir'] . '/composer.lock';
    $before = locked_versions($lock);
    io()->section('Updating ' . implode(', ', array_keys($advisories)));
    // Within the constraints of composer.json, and nothing more than the fix needs: a version that nobody reviewed
    // goes to production after the QA. Composer leaves out the versions that have advisories, and fails when none
    // other is allowed.
    $update = ['composer', 'update', ...array_keys($advisories), '--with-dependencies', '--minimal-changes', '--no-interaction', '--no-scripts'];
    if (0 !== exit_code($update)) {
        throw new \RuntimeException('No version allowed by composer.json fixes ' . implode(', ', array_keys($advisories)) . ': change the constraint by hand.');
    }
    $after = locked_versions($lock);

    // composer.lock changes what the fixed-output derivations of infra/packages/ download. Without CI, castor
    // prod:hashes writes their new hashes instead of failing on them.
    run(['make', '--silent', '--no-print-directory', 'nix-hashes'], context: context()->withEnvironment(['CI' => false]));

    if (0 !== exit_code(['composer', 'audit', '--locked'])) {
        throw new \RuntimeException('composer.lock still has advisories after the update.');
    }

    $c = context()->withWorkingDirectory(context()['root_dir']);
    // composer.json too: bump-after-update raises its constraints to the versions installed.
    $files = ['app/composer.json', 'app/composer.lock', 'app/symfony.lock', 'infra/packages'];
    run(['git', 'add', ...$files], context: $c);
    run(['git', 'commit', '--quiet', '--message', message($advisories, $before, $after), '--', ...$files], context: $c);
    io()->success('Committed the update: once pushed to main, it goes through the whole QA of the CI before the deploy.');

    return 0;
}

/**
 * @return array<string, list<array{title: string, cve?: string|null, advisoryId: string}>> the advisories of
 *                                                                                         composer.lock, by package
 */
function advisories(): array
{
    $output = run(['composer', 'audit', '--locked', '--format=json'], context: context()->withAllowFailure()->withQuiet())->getOutput();

    // An empty list when there is none, an object by package otherwise.
    return json_decode($output, associative: true, flags: \JSON_THROW_ON_ERROR)['advisories'] ?: [];
}

/**
 * @return array<string, string> the version of each package of composer.lock
 */
function locked_versions(string $lock): array
{
    $packages = json_decode(file_get_contents($lock) ?: '', associative: true, flags: \JSON_THROW_ON_ERROR);

    return array_column([...$packages['packages'], ...$packages['packages-dev']], 'version', 'name');
}

/**
 * @param array<string, list<array{title: string, cve?: string|null, advisoryId: string}>> $advisories
 * @param array<string, string> $before
 * @param array<string, string> $after
 */
function message(array $advisories, array $before, array $after): string
{
    $lines = [];
    foreach ($advisories as $package => $packageAdvisories) {
        $lines[] = "{$package} {$before[$package]} → " . ($after[$package] ?? 'removed') . ':';
        foreach ($packageAdvisories as $advisory) {
            $lines[] = '- ' . ($advisory['cve'] ?? $advisory['advisoryId']) . ' ' . $advisory['title'];
        }
    }

    return '🔒️ fix(deps): update ' . implode(', ', array_keys($advisories)) . ", which had security advisories\n\n" . implode("\n", $lines) . "\n";
}
