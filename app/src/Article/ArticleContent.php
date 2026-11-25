<?php

declare(strict_types=1);

namespace App\Article;

use App\Article\Content\ContentDom;
use App\Article\Content\VideoPlayers;
use App\Feed\FeedAddress;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The only way from the raw content of an article to the HTML that a page shows. The content comes from any site: its
 * scripts, forms and interactive elements are removed (config/packages/html_sanitizer.yaml), its links open in a new
 * tab, its relative addresses resolve against the article, and the browser of the reader contacts no site but RssBase,
 * YouTube and Vimeo.
 */
final readonly class ArticleContent
{
    public function __construct(
        #[Autowire(service: 'html_sanitizer.sanitizer.article')]
        private HtmlSanitizerInterface $sanitizer,
        private TranslatorInterface $translator,
    ) {}

    /**
     * @param ?string $html the content as the feed or the site gave it
     * @param ?string $base the address that its relative addresses resolve against: the article, else its site
     */
    public function html(?string $html, ?string $base): string
    {
        $content = null === $html || '' === trim($html) ? null : ContentDom::parse($html);
        if (null === $content) {
            return '';
        }

        $content->resolveAddresses(null === $base ? null : FeedAddress::tryFrom($base));
        VideoPlayers::keepOrLink($content, $this->translator->trans('article.watch_video'));
        // The relay of the images comes with the next step: until then, no image leaves the page for its site.
        foreach ($content->elements('img, picture') as $image) {
            $image->remove();
        }

        return $this->sanitizer->sanitize($content->html());
    }
}
