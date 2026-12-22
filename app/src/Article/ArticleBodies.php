<?php

declare(strict_types=1);

namespace App\Article;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Uid\Uuid;

/**
 * The contents of the articles, out of the database of the application: one SQLite file per feed, named by the key
 * of the feed. Two workers write them: the worker of the feeds, and the worker of the language model the full text
 * of an article (App\Article\Analysis\AnalyzeArticleHandler). The pages read them. A file holds the version of its
 * schema (PRAGMA user_version) and is created or upgraded when it is opened for writing.
 */
final readonly class ArticleBodies
{
    /**
     * Each version of the schema, applied in order to a file below it.
     */
    private const array SCHEMA = [
        1 => 'CREATE TABLE body (article_id BLOB PRIMARY KEY NOT NULL, content TEXT, full_content TEXT) WITHOUT ROWID',
    ];

    /**
     * Milliseconds that a statement waits for the lock of a file that another process writes.
     */
    private const int BUSY_TIMEOUT = 5000;

    private const string FEED_KEY = '/^[a-z2-7]{52}$/';

    public function __construct(
        #[Autowire(env: 'resolve:ARTICLES_DIR')]
        private string $directory,
    ) {}

    /**
     * Writes the contents that a feed gives, in one transaction. The full contents that a reader asked for stay.
     *
     * @param list<array{Uuid, ?string}> $contents each article and its content
     */
    public function writeContents(string $feedKey, array $contents): void
    {
        if ([] === $contents) {
            return;
        }

        $this->write($feedKey, <<<'SQL'
            INSERT INTO body (article_id, content) VALUES (:id, :content)
            ON CONFLICT (article_id) DO UPDATE SET content = excluded.content
            SQL, $contents);
    }

    public function writeFullContent(string $feedKey, Uuid $article, string $fullContent): void
    {
        $this->write(
            $feedKey,
            <<<'SQL'
                INSERT INTO body (article_id, full_content) VALUES (:id, :content)
                ON CONFLICT (article_id) DO UPDATE SET full_content = excluded.full_content
                SQL,
            [[$article, $fullContent]],
        );
    }

    /**
     * Deletes the file of a feed, with the files that SQLite keeps beside it in WAL mode, once the feed is erased. The
     * worker of the language model may write the full text of an article of the feed meanwhile, and so create the file
     * again: it then deletes the file itself, unless a feed of the same key came back.
     */
    public function forget(string $feedKey): void
    {
        $file = $this->file($feedKey);
        array_map(unlink(...), array_filter([$file, "{$file}-wal", "{$file}-shm"], is_file(...)));
    }

    /**
     * An article whose content was never written, or whose file is missing, has an empty body: the article shows
     * without its content, with its link to the site.
     */
    public function read(string $feedKey, Uuid $article): ArticleBody
    {
        $file = $this->file($feedKey);
        if (!is_file($file)) {
            return new ArticleBody();
        }

        $database = new \Pdo\Sqlite("sqlite:{$file}", options: [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \Pdo\Sqlite::ATTR_OPEN_FLAGS => \Pdo\Sqlite::OPEN_READONLY,
        ]);
        $database->exec(\sprintf('PRAGMA busy_timeout = %d', self::BUSY_TIMEOUT));

        try {
            $statement = $database->prepare('SELECT content, full_content FROM body WHERE article_id = ?');
        } catch (\PDOException) {
            // The writer has created the file, not yet its table.
            return new ArticleBody();
        }

        // A BLOB, as written: SQLite never finds a BLOB equal to the same bytes bound as text.
        $statement->bindValue(1, $article->toBinary(), \PDO::PARAM_LOB);
        $statement->execute();
        /** @var array{content: ?string, full_content: ?string}|false $row */
        $row = $statement->fetch(\PDO::FETCH_ASSOC);

        return false === $row ? new ArticleBody() : new ArticleBody($row['content'], $row['full_content']);
    }

    /**
     * The contents that the feed gave for its articles, read through one connection, one at a time: the catch-up of
     * their targets (App\Feed\Refresh\ArticleTargets) reads them all.
     *
     * @return iterable<string, ?string> the content of each article, by its id in 16 bytes
     */
    public function contentsOf(string $feedKey): iterable
    {
        $file = $this->file($feedKey);
        if (!is_file($file)) {
            return;
        }

        $database = new \Pdo\Sqlite("sqlite:{$file}", options: [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \Pdo\Sqlite::ATTR_OPEN_FLAGS => \Pdo\Sqlite::OPEN_READONLY,
        ]);
        $database->exec(\sprintf('PRAGMA busy_timeout = %d', self::BUSY_TIMEOUT));
        /** @var iterable<array{string, ?string}> $rows ERRMODE_EXCEPTION throws instead of returning false */
        $rows = $database->query('SELECT article_id, content FROM body', \PDO::FETCH_NUM);
        foreach ($rows as [$id, $content]) {
            yield $id => $content;
        }
    }

    /**
     * @param list<array{Uuid, ?string}> $contents
     */
    private function write(string $feedKey, string $upsert, array $contents): void
    {
        $database = $this->open($feedKey);
        $database->beginTransaction();

        $statement = $database->prepare($upsert);
        foreach ($contents as [$article, $content]) {
            $statement->bindValue('id', $article->toBinary(), \PDO::PARAM_LOB);
            $statement->bindValue('content', $content);
            $statement->execute();
        }

        $database->commit();
    }

    private function open(string $feedKey): \Pdo\Sqlite
    {
        if (!is_dir($this->directory) && !mkdir($this->directory, recursive: true) && !is_dir($this->directory)) {
            throw new \RuntimeException(\sprintf('The directory "%s" cannot be created.', $this->directory));
        }

        $database = new \Pdo\Sqlite("sqlite:{$this->file($feedKey)}", options: [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
        ]);
        $database->exec(\sprintf('PRAGMA busy_timeout = %d', self::BUSY_TIMEOUT));
        // The pages read a file while the worker writes it.
        $database->exec('PRAGMA journal_mode = WAL');

        $version = $database->query('PRAGMA user_version');
        $version = false === $version ? 0 : (int) $version->fetchColumn();
        $upgrades = \array_slice(self::SCHEMA, $version, preserve_keys: true);
        if ([] !== $upgrades) {
            $database->beginTransaction();
            foreach ($upgrades as $target => $statement) {
                $database->exec($statement);
                $database->exec("PRAGMA user_version = {$target}");
            }
            $database->commit();
        }

        return $database;
    }

    private function file(string $feedKey): string
    {
        if (1 !== preg_match(self::FEED_KEY, $feedKey)) {
            throw new \InvalidArgumentException(\sprintf('"%s" is not the key of a feed.', $feedKey));
        }

        return "{$this->directory}/{$feedKey}.db";
    }
}
