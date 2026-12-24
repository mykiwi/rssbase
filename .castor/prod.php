<?php

namespace prod;

use Castor\Attribute\AsOption;
use Castor\Attribute\AsRawTokens;
use Castor\Attribute\AsTask;
use Symfony\Contracts\HttpClient\ResponseInterface;

use function Castor\capture;
use function Castor\context;
use function Castor\exit_code;
use function Castor\fs;
use function Castor\http_client;
use function Castor\io;
use function Castor\run;

#[AsTask(description: 'Builds the production image from the flake, refreshing the download hashes of infra/packages/app.nix, and loads it into Docker')]
function build(): void
{
    [$stream, $image] = image();

    run("{$stream} 2>/dev/null | docker load --quiet", context: context()->withQuiet());
    run(['docker', 'tag', $image, 'rssbase:latest']);
    io()->success("Loaded {$image}, also tagged rssbase:latest");
}

#[AsTask(description: 'Builds the production image of the last commit, pushes it to the registry of the VPS and deploys it with Dokploy')]
function deploy(): void
{
    // Never from the repository: it is public, and the names of the hosts stay out of it.
    // DOKPLOY_APPLICATION_ID is in the URL of the application in the dashboard, DOKPLOY_API_KEY in
    // Settings > Profile > API/CLI Keys.
    $env = \settings('RSSBASE_REGISTRY', 'DOKPLOY_URL', 'DOKPLOY_APPLICATION_ID', 'DOKPLOY_API_KEY');

    // Production runs a commit: an image of uncommitted changes could not be traced or rebuilt.
    $changes = capture(['git', 'status', '--porcelain', '--untracked-files=no'], context: context()->withWorkingDirectory(context()['root_dir']));
    if ('' !== $changes) {
        throw new \RuntimeException("Commit or stash these changes before deploying:\n{$changes}");
    }

    [$stream, $image] = image();
    $remote = "{$env['RSSBASE_REGISTRY']}/{$image}";

    // skopeo rather than docker push: CI has no Docker daemon. It needs a seekable archive, not the stream.
    // --insecure-policy: the policy checks the signatures of pulled images, and this one is built here.
    $archive = tempnam(sys_get_temp_dir(), 'rssbase-image-');
    try {
        timed('Writing the image archive', static fn() => run("{$stream} 2>/dev/null > {$archive}", context: context()->withQuiet()));
        timed("Pushing {$remote}", static fn() => run(['skopeo', '--insecure-policy', 'copy', '--quiet', "docker-archive:{$archive}", "docker://{$remote}"]));
    } finally {
        unlink($archive);
    }

    timed('Deploying with Dokploy', static fn() => dokploy_deploy($remote, $image));
}

/**
 * Points the application of Dokploy to the image, deploys it and waits for the result.
 */
function dokploy_deploy(string $remote, string $image): void
{
    $env = \settings('DOKPLOY_URL', 'DOKPLOY_APPLICATION_ID');
    $dokploy = rtrim($env['DOKPLOY_URL'], '/');
    $api = dokploy();
    $applicationId = $env['DOKPLOY_APPLICATION_ID'];

    // Dokploy answers these two with a bare "true", not an object. getContent() waits for the answer
    // and fails on an error status.
    // The registry answers only on the tailnet, without credentials: the VPS pulls from it like any peer.
    $api('POST', 'application.saveDockerProvider', ['json' => [
        'applicationId' => $applicationId,
        'dockerImage' => $remote,
        'username' => null,
        'password' => null,
        'registryUrl' => null,
    ]])->getContent();
    $api('POST', 'application.deploy', ['json' => ['applicationId' => $applicationId, 'title' => $image]])->getContent();

    // Dokploy queues the deploy: the application goes to "running", then to "done" or "error".
    $started = false;
    for ($deadline = time() + 600; time() < $deadline; sleep(3)) {
        $status = $api('GET', 'application.one', ['query' => ['applicationId' => $applicationId]])->toArray()['applicationStatus'] ?? null;
        $started = $started || 'running' === $status;

        if ('error' === $status) {
            throw new \RuntimeException("Dokploy failed to deploy {$remote}: see the deployment logs in {$dokploy}.");
        }
        if ($started && 'done' === $status) {
            io()->success("{$image} is deployed.");

            return;
        }
    }

    throw new \RuntimeException("The deploy of {$remote} did not finish in 10 minutes: see {$dokploy}.");
}

