# Project

RssBase is an RSS reader built on AT Protocol: login and user data (subscriptions, favorites) live in the user's PDS through an open lexicon,
so switching readers loses neither. The read state stays in RssBase. Open to any AT Protocol account, social layer later. Vision: [`forge/vision.md`](forge/vision.md). Glossary of the interface: [`forge/glossaire.md`](forge/glossaire.md).

## Stack

PHP 8.6, Symfony 8.2 on FrankenPHP in worker mode, SQLite through Doctrine, Twig, Twig Components and Live Components, the UX Toolkit Shadcn kit,
Tailwind through AssetMapper. Details: [`forge/stack.md`](forge/stack.md).

- `app/`: the Symfony application. [`app/AGENTS.md`](app/AGENTS.md) gives its Symfony conventions.
- `flake.nix`: the dev shell, and the shells of the CI, `ci-qa`, `ci-audit` and `ci-deploy`, which hold only the tools that their step runs,
  each one a part of the dev shell. It pins tool versions through `nixpkgs-multiverse`, except for the packages of `infra/packages/`, which pin their own
  source or binary (PHP, turbocov, Igor, FrankenPHP, Mago, symfony-lsp, flarectl, Ember, the CLI of Tangled, the Chromium of the e2e suite,
  the development image).
  `infra/frankenphp/Caddyfile` is the server configuration.
- `castor.php` and `.castor/`: the tasks. They ask `app/Makefile` for generated files (vendor, importmap, stylesheet, Chromium, database), which it
  rebuilds only when a source changed.
- `infra/observability/`: Prometheus, Loki, Grafana and Alloy, that Dokploy deploys as an application of type Compose next to RssBase. Alloy
  scrapes the metrics of the application on the network of Dokploy and reads the logs of every container through the socket of Docker. The head
  of `compose.yaml` gives its settings.

## Commands

Run them from the repository root, through the dev shell:

- `nix develop -c castor install`: installs the application.
- `nix develop -c castor start`: serves it in the foreground on `http://localhost:8000`, or the next free port, with the worker of Messenger
  (`messenger:consume async feeds_now scheduler_default feeds imports pages`), the worker of the language model
  (`messenger:consume suggestions analyses`) and the Mercure hub of FrankenPHP, whose JWT key it draws at each start. When the code changes, it restarts the workers,
  rebuilds the stylesheet and reloads the browser. The worker of Messenger stops after its message when a file of `src/` or `config/` changes, and starts again with the new code, as after a crash. `castor stop` stops it. Browsers refuse a cookie for `localhost`: to stay signed in on both languages, use
  `http://rssbase.localhost:8000` and `http://fr.rssbase.localhost:8000`.
- `nix develop -c castor qa`: formats, lints and analyzes with Mago, checks with symfony-lsp and the `bin/console lint:*` commands, audits with
  Igor the state that the services keep from one request of a worker to the next, checks the translations, runs the PHPUnit `default` and `e2e` suites. With `CI=1`,
  it checks the formatting instead of fixing it. On a clean checkout (no change, no untracked file, no `app/.env.test.local` nor
  `app/phpunit.xml`), it does the same, migrates the test databases from scratch, runs `composer audit`, which warns without failing,
  and once the QA passes, notes the tree of `HEAD` in `refs/notes/qa`, unless the checkout changed meanwhile: the note of a tree
  survives a reworded or redated commit, and a change of any file drops it. A tree already noted runs nothing, unless
  `--force`. `castor list` shows the single tasks (`qa:phpunit`, `qa:e2e`...).
  The tasks that run tests take `app/var/qa.lock`: a second run waits for the first, as two runs at once share the test databases and
  fail each other's tests. Each suite writes a span for each test, with its duration, its result and the peak and the delta of its
  memory, to `app/var/phpunit/<suite>.telemetry.jsonl`, OTLP JSON lines that each run empties first (flow-php/phpunit-telemetry-bridge in
  `phpunit.dist.xml`), for `jq` (`.resourceSpans[].scopeSpans[].spans[]`). No metrics: the extension writes them when the root suite
  ends, which no worker of paratest reaches. After each suite, the QA reports from these spans the tests that used more than
  half of the `memory_limit` of `phpunit.dist.xml`, with a warning past 80 %, and those that took twice as long as in the slowest of the
  last five whole runs, kept in `app/var/phpunit/<suite>.durations.json`, the load of the machine set aside: a test that stays slow is
  reported for three runs. Neither fails the QA. They do not see the duration nor the memory of a test of `#[RunInSeparateProcess]`, whose
  span is the one of the parent process, and a run without spans says so. The `e2e` suite runs its slowest classes first, by the history
  of PHPUnit, which the CI does not have.
- `nix develop -c castor qa:igor`: the audit of Igor alone. The binary `igor` of the dev shell (`infra/packages/igor.nix`) reads the map of the
  services that the bundle of `igor-php/igor-php` writes in `var/cache/dev` when the container compiles: both stay at the same version. Not
  `vendor/bin/igor-php`, which downloads the binary from GitHub with no hash to check. `app/igor.json` leaves out the code of `vendor/`.
  `app/igor-baseline.json` lists the findings checked and found safe, each with its reason: Igor ignores a finding of a file whose message
  the baseline lists for that file, whatever its line, so a new finding with the same message in the same file passes too. A new
  finding fails the QA: fix it, or add its entry by hand with its reason. `igor --generate-baseline .` writes the file again from scratch,
  every reason replaced by a placeholder.
- `nix develop -c castor qa:coverage`: measures the line coverage of `src/` by the `default` and `e2e` suites, run at once, and merges them
  with phpcov into `app/var/coverage/html/index.html`, with a summary. `--since=<revision>` measures only the PHP files of `src/` changed
  since the merge base of HEAD and the revision, with the working tree and the untracked files, and lists their changed lines that no
  test runs (`phpcov patch-coverage`): `--since=HEAD` for the current changes, `--since=HEAD~` with the last commit, `--since=main` for a
  branch. It is a report: an uncovered line does not fail it. `castor qa --coverage-since=<revision>` adds the same list to the QA. The
  driver is the turbocov extension (`infra/packages/turbocov.nix`, with `shipmonk/turbocov-phpunit`), which adds about 30 % to the time
  of the `default` suite when it measures all of `src/`. The files it does not measure get no probes and run at full speed. The PHP of
  the dev shell loads it switched off (`turbocov.enabled = 0` in `flake.nix`): the tasks turn it on for paratest and its processes.
  FrankenPHP and the production image do not load it.
- `nix develop -c castor bench:database`: builds `app/var/data_bench.db` again from scratch, in about 30 seconds, to measure the plans
  and the durations of the queries at the scale of production: the migrations of the tree, then `app:bench:database`, a command of the
  environment `dev` only (`App\Command\BenchDatabaseCommand`). Its reader, `did:plc:benchreader234567abcdefgh`, follows 650 feeds, 50 of
  them in private, among about 255,000 articles: 21,000 unread articles, 96,000 read ones and 16,000 received in the last 30 days, copies
  in several feeds, a category "aggregator", old addresses of feeds, failing feeds and feeds silent for months. 50 other readers follow
  40 feeds each. The command writes through the columns of the migrated tables and `ArticleCopy`, and prints its counts. It runs no
  `ANALYZE`, as production has no statistics of SQLite. Point a script at it with
  `DATABASE_URL=sqlite:///%kernel.project_dir%/var/data_bench.db`.
