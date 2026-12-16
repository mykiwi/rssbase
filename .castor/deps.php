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
    // The commit takes whole files: a change already in one of them would go with the security update.
    if ('' !== \qa\git('status', '--porcelain')) {
        throw new \RuntimeException('The checkout has changes: commit or stash them before castor deps:fix.');
    }

    $advisories = advisories();
    if ([] === $advisories) {
        // An abandoned package fails the audit too: no update fixes it.
        return exit_code(['composer', 'audit', '--locked']);
    }

    $lock = context()['app_dir'] . '/composer.lock';
    $before = locked_packages($lock);
    io()->section('Updating ' . implode(', ', array_keys($advisories)));
    // Within the constraints of composer.json, and nothing more than the fix needs: a version that nobody reviewed
    // goes to production after the QA. Composer leaves out the versions that have advisories, and fails when none
    // other is allowed. --with-all-dependencies, as --with-dependencies keeps locked a dependency that composer.json
    // requires too: symfony/ux-live-component 3.9.1 needs symfony/ux-twig-component 3.9.1.
    $update = ['composer', 'update', ...array_keys($advisories), '--with-all-dependencies', '--minimal-changes', '--no-interaction', '--no-scripts'];
    if (0 !== exit_code($update)) {
        throw new \RuntimeException('No version allowed by composer.json fixes ' . implode(', ', array_keys($advisories)) . ': change the constraint by hand.');
    }
    $after = locked_packages($lock);

    // The cache:clear of the auto-scripts, which --no-scripts skips: the container compiled in debug mode writes
    // config/reference.php and config/schema.json again from the bundles installed. Left to the CI, whose QA wrote them,
    // they made the deploy refuse a changed tree.
    io()->section('Writing the reference and the schema of the configuration again');
    run(['bin/console', 'cache:clear', '--env=dev', '--quiet']);

    // composer.lock changes what the fixed-output derivations of app.nix download: their new hashes, instead of a
    // failure. Not the browser of playwright-browsers.json, which follows the Playwright of the lock of the server
    // in infra/packages/, that no update of composer.lock changes: no make nor npm to install that server.
    io()->section('Updating the download hashes of infra/packages/app.nix');
    \prod\download_hashes(['app.composerVendor', 'app.importmapVendor'], check: false);

    if (0 !== exit_code(['composer', 'audit', '--locked'])) {
        throw new \RuntimeException('composer.lock still has advisories after the update.');
    }

    $c = context()->withWorkingDirectory(context()['root_dir']);
    // composer.json too: bump-after-update raises its constraints to the versions installed.
    $files = ['app/composer.json', 'app/composer.lock', 'app/symfony.lock', 'app/config/reference.php', 'app/config/schema.json', 'infra/packages'];
    run(['git', 'add', ...$files], context: $c);
    run(['git', 'commit', '--quiet', '--message', message($advisories, $before, $after), '--', ...$files], context: $c);
    // A new dependency with a Flex recipe writes files that the commit above leaves out.
    $left = \qa\git('status', '--porcelain');
    if ('' !== $left) {
        throw new \RuntimeException("The update changed files that the commit leaves out:\n{$left}");
    }
    io()->success('Committed the update: once pushed to main, it goes through the whole QA of the CI before the deploy.');

    return 0;
}

/**
 * @return array<string, list<array{advisoryId: string, title: string, cve?: string|null, severity?: string|null, link?: string|null}>> the advisories of
 *                                                                                         composer.lock, by package
 */
function advisories(): array
{
    $output = run(['composer', 'audit', '--locked', '--format=json'], context: context()->withAllowFailure()->withQuiet())->getOutput();

    // An empty list when there is none, an object by package otherwise.
    return json_decode($output, associative: true, flags: \JSON_THROW_ON_ERROR)['advisories'] ?: [];
}

/**
 * @return array<string, array{version: string, repository: string|null}> each package of composer.lock, with the address
 *                                                                       of its repository when its source is Git
 */
