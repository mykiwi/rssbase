<?php

declare(strict_types=1);

namespace App\Entity;

use App\Feed\FailureCause;
use App\Feed\Feed as ReadFeed;
use App\Feed\FeedAddress;
use App\Feed\FeedFailure;
use App\Feed\ReadingFailure;
use App\Feed\Validators;
use App\Repository\FeedRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A feed that RssBase reads, once for all of its readers, and the state of its readings. Its articles are public
 * content of the site, shared by its readers: no data of a user lives here.
 */
// The columns of the table, which its repository reads and writes in SQL, and the transitions of the state of a
// reading.
// @mago-expect lint:too-many-properties
// @mago-expect lint:too-many-methods
#[ORM\Entity(repositoryClass: FeedRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_feed_record_key', columns: ['record_key'])]
#[ORM\Index(name: 'idx_feed_next_fetch_at', columns: ['next_fetch_at'])]
class Feed
{
    /**
     * Seconds between two readings of a feed that answers.
     */
    public const int INTERVAL = 3600;

    /**
     * Seconds at most between two readings of a feed that fails: the interval doubles at each failure up to it.
     */
    public const int MAX_SPACING = 86_400;

    /**
     * Seconds during which a feed just read is not read again for a reader who asks for it.
     */
    public const int RECENT = 300;

    /**
     * Seconds after which a reading that a reader asked for and that did not end may be asked for again.
     */
    public const int REQUEST_TIMEOUT = 120;

    /**
     * Seconds between two searches of the icon of the site.
     */
    public const int ICON_INTERVAL = 604_800;

    /**
     * Seconds of failed readings after which RssBase searches the site for a new address of the feed.
     */
    public const int ADDRESS_SEARCH_AFTER = 259_200;

