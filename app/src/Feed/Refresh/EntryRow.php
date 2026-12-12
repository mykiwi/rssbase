<?php

declare(strict_types=1);

namespace App\Feed\Refresh;

use App\Article\ArticleAddress;
use App\Article\ArticleTarget;
use App\Article\ArticleText;
use App\Article\LinkedSite;
use App\Feed\FeedEntry;
use Symfony\Component\Uid\Uuid;

/**
 * The row of an article, as an entry of its feed gives it at a reading.
 */
final readonly class EntryRow
{
    public string $title;

    /**
     * Null when the feed gives no date, or a date in the future: the database then dates the article from the time
     * it first sees it.
     */
    public ?\DateTimeImmutable $publishedAt;

    public ?int $readingMinutes;

    /**
     * The XXH128 digest of the content, 16 bytes, or null without content.
     */
    public ?string $bodyHash;

    /**
     * The article that the entry relays (ArticleTarget).
     */
    public ?string $target;

    /**
     * The keys of the address and of the target (ArticleAddress), and whether the address leads to another site than
     * the one of the feed.
     */
    public string $addressKey;

    public ?string $targetKey;

    public bool $leavesSite;

    /**
     * The keys of the address and of the target before this reading, when they or the site changed: the copies of the
     * article change (App\Repository\ArticleCopies::rekeyEntries()). Null for a new or an unchanged entry.
     *
     * @var ?array{string, ?string}
     */
    public ?array $formerKeys;

    /**
     * @param string                                                          $feedSite the site of the feed, else its
     *                                                                                  address
     * @param ?array{id: Uuid, url: ?string, bodyHash: ?string, target: ?string, addressKey: ?string, targetKey: ?string, leavesSite: bool} $known    the row as it was: an entry
     *                                                                                  whose address and content stay
     *                                                                                  keeps its target
     */
    public function __construct(
        public Uuid $id,
        public FeedEntry $entry,
        \DateTimeImmutable $now,
        string $feedSite,
        ?array $known = null,
    ) {
        $this->title = $entry->title ?? ArticleText::titleOf($entry->content) ?? $entry->url ?? '';
        $this->publishedAt = null !== $entry->publishedAt && $entry->publishedAt <= $now ? $entry->publishedAt : null;
        $this->readingMinutes = ArticleText::readingMinutes($entry->content);
        $this->bodyHash = null === $entry->content ? null : hash('xxh128', $entry->content, binary: true);
        $this->target =
            null !== $known && $known['url'] === $entry->url && $known['bodyHash'] === $this->bodyHash
                ? $known['target']
                : ArticleTarget::of($entry->url, $entry->content, $feedSite);
        $this->addressKey = ArticleAddress::ofEntry($entry->url, $id);
        $this->targetKey = ArticleAddress::keyOf($this->target);
        $this->leavesSite = null !== LinkedSite::of($entry->url, $feedSite);
        $this->formerKeys =
            null !== $known
            && null !== $known['addressKey']
            && (
                $known['addressKey'] !== $this->addressKey
                || $known['targetKey'] !== $this->targetKey
                || $known['leavesSite'] !== $this->leavesSite
            )
                ? [$known['addressKey'], $known['targetKey']]
                : null;
    }
}