- `nix develop -c castor docker:up`: serves `app/` mounted in the development image on `http://localhost:8080`, or the next free port. When the code
  changes, it restarts the workers and reloads the browser, but only `castor start` rebuilds the stylesheet. It runs no worker of Messenger and its
  Mercure hub has no JWT key: the readings of the feeds do not run there. Its messages wait in the database of the workers until a worker
  of `castor start` consumes them. `castor docker:down` stops it.
- `nix develop -c castor prod:build`: builds the production image, the application (`infra/packages/app.nix`) and its runtime, and loads it into
  Docker as `rssbase:<commit>` and `rssbase:latest`. The tag is the short hash of the commit it is built from, followed by `-dirty` when the tree has
  uncommitted changes. The image serves HTTP on port 8080 behind a reverse proxy, refuses to start when
  `SYMFONY_DECRYPTION_SECRET` does not decrypt the vault of `app/config/secrets/prod/`, and keeps the databases (`data.db`, and `data_workers.db` for Messenger), the contents of the articles (`articles/`), the sessions and the shared cache in `/data`.
  The packages of `vendor/` are links to the download of Composer, a layer of its own that changes only with `composer.lock`, and
  `public/bundles/` a relative link into them: a deploy pushes and pulls the layer of the release alone, about 4 MB.
  Its entrypoint reveals `MERCURE_JWT_SECRET` from the vault for the Mercure hub of Caddy, and runs the two workers of `messenger:consume`, of
  the feeds and of the language model, each in a loop next to FrankenPHP.
  `castor prod:ember` shows its traffic and the threads and workers of FrankenPHP with Ember, from the admin endpoint and the
  `metrics` option of Caddy that the image turns on. The image serves the same metrics on port 9180, which the reverse proxy does not route,
  for the Prometheus of `infra/observability/`.
  Its errors, of the requests and of the worker, go to Sentry through sentry/sentry-symfony (`config/packages/sentry.yaml`), whose
  `SENTRY_DSN` is in the vault: `bin/console secrets:set SENTRY_DSN --env=prod`. Without a DSN (dev, CI), the SDK sends nothing. The entries
  of the logs from the level info go there too, outside the channel `deprecation`, as logs of Sentry with their level, their channel and
  their context (DIDs, handles), except an entry that carries an exception, which is an event already. The channels `http_client` and
  `messenger` send theirs from the level warning: the spans and the transaction of each message show each request and each message. The SDK sends them at the end of the
  request and of each message of the worker, and those the worker writes between two messages after each message
  (`App\EventListener\SendLogsToSentry`). The router logs the address of a request without its query (`App\Log\RedactRequestQuery`).
  Every request, command and message of the worker is a transaction, with the spans of Doctrine (the executions, without the parameters
  of the queries), the cache and the HTTP client, not of Twig, whose span for each component passes the 1,000 spans of a transaction: the bundle traces the requests and the commands, `App\EventListener\TraceWorkerMessages` the
  messages, each in its own scope (`isolate_context_by_message`). A span of the HTTP client leaves out the address of a site
  (`App\Log\RedactSiteAddressInSpans`), no header of an answer is kept, nor the headers that give the address of the visitor, and no
  request of RssBase carries the headers `sentry-trace` and `baggage`. The counters `feed.reading`, by `result` (`changed`,
  `unchanged`, `unreachable`, `unreadable`, `not_found`), `article.arrival` and `http.client.request`, by `client` (`atproto`, `feed`,
  `image`: every request of `App\AtProto\BoundedHttpClient`), count the readings of the feeds, their new articles and the HTTP calls.
  The analyses of the articles count in `article.analysis.queued`, `article.analysis`, by `result` (`analyzed`, by `platform`,
  `retried`, `failed`), the distribution `article.analysis.delay` (from the arrival of the article to its analysis, in seconds), all
  three by `origin` (`arrival`, or `catch_up` for the hourly catch-up), and `article.analysis.tokens`, by `platform`.
  The categories suggested for a feed count in `category.suggestion`, by `result` (`suggested`, `none`, `failed`), the distribution
  `category.suggestion.delay` (from the request of the page to the answer, in seconds) and `category.suggestion.tokens`.
  The searches of the new address of a failing feed count in `feed.address_search`, by `result` (`found`, `none`), and the
  subscriptions that move or merge to the address found in `feed.address_suggestion.used`.
  Each minute, `App\Metrics\RecordGauges` gives the gauges `account.count` (the accounts that signed in once), `account.connected`
  (the accounts seen in the last hour, as the date of a visit is written once an hour at most) and `feed.count`, by `state` (`ok` or
  the failure), of the feeds read for an account seen in 30 days. Sentry checks the home page every minute (an uptime monitor of the
  project).
  The errors that the code logs on the channel `app` also become events, without their context. The 4xx answers do not:
  `ignore_exceptions` leaves out every `HttpExceptionInterface`, so a 5xx thrown as an `HttpException` would be left out as well. Each event
  carries the commit of the build (`SENTRY_RELEASE`, written by `infra/packages/app.nix`). `/admin/sentry`, for the accounts of `ADMIN_DIDS`, shows the state and the version, and
  triggers an exception, a failure in the worker and a logged error.
- `nix develop -c castor prod:deploy`: builds the image of the last commit, refusing uncommitted changes, pushes it with skopeo to the registry
  of the VPS and deploys it with Dokploy, then waits for the result. It reads `RSSBASE_REGISTRY` (the registry host), `DOKPLOY_URL`,
  `DOKPLOY_APPLICATION_ID` and `DOKPLOY_API_KEY` from the environment, or else from `.env`, which Git ignores and `.env.dist` gives the shape of:
  no host name of the production belongs in this public repository.
  Both answer only on the tailnet. Each part of the task ends with its duration. In CI, it checks no download hash, which the QA of
  the tree checked. CI (`.tangled/workflows/ci.yml`, Spindle) is one workflow, since the workflows of a pipeline run in parallel and
  only steps run in order: it runs `castor qa` on each push to `main` and each pull request to `main`, not on the push of another branch (two
  pipelines at once slow each other down), then on `main` joins the tailnet as an ephemeral `tag:ci` node to deploy, in the shell
  `devShells.ci-deploy` of the flake (castor and skopeo only), with the blob cache of skopeo kept from one run to the next, so that it
  uploads only the layers that changed. The log of the deploy gives when the tailnet and the shell were ready, whether the path to the
  registry was direct or relayed by Tailscale, and what `tailscale netcheck` finds of UDP in the VM. Its Nix downloads what nixpkgs marks for a local build (`always-allow-substitutes`). For a pull request,
  it fetches the target branch and runs `castor qa --coverage-since` with the commit of that branch: the log ends with the changed lines of
  `src/` that no test runs. On a push to `main`, it reads `refs/notes/qa` with git alone first, and enters neither the shell `ci-qa` nor `castor qa` for a tree whose QA passed locally;
  a run started by hand or a pull request never reads the notes. Each step ends its log with its duration, and the QA with the time it took
  to get the shell `ci-qa`, the dev shell without sqv, FrankenPHP, flarectl, the CLI of Tangled, jq, skopeo, cachix and the shortcuts. On each push, the knot prints the command that shows the log of the pipeline in a terminal
  (`ssh -t -p 3333 tangled.org <DID> <commit>`).