    /**
     * Seconds between two searches of a new address, while the readings fail.
     */
    public const int ADDRESS_SEARCH_INTERVAL = 604_800;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'feed_id')]
    private ?int $id = null;

    /**
     * The key of App\Feed\FeedAddress::recordKey(), which the subscriptions name, and the address of the page of the
     * feed.
     */
    #[ORM\Column(length: 52)]
    private string $recordKey;

    /**
     * The address to read: the one of the subscriptions, then the one at the end of a permanent redirection.
     */
    #[ORM\Column(length: 2048)]
    private string $url;

    /**
     * The title that the feed announced at its last reading, for an account whose subscription has none.
     */
    #[ORM\Column(length: 512, nullable: true)]
    private ?string $title = null;

    #[ORM\Column(length: 2048, nullable: true)]
    private ?string $siteUrl = null;

    #[ORM\Column(length: 2048, nullable: true)]
    private ?string $iconUrl = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $iconCheckedAt = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $etag = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $lastModified = null;

    /**
     * The last attempt, failed or not.
     */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastFetchedAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastSucceededAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $nextFetchAt;

    /**
     * When a reader asked for a reading that has not ended: the feed is not queued again meanwhile, and the pages of
     * its readers listen for the end. Written in SQL only (AccountFeedRepository::takeUnreadSince,
     * FeedRepository::endReading): the entity that a reading loads may hold an older value.
     */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $requestedAt = null;

    /**
     * Null while the feed answers.
     */
    #[ORM\Column(length: 16, nullable: true, enumType: FeedFailure::class)]
    private ?FeedFailure $failure = null;

    /**
     * Why the last reading failed, for the administrators (ReadingFailure::storedCause): null while the feed answers, and
     * for a failure from before RssBase kept it.
     */
    #[ORM\Column(length: 16, nullable: true)]
    private ?string $failureCause = null;

    /**
     * The failed readings in a row, which space the next ones.
     */
    #[ORM\Column(type: Types::SMALLINT, options: ['default' => 0])]
    private int $failures = 0;

    /**
     * The first failed reading since the last one that succeeded, or since the first reading: null while the feed
     * answers.
     */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $failingSince = null;

    /**
     * The address of a feed of the site that the last search found for this one (App\Feed\NewAddress\), the same for
     * all its readers: null when the search found nothing, and while the feed answers.
     */
    #[ORM\Column(length: 2048, nullable: true)]
    private ?string $suggestedUrl = null;

    /**
     * When RssBase last searched a new address for the feed: null while the feed answers.
     */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $addressSearchedAt = null;

    /**
     * Whether an account followed it in private: once nobody follows it, it is erased with its articles. Written in SQL
     * only (AccountFeedRepository::follow), and never unset.
     */
    #[ORM\Column(options: ['default' => false])]
    private bool $wasPrivate = false;

    /**
     * The number of entries of the last reading that had a document: a new subscriber finds that many of the most recent
     * articles unread, as the feed still publishes them. Null until a reading succeeds. Written in SQL only, with the
     * articles of the reading (ArticleRepository::record).
     */
    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    private ?int $entryCount = null;

    /**
     * Whether a language model analyzes the new articles of the feed (App\Article\Analysis\). Off by default. Written in
     * SQL only (ArticleAnalysisRepository::turnAnalysis).
     */
    #[ORM\Column(options: ['default' => false])]
    private bool $analysisEnabled = false;

    /**
     * The version of App\Article\ArticleTarget that computed the targets of the articles of the feed: behind it, the
     * next reading computes them all again (App\Feed\Refresh\ArticleTargets). Back to 0 when the site of the feed
     * changes, as a target is a link to another site than that one.
     */
    #[ORM\Column(type: Types::SMALLINT, options: ['default' => 0])]
    private int $targetsVersion = 0;

    public function __construct(string $recordKey, string $url, \DateTimeImmutable $nextFetchAt)
    {
        $this->recordKey = $recordKey;
        $this->url = $url;
        $this->nextFetchAt = $nextFetchAt;
    }

    public function address(): ?FeedAddress
    {
        return FeedAddress::tryFrom($this->url);
    }

    public function validators(): Validators
    {
        return new Validators($this->etag, $this->lastModified);
    }

    public function getEntryCount(): ?int
    {
        return $this->entryCount;
    }

    public function wasPrivate(): bool
    {
        return $this->wasPrivate;
    }

    public function isAnalysisEnabled(): bool
    {
        return $this->analysisEnabled;
    }

    public function hasTargetsOf(int $version): bool
    {
        return $this->targetsVersion === $version;
    }

    public function foundTargets(int $version): void
    {
        $this->targetsVersion = $version;
    }

    public function wasReadRecently(\DateTimeImmutable $now): bool
    {
        return (
            null !== $this->lastFetchedAt
            && $this->lastFetchedAt->getTimestamp() > ($now->getTimestamp() - self::RECENT)
        );
    }

    /**
     * @param FeedAddress $kept the address at the end of the permanent redirections
     * @param ?ReadFeed   $read null when the feed did not change since its last reading
     */
    public function succeeded(FeedAddress $kept, ?ReadFeed $read, Validators $validators, \DateTimeImmutable $now): void
    {
        $site = $this->siteUrl ?? $this->url;
        $this->url = $kept->value;
        $this->title = $read->title ?? $this->title;
        $this->siteUrl = $read->siteUrl ?? $this->siteUrl;
        if (($this->siteUrl ?? $this->url) !== $site) {
            $this->targetsVersion = 0;
        }

        $this->etag = $validators->etag;
        $this->lastModified = $validators->lastModified;
        $this->lastFetchedAt = $now;
        $this->lastSucceededAt = $now;
        $this->failure = null;
        $this->failureCause = null;
        $this->failures = 0;
        $this->failingSince = null;
        $this->suggestedUrl = null;
        $this->addressSearchedAt = null;
        $this->nextFetchAt = $now->modify(\sprintf('+%d seconds', self::INTERVAL));
    }

    public function needsIcon(\DateTimeImmutable $now): bool
    {
        return (
            null === $this->iconCheckedAt
            || $this->iconCheckedAt->getTimestamp() <= ($now->getTimestamp() - self::ICON_INTERVAL)
        );
    }

    public function iconFound(?string $iconUrl, \DateTimeImmutable $now): void
    {
        $this->iconUrl = $iconUrl;
        $this->iconCheckedAt = $now;
    }

    public function failed(ReadingFailure $failure, \DateTimeImmutable $now): void
    {
        $spacing = min(self::INTERVAL * (2 ** min($this->failures, 16)), self::MAX_SPACING);
        $this->lastFetchedAt = $now;
        $this->failure = $failure->failure;
        $this->failureCause = $failure->storedCause();
        ++$this->failures;
        $this->failingSince ??= $now;
        $this->nextFetchAt = $now->modify(\sprintf('+%d seconds', $spacing));
    }

    /**
     * Whether the readings have failed for long enough, and the last search is old enough, to search the site for a new
     * address. An address that the client refused as private is never searched around: RssBase reaches no private
     * network.
     */
    public function needsAddressSearch(\DateTimeImmutable $now): bool
    {
        return (
            null !== $this->failingSince
            && FailureCause::Blocked->value !== $this->failureCause
            && $this->failingSince->getTimestamp() <= ($now->getTimestamp() - self::ADDRESS_SEARCH_AFTER)
            && (
                null === $this->addressSearchedAt
                || $this->addressSearchedAt->getTimestamp() <= ($now->getTimestamp() - self::ADDRESS_SEARCH_INTERVAL)
            )
        );
    }

    /**
     * Whether the address names this feed: the one that it reads, or the one of its subscriptions, which a permanent
     * redirection left behind.
     */
    public function isAt(FeedAddress $address): bool
    {
        return \in_array($address->recordKey(), [$this->recordKey, $this->address()?->recordKey()], strict: true);
    }

    /**
     * @param ?FeedAddress $found null when the search found no other feed
     */
    public function addressSearched(?FeedAddress $found, \DateTimeImmutable $now): void
    {
        $this->suggestedUrl = $found?->value;
        $this->addressSearchedAt = $now;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getRecordKey(): string
    {
        return $this->recordKey;
    }

    public function getUrl(): string
    {
        return $this->url;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function getSiteUrl(): ?string
    {
        return $this->siteUrl;
    }

    public function getIconUrl(): ?string
    {
        return $this->iconUrl;
    }

    public function getIconCheckedAt(): ?\DateTimeImmutable
    {
        return $this->iconCheckedAt;
    }

    public function getEtag(): ?string
    {
        return $this->etag;
    }

    public function getLastModified(): ?string
    {
        return $this->lastModified;
    }

    public function getLastFetchedAt(): ?\DateTimeImmutable
    {
        return $this->lastFetchedAt;
    }

    public function getLastSucceededAt(): ?\DateTimeImmutable
    {
        return $this->lastSucceededAt;
    }

    public function getNextFetchAt(): \DateTimeImmutable
    {
        return $this->nextFetchAt;
    }

    public function getRequestedAt(): ?\DateTimeImmutable
    {
        return $this->requestedAt;
    }

    public function getFailure(): ?FeedFailure
    {
        return $this->failure;
    }

    public function getFailureCause(): ?string
    {
        return $this->failureCause;
    }

    public function getFailures(): int
    {
        return $this->failures;
    }

    public function getSuggestedUrl(): ?string
    {
        return $this->suggestedUrl;
    }
}