/**
 * @param list<string> $rawTokens
 */
#[AsTask(description: 'Opens Ember in the production container, over SSH on the host of Dokploy')]
function ember(#[AsRawTokens] array $rawTokens = []): int
{
    $env = \settings('DOKPLOY_URL', 'DOKPLOY_APPLICATION_ID');
    $api = dokploy();

    // Dokploy gives the server, the application and its container: none of them is written here.
    $application = $api('GET', 'application.one', ['query' => ['applicationId' => $env['DOKPLOY_APPLICATION_ID']]])->toArray();
    if (null !== $application['serverId']) {
        throw new \RuntimeException('The application runs on a server of Dokploy other than its own host, which prod:ember does not reach.');
    }

    // The stopped containers of the previous deploys are listed too.
    $containers = $api('GET', 'docker.getContainersByAppNameMatch', ['query' => ['appName' => $application['appName']]])->toArray();
    $running = array_values(array_filter($containers, static fn(array $container): bool => 'running' === $container['state']));
    $container = $running[0]['containerId'] ?? throw new \RuntimeException('No container of the application is running.');

    // ssh joins its arguments into one command for the shell of the host. Dokploy does not know the user of its own host,
    // and debian reaches the socket of Docker only through sudo.
    $command = implode(' ', array_map(escapeshellarg(...), ['sudo', 'docker', 'exec', '-it', $container, 'ember', ...$rawTokens]));
    $host = 'debian@' . parse_url($env['DOKPLOY_URL'], \PHP_URL_HOST);

    return exit_code(['ssh', '-t', $host, $command], context: context()->withTty());
}

/**
 * @return \Closure(string, string, array<string, mixed>): ResponseInterface
 */
function dokploy(): \Closure
{
    $env = \settings('DOKPLOY_URL', 'DOKPLOY_API_KEY');
    $url = rtrim($env['DOKPLOY_URL'], '/');

    return static fn(string $method, string $route, array $options): ResponseInterface => http_client()
        ->request($method, "{$url}/api/{$route}", ['headers' => ['x-api-key' => $env['DOKPLOY_API_KEY']], ...$options]);
}

/**
 * The flake builds a script that streams the image, so that no image archive lands in the Nix store.
 *
 * @return array{string, string} the script, and the image as rssbase:<commit>
 */
function image(): array
{
    // The downloads of the image only: it holds no browser. Not in the CI, which deploys a tree whose QA passed, there
    // or on a workstation, and checked them already: each check evaluates the flake again, 5 s, and a stale hash
    // stops the build of the image anyway.
    if (false === getenv('CI')) {
        timed('Checking the download hashes of the image', static fn() => download_hashes(['app.composerVendor', 'app.importmapVendor'], check: false));
    }

    $c = context()->withWorkingDirectory(context()['root_dir'])->withPty(false);
    $stream = timed('Building the production image', static fn(): string => trim(run(['nix', 'build', '.#docker-image-prod', '--no-link', '--print-out-paths'], context: $c)->getOutput()));
    $name = capture(['nix', 'eval', '--raw', '.#docker-image-prod.imageName'], context: $c);
    $tag = capture(['nix', 'eval', '--raw', '.#docker-image-prod.imageTag'], context: $c);

    return [$stream, "{$name}:{$tag}"];
}

/**
 * Runs a part of a task under its title, then gives its duration: the log of the CI gives only that of the whole step.
 *
 * @template T
 *
 * @param \Closure(): T $work
 *
 * @return T
 */
function timed(string $title, \Closure $work): mixed
{
    io()->section($title);
    $started = hrtime(true);
    $result = $work();
    io()->writeln(\sprintf('Duration: %.1f s', (hrtime(true) - $started) / 1e9));

    return $result;
}

#[AsTask(description: 'Moves the e2e suite to the last Playwright that playwright-php accepts: the lock of its server, then the revision and the hash of its browser')]
function playwright(): void
{
    $root = context()['root_dir'];
    $directory = sys_get_temp_dir() . '/rssbase-playwright-' . bin2hex(random_bytes(4));
    fs()->mkdir($directory);
    try {
        // The package.json of the installed playwright-php, in a directory of its own: npm resolves it again from scratch.
        fs()->copy("{$root}/app/vendor/playwright-php/playwright/bin/package.json", "{$directory}/package.json");
        run(['npm', 'install', '--package-lock-only', '--omit=dev', '--no-audit', '--no-fund', '--ignore-scripts'], context: context()->withWorkingDirectory($directory));
        fs()->copy("{$directory}/package-lock.json", "{$root}/infra/packages/playwright-server-lock.json", overwriteNewerFiles: true);
    } finally {
        fs()->remove($directory);
    }

    // The server from the new lock, then the revision and the hash of the browser it launches.
    \make('nix-hashes');
}

/**
 * A changed composer.lock or importmap.php changes what the fixed-output derivations of app.nix
 * download. Their name holds a hash of the lock, so Nix rebuilds them instead of reusing the old
 * downloads, and fails on the pinned hash: the new one is taken from that failure. The browser of
 * playwright-browsers.nix follows the Playwright that composer.lock installs, the same way.
 */
#[AsTask(description: 'Writes the download hashes of the lock files to infra/packages/. In CI, only checks them')]
function hashes(
    #[AsOption(description: 'Fail on a stale hash, without writing it')]
    bool $check = false,
): void {
    $check = $check || false !== getenv('CI');

    io()->section('Checking the download hashes of infra/packages/');

    playwright_browsers(context()['root_dir'] . '/infra/packages/playwright-browsers.json', $check);
    download_hashes(['app.composerVendor', 'app.importmapVendor', 'playwright-browsers'], $check);
}

/**
 * Builds each fixed-output derivation, and writes the hash that a failed build gives, or fails on it with $check.
 *
 * @param list<string> $derivations in the order of their builds: the importmap download installs the Composer vendors
 *                                  first
 */
function download_hashes(array $derivations, bool $check): void
{
    $c = context()->withWorkingDirectory(context()['root_dir'])->withPty(false)->withAllowFailure()->withQuiet();
    $packages = context()['root_dir'] . '/infra/packages';
    $files = [
        'app.composerVendor' => "{$packages}/app.nix",
        'app.importmapVendor' => "{$packages}/app.nix",
        'playwright-browsers' => "{$packages}/playwright-browsers.json",
        'frankenphp.src' => "{$packages}/frankenphp.nix",
        'frankenphp.goModules' => "{$packages}/frankenphp.nix",
    ];

    foreach ($derivations as $derivation) {
        $file = $files[$derivation];
        $process = run(['nix', 'build', ".#{$derivation}", '--no-link'], context: $c);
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

        run(['nix', 'build', ".#{$derivation}", '--no-link'], context: $c->withAllowFailure(false)->withQuiet(false));
    }
}

/**
 * Copies to $file the revision of the headless shell that the installed Playwright launches. Its hash
 * stays: the build of the new revision fails on it, and hashes() takes the new one from that failure.
 */
function playwright_browsers(string $file, bool $check): void
{
    // npm puts playwright-core next to playwright; pnpm, which installed it before the lock of infra/packages/, next to the
    // target of the playwright link: both are found from the resolved link.
    $playwright = realpath(context()['root_dir'] . '/app/vendor/playwright-php/playwright/bin/node_modules/playwright');
    if (false === $playwright) {
        throw new \RuntimeException('The Playwright server is not installed: run castor install.');
    }

    $installed = \dirname($playwright) . '/playwright-core/browsers.json';
    $browsers = array_column(json_decode(file_get_contents($installed), true, flags: \JSON_THROW_ON_ERROR)['browsers'], null, 'name');
    $wanted = array_intersect_key($browsers['chromium-headless-shell'], ['revision' => true, 'browserVersion' => true]);

    $pinned = json_decode(file_get_contents($file), true, flags: \JSON_THROW_ON_ERROR);
    if (array_intersect_key($pinned, $wanted) == $wanted) {
        return;
    }

    if ($check) {
        throw new \RuntimeException("{$file} pins revision {$pinned['revision']} of the headless shell, the installed Playwright launches {$wanted['revision']}: run castor prod:hashes and commit it.");
    }

    file_put_contents($file, json_encode([...$pinned, ...$wanted], \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES) . "\n");
    io()->note("playwright-browsers: revision {$pinned['revision']} replaced by {$wanted['revision']}");
}