function locked_packages(string $lock): array
{
    $content = json_decode(file_get_contents($lock) ?: '', associative: true, flags: \JSON_THROW_ON_ERROR);

    $packages = [];
    foreach ([...$content['packages'], ...$content['packages-dev']] as $package) {
        $url = $package['source']['url'] ?? null;
        $packages[$package['name']] = [
            'version' => $package['version'],
            'repository' => null === $url ? null : preg_replace('/\.git$/', '', $url),
        ];
    }

    return $packages;
}

/**
 * The subject names the versions and the number of advisories, the body each advisory with its severity and its link,
 * then the changelogs summary of every package that changed, as the plugin pyrech/composer-changelogs prints it:
 * --with-dependencies may change more packages than the vulnerable ones, and they all go to production.
 *
 * @param array<string, list<array{advisoryId: string, title: string, cve?: string|null, severity?: string|null, link?: string|null}>> $advisories
 * @param array<string, array{version: string, repository: string|null}> $before
 * @param array<string, array{version: string, repository: string|null}> $after
 */
function message(array $advisories, array $before, array $after): string
{
    $count = array_sum(array_map(\count(...), $advisories));
    $packages = array_keys($advisories);
    $updated = 1 === \count($packages)
        ? "{$packages[0]} from {$before[$packages[0]]['version']} to " . ($after[$packages[0]]['version'] ?? 'nothing')
        : \count($packages) . ' packages';
    $subject = "🔒️ fix(deps): update {$updated}, fixing {$count} security " . (1 === $count ? 'advisory' : 'advisories');

    $body = ['castor deps:fix found these advisories in composer.lock, and took the smallest update that composer.json allows.'];
    foreach ($advisories as $package => $packageAdvisories) {
        $body[] = '';
        $body[] = "{$package} {$before[$package]['version']}:";
        foreach ($packageAdvisories as $advisory) {
            $severity = null === ($advisory['severity'] ?? null) ? '' : " ({$advisory['severity']})";
            $body[] = '- ' . ($advisory['cve'] ?? $advisory['advisoryId']) . "{$severity}: {$advisory['title']}";
            if (null !== ($advisory['link'] ?? null)) {
                $body[] = "  {$advisory['link']}";
            }
        }
    }

    array_push($body, '', 'Changelogs summary:', ...changelogs($before, $after));

    return "{$subject}\n\n" . implode("\n", $body) . "\n";
}

/**
 * @param array<string, array{version: string, repository: string|null}> $before
 * @param array<string, array{version: string, repository: string|null}> $after
 *
 * @return list<string>
 */
function changelogs(array $before, array $after): array
{
    $lines = [];
    foreach ($before + $after as $name => $package) {
        $old = $before[$name]['version'] ?? null;
        $new = $after[$name]['version'] ?? null;
        if ($old === $new) {
            continue;
        }

        $lines[] = '';
        if (null === $new) {
            $lines[] = " - {$name} removed (installed version was {$old})";

            continue;
        }

        $repository = $after[$name]['repository'];
        $host = null === $repository ? null : parse_url($repository, \PHP_URL_HOST);
        if (null === $old) {
            $lines[] = " - {$name} installed in version {$new}";
        } else {
            $lines[] = rtrim(" - {$name} updated from {$old} to {$new} " . semver_change($old, $new));
            if (\in_array($host, ['github.com', 'gitlab.com'], true)) {
                $lines[] = "   See changes: {$repository}/compare/{$old}...{$new}";
            }
        }
        if ('github.com' === $host) {
            $lines[] = "   Release notes: {$repository}/releases/tag/{$new}";
        } elseif ('gitlab.com' === $host) {
            $lines[] = "   Release notes: {$repository}/-/tags/{$new}";
        }
    }

    return $lines;
}

/**
 * major, minor or patch, or nothing for a version that is not semantic, such as a branch.
 */
function semver_change(string $old, string $new): string
{
    $pattern = '/^v?(\d+)\.(\d+)\.(\d+)/';
    if (1 !== preg_match($pattern, $old, $from) || 1 !== preg_match($pattern, $new, $to)) {
        return '';
    }

    return match (true) {
        $from[1] !== $to[1] => 'major',
        $from[2] !== $to[2] => 'minor',
        default => 'patch',
    };
}
