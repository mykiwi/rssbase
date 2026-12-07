<?php

declare(strict_types=1);

namespace App\Tests\Unit\Feed;

use App\Feed\Statistics\ArticleSections;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ArticleSectionsTest extends TestCase
{
    /**
     * @param list<string> $paths
     */
    #[TestWith(['https://www.ouest-france.fr/sport/tennis-de-table/titre-123', ['/sport/', '/sport/tennis-de-table/']])]
    #[TestWith(['https://www.lemonde.fr/sport/article/2026/12/07/titre_6543.html', ['/sport/', '/sport/article/']])]
    #[TestWith([
        'https://www.lequipe.fr/Tennis-de-table/Actualites/titre/123456',
        ['/Tennis-de-table/', '/Tennis-de-table/Actualites/', '/Tennis-de-table/Actualites/titre/'],
    ])]
    #[TestWith(['https://unblog.fr/2026/12/titre', []])]
    #[TestWith(['https://blog.test/news/2026-12-07/titre', ['/news/']])]
    #[TestWith(['https://blog.test/archives/2026_12/titre', ['/archives/']])]
    #[TestWith(['https://blog.test/news/07.12.2026/titre', ['/news/']])]
    #[TestWith(['https://blog.test/sport/6-nations/titre', ['/sport/', '/sport/6-nations/']])]
    #[TestWith(['https://blog.test/titre', []])]
    #[TestWith(['https://blog.test/', []])]
    #[TestWith(['https://blog.test', []])]
    #[TestWith(['https://blog.test/sport/titre/', ['/sport/']])]
    #[TestWith(['https://blog.test/sport/titre?id=3#comments', ['/sport/']])]
    #[TestWith(['https://blog.test/?p=3', []])]
    #[TestWith(['https://blog.test/sport//titre', ['/sport/']])]
    public function testTheSectionsAreTheBeginningsOfThePathBeforeTheArticleAndItsFirstNumber(
        string $address,
        array $paths,
    ): void {
        static::assertSame($paths, ArticleSections::of($address)->paths);
    }

    /**
     * @param list<string> $paths
     */
    #[TestWith(['https://blog.test/caf%C3%A9/titre', ['/café/']])]
    #[TestWith(['https://blog.test/café/titre', ['/café/']])]
    #[TestWith(['https://blog.test/Caf%c3%a9/titre', ['/Café/']])]
    #[TestWith(['https://blog.test/%FF/titre', ['/%FF/']])]
    #[TestWith(['https://blog.test/a%2Fb/titre', ['/a%2Fb/']])]
    #[TestWith(['https://blog.test/a%0Ab/titre', ['/a%0Ab/']])]
    #[TestWith(['https://blog.test/%31%32/titre', []])]
    public function testASectionReadsDecodedWhenItsCharactersAreValid(string $address, array $paths): void
    {
        static::assertSame($paths, ArticleSections::of($address)->paths);
    }

    #[TestWith(['https://www.ouest-france.fr/sport/titre', 'ouest-france.fr'])]
    #[TestWith(['http://news.blog.test:8080/sport/titre', 'news.blog.test'])]
    #[TestWith(['https://www.xn--bcher-kva.test/romane/titre', 'bücher.test'])]
    #[TestWith(['mailto:ada@blog.test', ''])]
    #[TestWith(['/sport/titre', ''])]
    #[TestWith([null, ''])]
    public function testTheSiteIsTheHostWithoutWww(?string $address, string $site): void
    {
        static::assertSame($site, ArticleSections::of($address)->site);
    }

    public function testAnArticleWithoutAWebAddressHasNoSection(): void
    {
        static::assertSame([], ArticleSections::of('mailto:ada@blog.test')->paths);
        static::assertSame([], ArticleSections::of(null)->paths);
    }
}
