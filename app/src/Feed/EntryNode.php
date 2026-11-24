<?php

declare(strict_types=1);

namespace App\Feed;

/**
 * An item of RSS or an entry of Atom, read through the XPath of its document.
 */
final readonly class EntryNode
{
    private const int MAX_AUTHOR_GRAPHEMES = 255;

    public function __construct(
        private \Dom\XPath $xpath,
        private \Dom\Node $node,
        public FeedAddress $base,
    ) {}

    /**
     * @param string $expression relative to the entry, or absolute
     */
    public function text(string $expression): string
    {
        $value = $this->xpath->evaluate("string({$expression})", $this->node);

        return \is_string($value) ? trim($value) : '';
    }

    public function element(string $expression): ?\Dom\Element
    {
        $node = $this->xpath->query($expression, $this->node)->item(0);

        return $node instanceof \Dom\Element ? $node : null;
    }

    public function link(string $expression): ?string
    {
        return WebAddress::resolve($this->text($expression), $this->base);
    }

    /**
     * The first of these texts that is not empty, on one line.
     *
     * @param list<string> $expressions
     */
    public function author(array $expressions): ?string
    {
        foreach ($expressions as $expression) {
            $line = FeedTitle::of($this->text($expression));
            if (null !== $line) {
                return (string) grapheme_substr($line, offset: 0, length: self::MAX_AUTHOR_GRAPHEMES);
            }
        }

        return null;
    }

    /**
     * The identity stays the same when the site publishes the entry again or modifies it.
     *
     * @param string $id the guid of RSS or the id of Atom, empty when the entry has none
     *
     * @return ?string a SHA-256 digest, or null when nothing identifies the entry
     */
    public static function identity(string $id, ?string $url, ?string $title, ?string $content): ?string
    {
        $identity = match (true) {
            '' !== $id => "id:{$id}",
            null !== $url => "link:{$url}",
            null !== $title || null !== $content => "text:{$title}\n{$content}",
            default => null,
        };

        return null === $identity ? null : hash('sha256', $identity, binary: true);
    }

    /**
     * @param string $html the content as the site publishes it
     */
    public static function content(string $html): ?string
    {
        return '' === trim($html) ? null : mb_strcut($html, start: 0, length: FeedDocument::MAX_CONTENT_BYTES);
    }
}