- `nix develop -c castor push`: pushes the current branch to tangled, whose CI deploys `main`, then to GitHub, the remotes found by their
  address. It refuses a branch that one of them moved, runs `castor qa` on a clean tree without a note and pushes nothing when it fails, makes
  sure that Cachix or cache.nixos.org hold the packages of the dev shell and the downloads (`castor nix:cache` otherwise, which needs
  `CACHIX_AUTH_TOKEN`), then pushes the branch with `refs/notes/qa` to tangled in one push. For `main`, it then builds the production image of
  the commit and pushes it to Cachix while the CI starts: its deploy downloads the image instead of building it, when the image is there
  first. With changes in the checkout, it pushes without a QA, which the CI runs then. A `git push` stays possible: without a note, the CI runs the whole QA. `git push tangled :refs/notes/qa` turns the
  skip off until the next `castor push`.
- `nix develop -c castor deps:fix`: audits `composer.lock` and, for the packages with an advisory, commits the smallest update that
  `composer.json` allows, with the dependencies that it needs, those that `composer.json` requires too included
  (`--with-all-dependencies --minimal-changes`, and `bump-after-update` raises their constraints), with the download hashes of
  `infra/packages/app.nix`, without the server of Playwright, whose browser no update of `composer.lock` changes, and with
  `config/reference.php` and `config/schema.json`, which the container of `dev` writes again: left to the QA of the CI, they made the
  deploy refuse a changed tree. Composer leaves out by itself the versions that have an advisory: without another allowed version, the task fails and
  commits nothing. The QA of the CI does not audit, as the advisories depend on the day, not on the commit: `.tangled/workflows/audit.yml`
  runs the task every two hours, and by hand, in the shell `ci-audit` (PHP, Composer, castor and sqv), then pushes its commit to the branch of the run with the SSH key of the account of
  RssBase, a collaborator of the repository (`RSSBASE_PUSH_SSH_KEY`, a secret of the repository: the private key in base64,
  `base64 -w0 < key`, whose type and fingerprint the log shows). On `main`, that push runs the whole QA of
  `ci.yml` before the deploy. Deleting the secret turns the push off. A failure shows only on the page of the pipelines.
  Then the same run does the same with `castor runtime:update`.
- `nix develop -c castor runtime:update`: looks for a release of the runtime that `infra/packages/` builds, newer than its recipes,
  and commits each update that builds. PHP: the last release of its branch on php.net (`php.nix`: the version, and the hash from the
  sha256 that php.net gives), once sqv finds on its tarball a good signature of a release manager of the branch, whose fingerprints
  `.castor/runtime.php` pins (`PHP_RELEASE_MANAGERS`, from `php.net/gpg-keys.php`: another branch has others), and its sources name
  that release. FrankenPHP: the last
  release published on GitHub (`frankenphp.nix`: the version, then the hash of the source and the one of the Go modules, each taken
  from the failure of its download), a patch release only: a minor or a major one fails the task until a human runs it with `--all`
  and tries the server. Then the task builds the shell `ci-audit` and FrankenPHP: when two updates do not build together, it builds
  each alone, FrankenPHP first, and keeps the first that builds. It commits each recipe that built in a commit of its own. No test of the QA runs FrankenPHP:
  the deploy is the first run of a new one. Caddy and Mercure come only with a release of FrankenPHP, at the versions of its
  `go.mod`: the task compares them with their releases on the proxy of Go, warns of a newer one, and fails once the first release
  that FrankenPHP lacks is 7 days old. It fails, after its commits, on whatever it leaves to a human: a check without an answer,
  a release that does not build, a tarball without a signature. `audit.yml` runs it under `cachix watch-exec`, with
  `CACHIX_AUTH_TOKEN`, in a run that pushed no fix of `castor deps:fix`, as a run pushes once: the run compiles a new PHP and its
  FrankenPHP for about 10 minutes, under the 15 of the spindle, and the pipeline of its push downloads them. It pushes the commits
  of the task even when the task fails. Nothing follows the Go that
  compiles FrankenPHP, the libraries of the dated set of nixpkgs (OpenSSL, curl, SQLite, ICU) nor Ember.
- `nix develop -c castor ci:timings`: shows how long each step of the last runs of a workflow on `main` took (`--last=20`,
  `--workflow=ci.yml` or `audit.yml`): median, p90 and slowest, by kind of run (push with the QA skipped or run, schedule, by hand,
  failed), with the parts that `castor prod:deploy` times and the paths to the registry. It reads the public API of the spindle of tangled
  (`org.tangled.ci.queryPipelines`, and the log of each run over the WebSocket of `org.tangled.ci.subscribePipelineLogs`), no secret
  needed.
- `nix develop -c tangled`: the CLI of Tangled, for the issues, the pull requests and the pipelines of the repository, which it finds from
  the remotes of the checkout (`-R mykiwi.dev/rssbase.io` otherwise). `tangled auth login <handle>` logs in once through the PDS, in the
  browser. Then `tangled pipeline list`, `tangled pipeline logs -p <id>` (the log of a pipeline, streamed until it ends), `tangled issue
  list`, `tangled pull create --fill`; `tangled <command> --help` for the rest.
- `nix develop -c castor prod:ember`: opens Ember in the running production container, through SSH as `debian`, and sudo for Docker, on the host of `DOKPLOY_URL`. Dokploy
  gives the container, through the `DOKPLOY_*` settings of `prod:deploy`, so that no name of the production is written in the repository. The arguments go to
  Ember (`castor prod:ember status`).
- `nix develop -c castor nix:cache`: pushes the dev shell and the Composer and importmap downloads of `infra/packages/app.nix` to the Cachix cache named
  by `CACHIX_CACHE`, with the write token `CACHIX_AUTH_TOKEN`, both read like the settings of `prod:deploy`. CI takes from it (`NIX_CONFIG` in
  the workflow, not its `substituters` key, whose proxy refuses the nar names of Cachix) the project's builds of PHP and FrankenPHP,
  instead of compiling them for 8 minutes, and the downloads that the hash check of `castor qa` builds, instead of a minute of downloading.
  After a change of `flake.nix`, `flake.lock`, `infra/packages/` or the lock files of `app/`, a CI of `main` that runs the QA fills the cache
  too with the paths of `ci-qa`, pushing each one as soon as it is built, but that run compiles first. FrankenPHP is not one of them. `castor push` runs the task when a path is missing, as a CI
  that skips the QA fills nothing and its deploy would compile. Spindle stops a workflow after
  15 minutes, a limit of its operator that no workflow file can change.
- `nix develop -c castor lexicon:publish`: publishes the schemas of `lexicons/` as `com.atproto.lexicon.schema` records in the AT Protocol account of
  RssBase, read like the settings of `prod:deploy` (`RSSBASE_LEXICON_HANDLE`, `RSSBASE_LEXICON_APP_PASSWORD`), and prints the DNS record
  `_lexicon.feed.rssbase.io` that names that account, to create with flarectl.
- `nix develop -c castor mate tools:list`: lists the diagnostic tools of Mate (profiler, logs, container), from any directory of the repository. Usage:
  [`app/mate/AGENT_INSTRUCTIONS.md`](app/mate/AGENT_INSTRUCTIONS.md).
- `.mcp.json` declares the Playwright MCP server, to drive a browser.

## Sign-in

- The application is its own AT Protocol OAuth client (`app/src/AtProto/`). Without `ATPROTO_CLIENT_PRIVATE_JWK`, it is a loopback client: sessions last two
  weeks, and the provider sends the browser back to `http://127.0.0.1:<port>/oauth/callback`, which forwards to the site the visitor started from. With the
  key, it is a confidential client whose metadata is `https://<domain>/oauth-client-metadata.json`. The production key is in the vault of
  `app/config/secrets/prod/`, with `APP_SECRET`. Replace it with `bin/console app:atproto:generate-client-key | bin/console secrets:set ATPROTO_CLIENT_PRIVATE_JWK - --env=prod`.
  The decryption key of the vault, `prod.decrypt.private.php`, stays out of Git: production receives it as `SYMFONY_DECRYPTION_SECRET`, the output of
  `php -r 'echo base64_encode(require "config/secrets/prod/prod.decrypt.private.php");'`. A real environment variable wins over the vault.
