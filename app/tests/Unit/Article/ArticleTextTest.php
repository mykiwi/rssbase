<?php

declare(strict_types=1);

namespace App\Tests\Unit\Article;

use App\Article\ArticleText;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ArticleTextTest extends TestCase
{
    public function testTheTitleOfAnArticleWithoutOneIsItsFirstWordsCutBetweenTwoWords(): void
    {
        $title = ArticleText::titleOf(
            '<p>Just shipped a new version of the reader, with lists of articles, relayed images and full articles.</p>',
        );

        static::assertSame('Just shipped a new version of the reader, with lists of articles, relayed images…', $title);
        static::assertLessThanOrEqual(ArticleText::TITLE_LENGTH + 1, mb_strlen($title));
    }

    public function testAShortTextIsTheWholeTitle(): void
    {
        static::assertSame('A note', ArticleText::titleOf("<p>A <b>note</b></p>\n<script>tracking()</script>"));
    }

    #[TestWith([265, 1])]
    #[TestWith([266, 2])]
    #[TestWith([1, 1])]
    public function testTheReadingTimeCounts265WordsAMinute(int $words, int $minutes): void
    {
        static::assertSame($minutes, ArticleText::readingMinutes('<p>' . str_repeat('word ', max(0, $words)) . '</p>'));
    }

    #[TestWith([null])]
    #[TestWith(['<img src="a.png">'])]
    #[TestWith(['  '])]
    public function testAContentWithoutTextHasNoTitleNorReadingTime(?string $html): void
    {
        static::assertNull(ArticleText::titleOf($html));
        static::assertNull(ArticleText::readingMinutes($html));
    }
}
