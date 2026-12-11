# Generated files of the application. Each one is rebuilt only when a file it comes from is newer.
# castor asks for the named targets its tasks need, with --jobs so that independent ones build in parallel.

.DELETE_ON_ERROR:
.PHONY: install vendor importmap bundles stylesheet chromium database test-database e2e-database nix-hashes

install: vendor importmap bundles stylesheet chromium database

vendor: vendor/composer/installed.json
importmap: assets/vendor/installed.php
bundles: var/make/bundles
stylesheet: var/tailwind/app.built.css
chromium: var/make/chromium
database: var/data_dev.db var/data_workers_dev.db
test-database: var/data_test.db var/data_workers_test.db
e2e-database: var/data_e2e.db
nix-hashes: var/make/nix-hashes

# Without the auto-scripts of composer.json: importmap and bundles are targets of their own, built in
# parallel, and the cache needs no clearing because Symfony rebuilds the container when vendors change.
vendor/composer/installed.json: composer.json composer.lock
	composer install -n --prefer-dist --optimize-autoloader --no-scripts
	touch $@

assets/vendor/installed.php: importmap.php vendor/composer/installed.json
	bin/console importmap:install
	touch $@

var/make/bundles: vendor/composer/installed.json
	bin/console assets:install public
	mkdir -p $(@D)
	touch $@

# The @source lines of assets/styles/app.css limit the search for class names to these directories; the stylesheet of
# the administration, built with it, searches two templates only.
var/tailwind/app.built.css: config/packages/symfonycasts_tailwind.yaml assets/vendor/installed.php \
		$(shell find assets templates src -type f -not -path 'assets/vendor/*')
	bin/console tailwind:build
	bin/console tailwind:build assets/styles/admin.css
	touch $@

# The Node.js server of playwright-php. Its package asks for playwright ^1.62.0 without a lock, so each new install
# took the last Playwright, whose browser playwright-browsers.json did not pin yet: Playwright 1.66.0 stopped the QA of
# the CI, a fresh install, and not the one of a workstation. npm ci installs it from the lock of infra/packages/, and
# playwright-install, which finds it up to date, checks the server; without an argument, it downloads no browser.
# Composer removes the server with the package, so any change of the vendors asks it again. A lock that no longer
# fits the package.json of playwright-php stops npm ci: castor prod:playwright writes it again.
server := vendor/playwright-php/playwright/bin
var/make/playwright-server: vendor/composer/installed.json ../infra/packages/playwright-server-lock.json
	rm -f $(server)/pnpm-lock.yaml $(server)/yarn.lock
	cp ../infra/packages/playwright-server-lock.json $(server)/package-lock.json
	npm ci --prefix $(server) --omit=dev --no-audit --no-fund
	vendor/bin/playwright-install
	mkdir -p $(@D)
	touch $@

# Out of the dev shell, which a stale hash in playwright-browsers.json would stop: nix-hashes writes the new one first.
# The link is a garbage-collector root, and tests/bootstrap.php gives it to Playwright. Its date is the one of the store.
var/make/chromium: var/make/nix-hashes ../infra/packages/playwright-browsers.json ../infra/packages/playwright-browsers.nix
	nix build ..#playwright-browsers --out-link var/playwright-browsers
	touch $@

# SQLite creates the database file on the first connection, so running the migrations creates it.
# The file holds data: make must not delete it when a migration fails or is interrupted.
.PRECIOUS: var/data_dev.db
var/data_dev.db: vendor/composer/installed.json $(wildcard src/Migrations/*.php)
	bin/console doctrine:migrations:migrate -n --allow-no-migration --all-or-nothing
	touch $@

# The database of the workers: the queue of Messenger and the history of its dashboard, apart from the tables of the
# application, with migrations of their own.
.PRECIOUS: var/data_workers_dev.db var/data_workers_test.db
var/data_workers_%.db: vendor/composer/installed.json config/migrations/workers.yaml $(wildcard src/Worker/Migrations/*.php)
	bin/console doctrine:migrations:migrate -n --allow-no-migration --all-or-nothing --env=$* \
		--em=workers --configuration=config/migrations/workers.yaml
	touch $@

# The database of the test suites, migrated like the others: the tests check the schema the migrations build.
.PRECIOUS: var/data_test.db
var/data_test.db: vendor/composer/installed.json $(wildcard src/Migrations/*.php)
	bin/console doctrine:migrations:migrate -n --allow-no-migration --all-or-nothing --env=test
	touch $@

# The database of the e2e suite, apart from the one of the default suite: castor qa runs both at the same time,
# and a test of one would see the logins of the other. castor qa:e2e gives the suite the same DATABASE_URL.
.PRECIOUS: var/data_e2e.db
var/data_e2e.db: vendor/composer/installed.json $(wildcard src/Migrations/*.php)
	DATABASE_URL='sqlite:///%kernel.project_dir%/$@' bin/console doctrine:migrations:migrate -n --allow-no-migration --all-or-nothing --env=test
	touch $@

# The download hashes of infra/packages/app.nix follow the lock files, or the production build stops. A
# stamp rather than app.nix itself: git dates a file it checks out to the checkout, not to its content.
# The installed Playwright gives the revision of the browser of the e2e suite.
var/make/nix-hashes: var/make/playwright-server importmap.php
	castor prod:hashes
	mkdir -p $(@D)
	touch $@