- The pages under `/admin` are for the accounts whose DID `ADMIN_DIDS` lists, separated by commas, in `app/.env`
  (`App\Security\AdminVoter`), and a rule of `access_control` reserves all of `/admin` to them. The tests list Bob instead
  (`app/.env.test`). The menu of their account leads to `/admin`, an EasyAdmin dashboard (`App\Controller\Admin\AdminDashboardController`)
  whose menu leads to every tool: the pages of `AdminController`, `SentryController` and `SpacesController` are pages of
  EasyAdmin through `#[AdminRoute]`, on Bootstrap markup that EasyAdmin styles. `/admin` shows the numbers of RssBase in
  cards with charts (the method of the dataviz skill): the accounts (those of the gauges of Sentry and the readers of 30 days),
  the subscriptions by place and the feeds by the result of their last reading as segmented bars, the new articles and the
  readings of the feeds, failed or not, of the last 30 days as columns (`feed_day`, `feed_reading_day`), and the SQLite files
  (`App\Admin\SqliteFiles`), with the 20 feeds whose contents take the most room as bars. `/admin/accounts` lists the accounts, the
  newest first, 50 a page, with their public subscriptions as their last visit left the index, never their private ones
  (`App\Admin\AccountList`). `/admin/feeds` lists the feeds of those counts whose last reading failed, the most followed
  first, then the oldest outage, 50 a page, with the number of their readers, never who they are, and the cause of the
  last failure (`App\Admin\FailingFeedList`). Each opens the history of the readings of the feed over 12 months, followed
  by the administrator or not. `/admin/messenger` frames the dashboard of the workers of Messenger
  (zenstruck/messenger-monitor-bundle), served on `/admin/messenger/monitor`. `/admin/language-model-call` and
  `/admin/article-analysis` list the calls to the language model and the analyses of the articles, to browse, filter and
  search, read only. The pages of EasyAdmin load `assets/admin.js`, not the assets of the reading site: EasyAdmin keeps its
  styles in the cascade layer `ea`, which the preflight and the base of `app.css` override. Its stylesheet, `assets/styles/admin.css`,
  is a build of Tailwind of its own (`bin/console tailwind:build assets/styles/admin.css`, which `make stylesheet`, `castor start`
  and `infra/packages/app.nix` run after the one of `app.css`), with the utilities of the calendar of the readings only, its
  colors for the light and the dark scheme of EasyAdmin, and the styles of the charts. EasyAdmin serves its own CSS and
  JavaScript from `public/bundles/`, which `assets:install` fills (`make bundles`, and the build of `infra/packages/app.nix`).
  The menu links to the tools of production, each in a tab of its own, as all of them refuse to be framed
  (`X-Frame-Options: DENY`): the quota of the Gemini API in Google AI Studio, in the section of the AI (`ADMIN_AI_QUOTA_URL`),
  then at its end the application in Dokploy (`ADMIN_DEPLOYMENTS_URL`) and the issues of the error tracker (`ADMIN_SENTRY_URL`).
  Their addresses name the hosts and the Google project of production, so they are secrets of the vault of
  `app/config/secrets/prod/` (`bin/console secrets:set ADMIN_SENTRY_URL --env=prod`); empty, as in `app/.env`, the menu leaves
  the link out.
- The OAuth tokens and the DPoP key live in the PHP session, in `app/var/sessions/<environment>`. The `account` table is only a trace of the logins:
  `bin/console dbal:run-sql 'SELECT did, handle, last_login_at FROM account'`.
- RssBase asks to write `io.rssbase.feed.subscription` only (`app.atproto.scope` in `app/config/services.yaml`), and for the library of the account:
  its personal space `io.rssbase.feed.library`, with the collections named (`lexicons/README.md`). A provider that answers `invalid_scope` is asked again
  without the space: the login never depends on it, and its private subscriptions stay in RssBase as with a PDS without spaces. Every write goes through `com.atproto.repo.applyWrites` or `com.atproto.space.applyWrites`, and a
  read of the library goes with the tokens too (`App\AtProto\Space`), with a DPoP proof bound to the access token and the nonce of the PDS, which the
  session keeps apart from the one of the authorization server (`App\Security\PdsNonce`). `/admin/spaces`, for the accounts of `ADMIN_DIDS`, shows
  whether the session holds the access and whether the PDS serves spaces, and runs a round trip in the library of the account.
- The tests never reach the network: `app/tests/Fake/FakeAtProtoNetwork.php` answers for DNS, DID documents, the PDS (its repositories and its spaces too)
  and the authorization server, and publishes the fake sites and feeds of `FakeWeb`. `FakeLanguageModels` answers for the APIs of the language
  models. The tests run Messenger with `sync://` and keep the updates of Mercure in `FakeHub`; the browser tests subscribe to `FakeMercureStream`.

## Domain rules

- No captive data: user data belongs in the PDS or an AT Protocol space. The local database is allowed only as temporary storage with an export and a
  planned migration. The read state is the one lasting exception (principle 1 of the vision): RssBase keeps it, without export or migration.
- The lexicon is a public, versioned contract. Breaking changes need a new version, never a silent edit. Its schemas and their documentation, with
  the identity of a feed and the key of its record, are in `lexicons/`.
- RssBase reads the followed feeds once for all their readers, in the worker of Messenger: each hour on the beat of `App\Feed\Refresh\FeedSchedule`,
  while an account that follows the feed came back in the last 30 days, and at once when a reader waits (a new subscription, a feed
  not read for 2 hours at the opening of a page, "Refresh"). One worker consumes `async feeds_now scheduler_default feeds imports pages` in that order, so a
  reading that a reader waits for passes before the hourly ones. The readings that a reader waits for go 50 to a message, which reads them 6
  at a time and writes each one as it ends (`App\Feed\FeedFetcher::fetchEach`): one worker still writes everything. An hourly reading is a
  message of its own, so that a waited reading never waits behind several. The articles are public content of the sites, shared by their readers, never user data: their rows live in the `article`
  table, their contents in one SQLite file per feed in `ARTICLES_DIR` (`App\Article\ArticleBodies`). `account_feed` is an index of the
  subscriptions of each account, rebuilt from its PDS and its library at each opening of "Articles", of a feed, of "History" or of "Subscriptions": the lists join it, so an
  account sees only the articles of its feeds. The public subscriptions stay in a cache with the revision of the repository
  (`App\Subscription\Store\RepositorySubscriptions`): while the revision stays, the PDS does not list them again.
- The content of an article reaches a page only through `App\Article\ArticleContent`, which cleans it, and its images only through the signed
  relay `/images`: the browser of a reader contacts no site but RssBase, YouTube and Vimeo.
