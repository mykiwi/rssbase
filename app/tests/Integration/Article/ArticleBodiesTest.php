<?php

declare(strict_types=1);

namespace App\Tests\Integration\Article;

use App\Article\ArticleBodies;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Uid\Uuid;

final class ArticleBodiesTest extends TestCase
{
    private const string FEED = 'abcdefghijklmnopqrstuvwxyz234567abcdefghijklmnopqrst';

    private string $directory;

    private ArticleBodies $bodies;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/rssbase-bodies-' . bin2hex(random_bytes(6));
        $this->bodies = new ArticleBodies($this->directory);
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->directory);
    }

    public function testTheFirstWriteCreatesTheFileOfTheFeedAtTheCurrentVersion(): void
    {
        $article = Uuid::v7();

        $this->bodies->writeContents(self::FEED, [[$article, '<p>Hello</p>']]);

        $file = "{$this->directory}/" . self::FEED . '.db';
        static::assertFileExists($file);
        $version = new \Pdo\Sqlite("sqlite:{$file}")->query('PRAGMA user_version');
        static::assertNotFalse($version);
        static::assertSame(1, $version->fetchColumn());
        static::assertSame('<p>Hello</p>', $this->bodies->read(self::FEED, $article)->content);
    }

    public function testANewContentReplacesTheOldOneAndKeepsTheFullContent(): void
    {
        $article = Uuid::v7();
        $this->bodies->writeContents(self::FEED, [[$article, 'A summary']]);
        $this->bodies->writeFullContent(self::FEED, $article, fullContent: '<p>The whole article</p>');

        $this->bodies->writeContents(self::FEED, [[$article, 'A corrected summary']]);

        $body = $this->bodies->read(self::FEED, $article);
        static::assertSame('A corrected summary', $body->content);
        static::assertSame('<p>The whole article</p>', $body->fullContent);
    }

    public function testAnArticleOfAFeedWithoutFileHasAnEmptyBody(): void
    {
        $body = $this->bodies->read(self::FEED, Uuid::v7());

        static::assertNull($body->content);
        static::assertNull($body->fullContent);
        static::assertDirectoryDoesNotExist($this->directory);
    }

    public function testAnArticleWithoutContentHasAnEmptyBody(): void
    {
        $this->bodies->writeContents(self::FEED, [[Uuid::v7(), 'Another article']]);

        static::assertNull($this->bodies->read(self::FEED, Uuid::v7())->content);
    }

    public function testAKeyThatIsNoKeyOfAFeedNamesNoFile(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->bodies->read('../../etc/passwd', Uuid::v7());
    }
}
