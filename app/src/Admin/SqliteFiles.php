<?php

declare(strict_types=1);

namespace App\Admin;

use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The SQLite files of RssBase, for /admin: the database of the application, the one of the workers, and the contents
 * of the articles, one file per feed (App\Article\ArticleBodies).
 */
final readonly class SqliteFiles
{
    public function __construct(
        private Connection $application,
        #[Autowire(service: 'doctrine.dbal.workers_connection')]
        private Connection $workers,
        #[Autowire(env: 'resolve:ARTICLES_DIR')]
        private string $articles,
    ) {}

    /**
     * @return array{application: SqliteDatabase, workers: SqliteDatabase}
     */
    public function databases(): array
    {
        return ['application' => self::database($this->application), 'workers' => self::database($this->workers)];
    }

    /**
     * Counts the files of the contents and adds up their sizes, the logs that SQLite keeps beside them included, and
     * keeps the feeds whose files take the most room. A walk of the directory: 80 to 240 ms for 50,000 feeds, whether
     * the system holds their sizes in memory or not.
     *
     * @return array{directory: string, files: int, size: Bytes, largest: array<string, Bytes>} largest: by key of feed,
     *                                                                                      the largest first
     */
    public function articleContents(int $largest): array
    {
        $files = 0;
        $byFeed = [];
        if (is_dir($this->articles)) {
            foreach (new \FilesystemIterator($this->articles) as $file) {
                \assert(
                    $file instanceof \SplFileInfo,
                    description: 'FilesystemIterator gives an SplFileInfo by default.',
                );
                // <key>.db, and the <key>.db-wal and <key>.db-shm of SQLite beside it.
                $name = $file->getFilename();
                $dot = strpos($name, needle: '.');
                $key = false === $dot ? $name : substr($name, offset: 0, length: $dot);
                $byFeed[$key] = ($byFeed[$key] ?? 0) + (int) $file->getSize();
                $files += str_ends_with($name, '.db') ? 1 : 0;
            }
        }

        $bytes = array_sum($byFeed);
        arsort($byFeed);

        return [
            'directory' => basename($this->articles),
            'files' => $files,
            'size' => Bytes::of($bytes),
            'largest' => array_map(
                Bytes::of(...),
                \array_slice($byFeed, offset: 0, length: $largest, preserve_keys: true),
            ),
        ];
    }

    /**
     * SQLite gives the file of the connection, whatever its URL, and reads the free pages from the header of the file.
     */
    private static function database(Connection $connection): SqliteDatabase
    {
        /** @var array{file: string, page_size: int, free_pages: int}|false $main */
        $main = $connection->fetchAssociative(<<<'SQL'
            SELECT file, (SELECT page_size FROM pragma_page_size) AS page_size,
                (SELECT freelist_count FROM pragma_freelist_count) AS free_pages
            FROM pragma_database_list WHERE name = 'main'
            SQL);
        if (false === $main) {
            throw new \LogicException('The connection has no main database.');
        }

        clearstatcache();
        $bytes = 0;
        foreach ([$main['file'], "{$main['file']}-wal"] as $file) {
            $bytes += is_file($file) ? (int) filesize($file) : 0;
        }

        return new SqliteDatabase(
            basename($main['file']),
            Bytes::of($bytes),
            Bytes::of($main['free_pages'] * $main['page_size']),
        );
    }
}