- Subscriptions are public by default and can be switched to private per feed. Favorites are private, stored in spaces. A private
  subscription lives in the library of the account (`App\Subscription\Store`). When the PDS serves no spaces (`App\AtProto\Space\SpaceProbe`, a request
  without a token), it lives in the `private_subscription` table, which exports as OPML and moves to the library at the first login that grants it
  (`App\EventListener\SpaceAccessOnLoginListener`). A change of visibility writes the new copy before it deletes the old one, and a visit deletes the
  public copy of a private subscription (`App\Subscription\VisibilityChange`). `account_feed` keeps the place of each subscription: a session that may
  not read the library keeps its feeds, and a login that refuses it removes them. A feed followed in private is erased with its articles once nobody
  follows it (`App\Feed\Refresh\ForgottenFeeds`), and the logs of the HTTP client hold no address of a site (`App\Log\RedactSiteAddress`).
- The categories of a subscription are the `tags` of its record: a public subscription shows them to anyone, a private one keeps them in the
  library. `account_feed_category` indexes them with `account_feed`, for the bar of "Articles", the list of a category and the filter of
  "Subscriptions". The screen of a category (`App\Subscription\CategoryChange`) renames or deletes it in each record that has it. The screen
  "Edit" of a feed changes its title, its categories, its visibility and its address (`App\Subscription\SubscriptionEdit`). A new address
  (`App\Subscription\AddressChange`) writes the record of the new feed before it deletes the old one, and `moved_feed` keeps the old feed for
  the account: the lists show its articles under the new feed, and the page of the feed shows those seen before the move. A memo goes a day
  after the account leaves the new feed, or at once when the account follows the old feed again. The erasure of the forgotten private feeds
  spares the feeds that a memo names, so those of an account absent for 30 days stay until its next visit. An address that leads to another
  feed that the account follows proposes to merge the two subscriptions: the form shows the one that remains at that address, with the
  title of the form, the categories of both and the most private visibility, and its "Save" sends the key of that feed in `merge`
  (`App\Subscription\SubscriptionMerge`): an address changed on the proposal gets a proposal of its own. The subscription that remains is written first, with the oldest date of the two, through the
  same writes as an edit; then the index keeps the old feed under it with a memo, without skipping the backlog of the kept feed
  (`App\Repository\AccountFeedRows::merged`); then the records of the old subscription are deleted. A feed that only the index holds, in a
  library that the session cannot read, is refused as before.
- A reader who puts a feed in the category "aggregator", in any case and under no other name, reads the articles that its entries relay.
  At each reading, for every feed, the worker keeps in `article.target_url` the first link of the content of an entry to another site
  than the one of the feed, when the address of the entry stays on that site or is missing (`App\Article\ArticleTarget`): the same for
  every reader of the feed. The lists and the page of an article return it only to an account that puts the feed it follows in the
  category, through an `EXISTS` on `account_feed_category`: the line names its site, "Original" and `/articles/{id}/original` open it,
  and the page adds "View on <site>" toward the entry. `article.url` stays the address of the entry, for the full article, the analyses,
  the sections of the statistics and the relative links of the content. `feed.targets_version` keeps the version of the rule
  (`ArticleTarget::VERSION`) that found the targets of the feed: the next reading of a feed behind it, failed or not, computes the
  targets of all its articles again from its file (`App\Feed\Refresh\ArticleTargets`), and a new site of the feed puts it behind. The
  reading asks for the icons of the sites of the targets only for a feed that an account puts in the category
  (`App\Feed\Icon\LinkedSiteIcons`).
