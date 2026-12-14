<?php

namespace bench;

use Castor\Attribute\AsTask;

use function Castor\context;
use function Castor\fs;
use function Castor\io;
use function Castor\run;

/**
 * The database of the measures, app/var/data_bench.db, built again from scratch: the migrations of the tree, then
 * app:bench:database. The plans of SQLite depend on the volume and the shape of the rows, which no test database has.
 */
#[AsTask(description: 'Builds app/var/data_bench.db, a database at the scale of production to measure the queries')]
function database(): void
{
    \make('vendor');

    $database = context()['app_dir'] . '/var/data_bench.db';
    fs()->remove(glob("{$database}*") ?: []);
    $context = context()->withEnvironment(['DATABASE_URL' => 'sqlite:///%kernel.project_dir%/var/data_bench.db']);
    run(['bin/console', 'doctrine:migrations:migrate', '-n', '--all-or-nothing', '--quiet'], context: $context);

    $start = hrtime(true);
    run(['bin/console', 'app:bench:database'], context: $context);
    io()->note(sprintf('%s, built in %.0f s.', $database, (hrtime(true) - $start) / 1e9));
}
