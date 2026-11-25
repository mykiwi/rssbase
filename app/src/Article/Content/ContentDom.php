<?php

declare(strict_types=1);

namespace App\Article\Content;

use App\Article\ImageAddress;
use App\Feed\FeedAddress;
use App\Feed\WebAddress;

/**
 * The raw content of an article, parsed as a browser would, before the sanitizer of ArticleContent reads it.
 */
final readonly class ContentDom
{
    private function __construct(
        private \Dom\HTMLDocument $document,
        private \Dom\HTMLElement $body,
    ) {}

    public static function parse(string $html): ?self
    {
        $document = \Dom\HTMLDocument::createFromString("<!doctype html><body>{$html}", \LIBXML_NOERROR);
        $body = $document->body;

        return $body instanceof \Dom\HTMLElement ? new self($document, $body) : null;
    }

    /**
     * @return list<\Dom\Element>
     */
    public function elements(string $selector): array
    {
        return array_values(array_filter(
            iterator_to_array($this->document->querySelectorAll($selector)),
            static fn(\Dom\Node $node): bool => $node instanceof \Dom\Element,
        ));
    }

    public function create(string $tag): \Dom\Element
    {
        return $this->document->createElement($tag);
    }

    /**
     * Resolves the relative addresses against the article, as its site would, and removes the ones that do not lead
     * to http or https, such as "javascript:". The alternative sources of an image are removed: the relay serves one.
     */
    public function resolveAddresses(?FeedAddress $base): void
    {
        foreach ($this->elements('[href], [src]') as $element) {
            foreach (['href', 'src'] as $attribute) {
                $value = $element->getAttribute($attribute);
                if (null === $value || str_starts_with(strtolower(trim($value)), 'mailto:')) {
                    continue;
                }

                $resolved = null === $base ? self::absolute($value) : WebAddress::resolve($value, $base);
                null === $resolved
                    ? $element->removeAttribute($attribute)
                    : $element->setAttribute($attribute, $resolved);
            }
        }

        foreach ($this->elements('[srcset]') as $element) {
            $element->removeAttribute('srcset');
        }
    }

    /**
     * The images point to the relay of RssBase, which signs their addresses. An image whose address does not resolve
     * is removed, and the alternative sources of a picture with it: the relay serves the one of its img.
     */
    public function relayImages(ImageAddress $images): void
    {
        foreach ($this->elements('picture source') as $source) {
            $source->remove();
        }

        foreach ($this->elements('img') as $image) {
            $source = $image->getAttribute('src');
            null === $source ? $image->remove() : $image->setAttribute('src', $images->image($source));
        }
    }

    public function html(): string
    {
        return $this->body->innerHTML;
    }

    private static function absolute(string $value): ?string
    {
        return 1 === preg_match('~^https?://~i', trim($value)) ? trim($value) : null;
    }
}