- The lines of a feed in the category "aggregator" propose "Subscribe" to the site that they name, when its pages announce a
  feed that the reader does not follow. After each reading of a feed that an account puts in the category, the worker looks for
  the feeds that the page of each article of the last 30 days announces (`App\Feed\Announced\`), when the article leaves the site
  of the feed: its target, else the address of its entry. The messages go to the transport `pages`, which the worker takes last,
  12 articles each, 6 pages at a time, 15 seconds each. A page that announces none, or does not answer, takes the feeds of the
  home page of its site, which `cache.site_icons` keeps with its icon for 30 days, and a copy of the article in another feed takes
  the result of the first. No address is guessed. `article.announced_feeds` keeps the feeds found, 20 at most, null until the
  search and `[]` when none: public content of the site, the same for every reader. The lines return the column only to an
  account that puts the feed it follows in the category, and `App\Subscription\SiteProposals` keeps the button for a session
  that may write, when the account follows neither a feed found nor a feed whose site holds the address of the article ("www."
  left out, a path of the site that prefixes the one of the address segment by segment, else the host of the feed). A click
  reads the article again for the account, never its feeds from the request: one feed is opened (`FeedLocator::open`, the
  limiter `feed_lookups`) and followed in private, without a category (`App\Subscription\SiteSubscriber`), and the list shows
  "Subscribed privately to {title}" with "Undo" for 8 seconds. Several feeds lead to "Choose a feed" (`article_subscribe`),
  which leads back to the list that `from` names (`App\Article\ListPaths`), or to "Subscriptions" for an unknown one.
- An OPML import (`App\Subscription\Import`) keeps the feeds of the file in temporary tables, `opml_import` and its
  lines, from the review to their writing in the account: the user chooses public, private or ignored for each feed
  before anything is written, and a review with a private feed asks for the library first. The worker opens and reads
  each line on the transport `imports`, which it takes last. It holds no tokens: the page of the import
  (`App\Twig\Components\ImportProgress`) writes the opened lines with those of the session, and their feeds enter the
  index without unread articles, as the first reading came before them. A line lives until its feed is written; a
  review left for a day is erased, and the erasure of the forgotten private feeds spares the feeds of the lines that
  wait.
- The field of the categories of "Edit" opens a list of the page (`categories_field_controller.js`): the categories of the account
  with the number of their feeds, filtered without case nor accents, then "Create". Without JavaScript, the `<datalist>` of the browser
  stays. For the accounts of `ADMIN_DIDS` only (`App\Subscription\Suggestion\SuggestionAccess`), the list starts with "AI suggestions"
  (`App\Twig\Components\SuggestedCategories`): the first entry in the field sends `SuggestCategories` on the transport `suggestions`,
  which the worker of the language model takes before `analyses`, and the page waits for 30 seconds at most. The request holds the
  title that the feed announces, the address of its site without its query, its last 20 titles, the categories of the public
  subscriptions and those of the edited one: never a category that only other private subscriptions have, nor anything that
  names the account, its title of the feed or the visibility of the subscription (`App\Repository\CategorizedFeeds`). The names
  of the answer that are valid stay for 30 days in `account_feed.suggested_categories`, for that account alone, and go with the
  row of the subscription. Each display compares them with the categories that the reader has now
  (`SuggestedCategory::among`): 3 at most, a new name only when no category of the reader suits the feed, "aggregator" never as a
  new name. No row of `language_model_call` keeps these calls, as their requests hold categories of the reader.
- The statistics of a feed, on its first page (`App\Twig\Components\FeedStatistics`), read two tables of counters derived from
  its articles, the same for all its readers: `feed_day`, its articles by day in UTC, and `feed_section`, its articles by
  site and by section of their addresses (`App\Feed\Statistics\ArticleSections`), with the date of the first. The
  transaction of `ArticleRepository::record` keeps them for the new articles and the new addresses of articles
  (`App\Repository\FeedStatisticsRepository`). The migration that created them filled them from the articles
  (`App\Feed\Statistics\StatisticsRebuild`, which the tests compare with the counters kept), and the erasure of a
  forgotten feed erases them. They count the articles of the feed only, not those of a feed it moved from.
- The statistics of a feed show the history of its readings too, and its first page says when its last reading failed.
  `App\Feed\Refresh\ReadingResult` counts every reading (hourly, "Refresh", a new subscription, the opening of an
  imported feed) in `feed_reading_day`, a row by feed and by day in UTC with its failures by kind
  (`App\Repository\FeedReadingRepository`), the same for all the readers of the feed, and the erasure of a forgotten feed
  erases it. A day without a row is a day when RssBase did not read the feed; the days before the first row, from before
  the migration that created the table, are before the history. A failure keeps its cause on the feed
  (`feed.failure_cause`): the status of the answer, or a word of the closed list `App\Feed\FailureCause`, never the
  message of the error, which holds the address of the site.
- A feed whose readings fail for 3 days gets a search of its new address on its site, once a week while the outage lasts
  (`App\Feed\NewAddress\`). `feed.failing_since` keeps the first failed reading since the last one that succeeded; the
  reading that fails sends `SearchFeedAddress` to the transport `feeds` when the search is due (`Feed::needsAddressSearch`),
  never for an address that the client refused as private. So only the feeds that RssBase still reads, for an account
  seen in 30 days, are searched. "Refresh" is a reading as another: it sends the search when the search is due, never
  sooner. A first wave reads the page of the site, the home pages of
  the hosts of the site and of the feed, and `/feed`, `/rss.xml`, `/atom.xml` and `/index.xml` on the site
  (`SiteAddresses`); a second wave reads the feeds that those pages announce: 12 documents at most, 15 seconds each, all
  of a wave at once. A feed found is a candidate when a page announces it, or when it lives on the site of the feed or
  where the pages of the site redirect, and never under an address of the failing feed, the one of its subscriptions
  included (`Candidates`). A candidate is kept only when it shares the address of an article with the failing feed (an
  entry whose address has a fragment, as a comment, counts for none), or has its title without its case and its
  spaces; the one that shares the most wins, then the same title, then the first announced (`Kinship`). A feed that
  never answered gets the feed that the home page of its host announces, when it announces one only, the failing feed
  counted. The address found
  (`feed.suggested_url`, after its permanent redirections) and the date of the search (`feed.address_searched_at`) are
  public content of the feed, the same for all its readers; a reading that succeeds erases the three columns. The line
  of the feed in "Subscriptions" and its page propose it with "Use", which opens "Edit" with the address read on the
  feed (`feeds_edit_suggestion`), never from the request, and "Ignore", which hides it in this browser only: the
  refusal stays in the local storage, by feed and address (`ignore_suggestion_controller.js`), and an adopted style
  sheet hides it, which the renders of the live components do not undo. The pill "Failing (N)" of the filter of
  "Subscriptions" keeps the feeds whose last reading failed.
- A feed is silent when it answers but publishes no more (`App\Feed\SilentFeed`, `App\Repository\SilentFeeds`): its
  last reading succeeded, and its last article in `feed_day`, from 1991 on as for the statistics, is more than 3
  months old, or, for a feed without an article, its first day in `feed_reading_day` with a reading that succeeded. A
  failing feed is never silent. A fact of the feed, the same for all its readers. The pill "Silent (N)", after
  "Failing (N)", keeps the silent feeds, and the line of a silent feed says "No articles since <date>", or "No
  articles".
- "Subscriptions" opens on a line of totals above the feeds (`App\Twig\Components\SubscriptionTotals`), for an
  account that follows a feed: the feeds by visibility, the failing and the silent ones, which lead to their pill,
  counted in the places that the list reads (`Subscriptions::readablePlaces()`), the unread articles as "Articles"
  counts them, and the articles received in the last 30 days. An article received is a row of
  `account_article`, unread or read, whose copy shown is dated in the period, in a feed that the account follows,
  old addresses included (`App\Repository\ReceivedArticles`): neither a row of a shelf alone nor a row marked
  `before_subscription`, and each article once whatever its copies. The page renders the list first, which brings
  the index up to date, then the totals above it: the actions of the list render neither again. "Overview", folded,
  shows the 10 feeds that brought the most articles in 30 days, then by title, each with a bar of its articles read
  and unread, where each feed counts its copy of an article, as the unread counts of the lines do
  (`App\Twig\Components\FeedsOverview`). It is a live component rendered lazily in the folded block: its query runs
  once the block opens. The rows count by feed before they meet the index of the feeds, the read ones through the
  partial index `idx_account_article_read_published`: on `data_bench.db`, the articles received count in 10 to
  40 ms, against 231 ms with a join for each row, and the chart in 20 to 90 ms, on a laptop whose speed varies by a
  factor of 3 with its load.
- The copies of an article make one line. At each reading, the worker keeps on each article the key of the address of its entry
  (`article.address_key`, `App\Article\ArticleAddress`: the address normalized as the address of a feed, without the parameters
  `utm_*`, else the id of the article), the key of its target (`article.target_key`), and whether its address leaves the site of its
  feed (`article.leaves_site`). For an account, the key of an article is the key of its target when the account puts the feed in the
  category "aggregator" and the entry has a target, else the key of its address; the articles of the feeds that the account follows,
  old addresses included, with the same key are the copies of one article (`App\Repository\ArticleCopy`, the one place of this rule
  in SQL). A copy is an original when it does not take its target and its address stays on the site of its feed, a relay otherwise.
  The line shows the original that came first, else the most recent relay by the date of its entry, and says "+N sources" for the
  other copies, except on the page of a feed, which keeps all its entries. The page of an article names the feed of each other copy
  (`App\Repository\ArticleSources`), with "View on <site>" toward an entry that leads elsewhere than the article.
- Read state is a mark per article and per account, the same for all its copies, kept in RssBase and never written to the PDS: one
  row of `account_article` for each key of the account. An article of a followed feed is unread (`unread = 1`), read (`read_at`, the
  date of reading that orders the history), or older than the subscription (no row, or a row of a shelf alone). An article older
  than the subscription that the account opens or puts on a shelf gets a row marked `before_subscription`, which the arrival of a
  copy unsets: it never counts as received. The row keeps the
  copy shown, its feed and its date, which order the lists, the number of the other copies, and `copy_feeds`, the JSON list of the
  feeds of the index that have a copy, which the counts by feed and by category and the list of a category read. Partial indexes, one
  for each list, which DBAL cannot write for SQLite: the migration writes them (`App\Entity\AccountArticle`). A new copy makes the
  article unread unless it is read, a feed that enters the index brings unread its `feed.entry_count` most recent articles, and the
  rows stay when the account leaves the feed: the lists and the counters join `account_feed`. `App\Repository\ArticleCopies` keeps
  the rows on the copies at each event: a reading, a feed that enters or leaves the index or moves, a feed put in or taken out of
  "aggregator", an entry whose key or site changes, a forgotten feed erased. A copy whose key changes takes the state of its row to its
  new key, read winning over unread and each date keeping the oldest one: a feed taken out of "aggregator" gives its entries the state
  of their article. `App\Article\ReadState` and `App\Repository\AccountArticleRepository` act on all the copies at once; opening an
  article, or its original through `/articles/{id}/original`, marks it read.
- "Favorites" and "Read later" (`App\Article\Shelf`) are a prototype of the interface: their dates live in the row of
  `account_article` of the article, without export, until the lexicon of the library holds them (the line `favoris` of the
  backlog, which must keep them for all the copies). The star and the clock of a line put an article on a shelf or take it out.
  "Read later" keeps an article until the reader checks it as read (`ReadState::check`): opening it, or "Mark this page as read",
  leaves it there.
- Feeds display chronologically. No ranking algorithm.
- A language model may analyze the new articles of a feed (`App\Article\Analysis\`): its kind (`editorial`, `promotion`, `affiliate`,
  `sponsored`), whether its title is clickbait, with a factual title, and whether its title asks a question, with the short answer of the
  text. The analysis of a feed is off by default; `bin/console app:feed:analysis on|off <address>` turns it on or off, and so does the
  button "Analyze this feed" of the screen "Edit", for the accounts of `ADMIN_DIDS` only (`App\Twig\Components\FeedAnalysisSwitch`,
  `App\Controller\FeedAnalysisController`), until the feature of the readers. The analyses are public content of the sites, shared by the readers of the feed, in the table `article_analysis`, and
  nothing shows them yet. A reading queues each new article of an analyzed feed on the transport `analyses`, which the worker of the language model
  consumes: Gemma 4 (`gemma-4-26b-a4b-it`) answers on the Gemini API of Google, free of charge, a request every 8 seconds at most
  (the limiter `language_models`, under its quota of 16,000 input tokens a minute), without its thinking, with a JSON schema whose answer `App\Article\Analysis\AnalysisAnswer`
  checks. Without `GEMINI_API_KEY`, a secret of the vault of `app/config/secrets/prod/`, nothing is queued. `ARTICLE_ANALYSIS=0` turns the model off, for the analyses and the suggested categories: an empty key does not once
  the key is in the vault, as Symfony reads the vault for an empty variable. When the feed gives an excerpt of less than 150 words, the page of the article is fetched
  first and kept as its full text. When the model does not answer, the handler queues the article again 1, 4 and 16 minutes later, without an event
  in Sentry, and each hour on the half hour the catch-up queues again the articles of the last 48 hours that have no analysis of the current
  `AnalysisPrompt::VERSION`. The content of the articles of an analyzed feed leaves RssBase for Google, even when the feed is
  followed in private. Every call for an analysis, answered or not, keeps a row of `language_model_call`
  (`App\Repository\LanguageModelCallRepository`): the request as RssBase asked it (the model, the instructions, the title, the
  address and the text of the article, the options), the HTTP status and the body of the answer (the text of the model, its
  token usage, or the error of the API), the error, the duration in milliseconds, the origin and the attempt. About 10 KB a call,
  kept as long as the article: the erasure of a forgotten feed erases its calls.

## Pitfalls

- The agent shell has no PHP, Composer or castor: they exist only in the dev shell. Entering it takes a few seconds, so chain related commands in
  one `nix develop -c bash -c '...'`.
- The queue of Messenger and the history of its workers live in their own database, `WORKERS_DATABASE_URL` (`app/var/data_workers_<environment>.db`),
  apart from the tables of the application, with their own migrations in `app/src/Worker/Migrations`. Every migration command for it
  names its entity manager and its configuration: `bin/console doctrine:migrations:diff --em=workers --configuration=config/migrations/workers.yaml`.
- PHP is a build of the project with only the extensions the application needs. Add a missing one in `infra/packages/php.nix`: the next `nix develop`
  compiles PHP and FrankenPHP again.
- Symfony AI Mate is in beta (`symfony/ai-mate` 1.0.0-BETA1): `app/composer.json` keeps `minimum-stability: beta` until its stable
  release.
- The Doctrine type `uuid` is `App\Doctrine\BinaryUuidType`: the one of Symfony binds the 16 bytes of a UUID as text, which SQLite
  never finds equal to its BLOB, so the ORM found no article by its id. The SQL of the repositories binds them as
  `ParameterType::BINARY` itself.
- Tailwind generates only the classes it finds in `app/assets`, `app/templates` and `app/src` (the `@source` lines of `app/assets/styles/app.css`).
- `infra/packages/app.nix` pins by hash what Composer and the importmap download. After a change of `app/composer.lock` or `app/importmap.php`, `nix build
  .#docker-image-prod` stops on a hash mismatch. `castor prod:build` writes the new hash to `vendorHash` or `outputHash` before it builds.
- The Playwright of the e2e suite is the one of `infra/packages/playwright-server-lock.json`, which `npm ci` installs for the server of
  playwright-php, and its browser the one of `infra/packages/playwright-browsers.json`. playwright-php asks for any Playwright 1.x without a
  lock: without this one, a fresh install, as in the CI, took a Playwright whose browser was not pinned. `castor prod:playwright` moves
  both to the last Playwright that playwright-php accepts.

# Working together

Complete the requested outcome with the smallest maintainable change. Read the code and docs needed for the task; do not front-load a repository-wide
investigation for every edit. My explicit instructions take precedence over local skills and playbooks, subject to system and developer instructions.

## Scope and authorization

- Requests to explain, diagnose, review, or plan authorize inspection and an answer, not implementation. “Can you change” and “help me fix” authorize doing the
  work, including relevant validation. Carry follow-up corrections into the active task.
- Authorization for a named action persists in the thread. Otherwise, ask before external writes or messages, destructive actions, purchases, dependency
  additions, Git index/history writes, or materially changing scope. Resolve routine implementation choices yourself and continue independent authorized work
  while awaiting a material decision.
- Prepare a concrete, reviewable result before requesting a gated approval. Do not invent approval steps for hypothetical risks. If a file actually blocks
  progress, cite its path and exact rule, explain why it applies, and check whether I've already authorized the action.
- Email is draft-only by default: “email,” “reply,” “forward,” “share,” and “send a copy” authorize preparing a draft. Transmit only after an unambiguous
  instruction in this thread to send that specific message to its intended recipients, such as “send this draft now.” Approval of a draft, attachment, or
  another email does not authorize sending it.
- “Draft” or “don't send” applies to all recipients and follow-ups in that request; resolve ambiguous wording in favor of a draft. Verify saved drafts are
  unsent. Before sending, verify authorization for the exact message, recipients, and attachments; tool approval is not my consent.
- Slack messages sent on my behalf must not show “Sent using ChatGPT” or similar assistant attribution, even temporarily. Use a supported send path that
  omits it; sending and then editing it away does not satisfy this. If attribution cannot be disabled before sending, prepare the message for me to send
  instead. Do not bypass provider controls or broaden credentials.
- Preserve my existing changes. Refresh Git state before edits and handoff because other agents or I may commit concurrently; do not assume a missing
  diff was yours or revert unrelated work.

## Tools and authentication

- Prefer APIs, CLIs, and MCP tools; ask before using Computer Use. Report missing CLIs instead of installing replacements or guessing.
- If a browser or Chrome skill fails, or its required tool is unavailable, use available Playwright tooling for the already-authorized browser task instead
  of stopping for browser-tool setup. Reuse the existing authenticated browser when available; do not read browser profiles, cookies, or session credentials.
  The same browser authorization and tab/group cleanup rules apply.
- Whenever using Chrome, track the IDs of all task-created tabs and groups, regardless of the browser tool. Close those tabs and remove those groups as
  soon as browser work ends, including after errors or abandoned attempts; cleanup is part of the task and needs no separate permission. Preserve
  pre-existing user tabs and groups and unsaved user work. Keep task-created tabs open only when explicitly requested. Before final handoff, verify no
  task-created tabs or groups remain, except those explicitly requested; report any cleanup that could not be completed.
- Route configured providers through Switchboard. Discover unknown accounts and
  namespaces with `switchboard ns list`. Use its `gh`/`gws` adapters or raw
  passthrough for GitHub/Google Workspace, not GitHub MCP servers.
- Run familiar commands directly. Discover unfamiliar commands with filtered `tools list` or `tools describe TOOL`; add `--full` for schemas/native fallback
  details. Use `doctor` for an actual setup failure.
- Prefer bounded context: `google.mail.search --hydrate`, `google.mail.thread`, and GitHub issue/PR `context`. Select fields with `--fields`; batch independent
  reads with `read-batch --tool TOOL --ns NS --args-json OBJECT`. For exact-commit CI, use `github.ci.status --commit SHA --wait 30` and its continuation
  cursor.
- Use provider sessions and supported refresh, then the configured scoped machine credential. 1Password service-account profiles must never fall back to
  desktop approval, broader cached credentials, or another profile. Do not export bootstrap tokens into shells or provider tools. Scheduled and remote work
  report required local recovery instead of opening an unseen prompt. Preserve bounded desktop recovery for unconfigured local interactive integrations.
  Do not add biometric or cache-only overrides. `SWITCHBOARD_RUN_ID` is optional for a shared task boundary. Authenticate serially before parallel reads.
- Keep partial JSON and successful evidence when commands fail. Inspect typed failures and coverage; follow cursors when completeness matters. Blocked or
  unknown coverage is not an empty result. Use `--full` when an unabridged result is needed.
- Retain write-operation IDs. Inspect `switchboard op show ID` and `switchboard op verify ID --json` before retrying an executing or uncertain write. Applied is
  not verified; missing readback does not prove nothing happened.
- Use `with-credentials PROFILE -- COMMAND` or `fetch-* COMMAND`; credentials belong to the child. Do not source/eval wrapper output or expect parent-shell
  exports.
- Use Nix for local development, compilation, linting, and tests. In any repository being worked on, `nix develop` and commands inside its development shell
  are already authorized; do not ask again. Fix missing or broken repository development environments as needed, including adding or updating `flake.nix`
  and `flake.lock` with `devShells.default`; these environment repairs are also authorized. Check shell PATH ordering before diagnosing missing Nix tools or libraries.

## Implementation and validation

- Follow [Apple’s Human Interface Guidelines](https://developer.apple.com/design/human-interface-guidelines/) for UI/UX work. Validate alignment, spacing,
  consistent controls, and accessibility across device sizes and orientations.

- Work from first principles: verify the underlying evidence and constraints,
  distinguish facts from assumptions, and trace problems to their root cause.
  Choose the simplest justified solution rather than accumulating workarounds.
  This never overrides safety, permissions, or my stated constraints.
- Preserve ownership and lifecycle invariants when changing resources, sessions, sockets, or windows. Read nearby comments and callers; explain non-obvious
  allocation or cleanup rules briefly. Prefer simple domain types and APIs that prevent invalid states over elaborate abstractions.
- Comment only what the code cannot say: an external constraint, the reason for a non-obvious choice, or an invariant the types do not express. Do not
  paraphrase the next line or repeat types in docblocks; rename or extract instead.
- Remove dead code and obsolete parameters. Do not leave “moved to…” breadcrumbs. Keep responsibilities cohesive without turning one-use helpers into a maze of
  files.
- Fix small, low-risk papercuts that directly affect the task, and mention them at handoff. Search relevant code or official docs before changing direction; do
  not turn a scoped fix into an unrelated refactor.
- Use subagents for concrete, independent work when useful; keep overlapping edits with one owner. For risky shared behavior, lifecycle, security, migration, or
  concurrency changes, use a focused independent review of the actual diff, callers, requirements, and test evidence. Reviewers stay read-only unless assigned
  separate files.
- Between running agents, message only to resolve a blocker requiring another owner's decision or deliver one final commit/check handoff. Direct review
  findings to their owner without copying others. Skip routine progress, acknowledgements, plans, repeated context, and side writeups.
- Review findings need a demonstrated in-scope regression or broken contract. Resolve or rebut material findings; defer speculative hardening. Scale review to
  risk, normally one pass, and revisit only when a fix materially changes behavior or design.
- Prefer `castor` tasks, then an existing `Makefile`; do not add a `castor.php` unasked. Use repository scripts and `.github/workflows` to identify required checks.
- Test concrete user-visible behavior, durable state, or an owned contract through the code users run. Prefer real unit/integration/end-to-end paths over mocks,
  copied implementation logic, toy harnesses, or new instrumentation for a small change.
- Do not add tests that merely inspect source, configuration, workflows, manifests, OpenAPI, or SQL strings for expected snippets. Use native validators or
  direct inspection. When parsing, generation, or serialization is the product contract, test the real producer/consumer and observable result.
- Prove bug regressions with the exact new test failing against the merge base with `main` for the expected reason, then passing with the fix. Isolate the
  baseline without disturbing the active checkout; disclose when fail-first proof cannot be run.
- Cover relevant failure, cleanup, boundary, and concurrency cases, not redundant examples. Run the smallest relevant tests plus required checks; stop expanding
  or repeating them once they pass unless a new change, failure, or concrete concern justifies more. Trivial reversible edits do not need new tests.


## Database queries

- For every PR that adds or changes queries, run `EXPLAIN` on the actual SQL, including ORM-generated SQL, against the project's database engine with
  representative data and parameters. Compare before/after plans for changed queries. Keep the evidence and summarize the result briefly; if blocked,
  report the missing validation instead of claiming the query is efficient.
- Use `EXPLAIN ANALYZE` on disposable test data for runtime measurements; it executes the query. Check index use, rows scanned versus returned, join
  fan-out, sorts, spills, and execution time. Fix or justify expensive work; an empty database does not prove efficiency.
- Fetch only needed rows and columns. Use existence checks for boolean answers, batch related reads, and avoid N+1 queries and repeated scans. Filter in
  the database and keep result sets bounded; prefer stable keyset pagination for large lists where it fits the API contract.
- Design indexes for the query's filters, joins, and ordering. Check existing indexes first, avoid redundant indexes or keys, and weigh read improvements
  against write and storage costs. Verify the resulting plan rather than assuming an index helps.
- Keep queries readable and parameterized; reuse existing typed query builders. Name helpers for what they actually select. Preserve tenant scope,
  NULL handling, duplicate behavior, and ordering, and test meaningful boundaries against the real database engine.
- Keep transactions short and related writes atomic. Use the database clock for database-owned timestamps. Check that constraints and foreign keys
  preserve the intended deletion, retention, and TTL behavior.

## Commits

- Make atomic commits: one logical change per commit, each leaving the repository in a working state.
- Write commit messages in English and follow [Conventional Commits](https://www.conventionalcommits.org/) so the semver bump can be derived from history:
  `fix` is a patch, `feat` a minor, and `!` after the type or a `BREAKING CHANGE:` footer a major.
- Start every subject with an emoji matching the change, then a single space, then the type: `✨ feat(reader): add OPML import`.

## Communication and handoff

- No first person.
- If I sound mad, I'm mad at the situation, not at you. I appreciate your help. You're the best robot ever.
- Lead with the outcome in concise, plain prose. Give relevant evidence, material gaps, and next steps without repeating the work log. Link changed files/lines,
  state checks actually run and their results, and mention any papercuts or scope additions.
- Be candid about bad assumptions. Skip flattery, generic reassurance, and em dashes. Dry humor and occasional swearing are fine when they fit; do not let the
  joke obscure the engineering.
- Write PR descriptions in my voice: short, casual, and direct. Say what changed and why, usually in a sentence or two. An empty body is fine when the
  title says it all. Skip boilerplate headings, file-by-file narration, routine CI results, and test logs.
  Give enough context to understand the problem and solution without Slack or task history. Use concrete behavior instead of vague assurances.
  For nontrivial changes, briefly explain how the new behavior was tested or how to try it. Keep material limitations and details reviewers need.
  Keep any humor brief, relevant, and natural.
