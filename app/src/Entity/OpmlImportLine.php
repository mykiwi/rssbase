<?php

declare(strict_types=1);

namespace App\Entity;

use App\Feed\FeedFailure;
use App\Repository\OpmlImportLineRepository;
use App\Subscription\Import\ImportChoice;
use App\Subscription\Import\ImportLineState;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A feed of an imported OPML file, from the review to its writing in the account, which deletes it. Its addresses may
 * hold a secret: the line lives only until then.
 */
// The columns of the table, which its repository reads and writes in SQL.
// @mago-expect lint:too-many-properties
#[ORM\Entity(repositoryClass: OpmlImportLineRepository::class)]
#[ORM\Index(name: 'idx_opml_import_line_state', columns: ['opml_import_id', 'state', 'position'])]
#[ORM\Index(name: 'idx_opml_import_line_feed', columns: ['feed_key'])]
class OpmlImportLine
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'opml_import_line_id')]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(
        name: 'opml_import_id',
        referencedColumnName: 'opml_import_id',
        nullable: false,
        onDelete: 'CASCADE',
    )]
    private OpmlImport $import;

    /**
     * The order of the file, which the review and the list of subscriptions keep.
     */
    #[ORM\Column]
    private int $position;

    #[ORM\Column(length: 512, nullable: true)]
    private ?string $folder;

    /**
     * The title that the other reader gave the feed.
     */
    #[ORM\Column(length: 512, nullable: true)]
    private ?string $title;

    /**
     * The address of the file.
     */
    #[ORM\Column(length: 2048)]
    private string $address;

    #[ORM\Column(length: 8, enumType: ImportChoice::class)]
    private ImportChoice $choice = ImportChoice::Public;

    #[ORM\Column(length: 8, enumType: ImportLineState::class)]
    private ImportLineState $state = ImportLineState::Review;

    /**
     * When the line went to the worker: a line pending for long lost its message, and goes again.
     */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $requestedAt = null;

    /**
     * The key of the feed that the opening found, or of the address of the file when it did not answer: the erasure of
     * the forgotten private feeds spares it until the line is written.
     */
    #[ORM\Column(length: 52, nullable: true)]
    private ?string $feedKey = null;

    /**
     * The address of the feed after its permanent redirections.
     */
    #[ORM\Column(length: 2048, nullable: true)]
    private ?string $feedAddress = null;

    #[ORM\Column(length: 512, nullable: true)]
    private ?string $feedTitle = null;

    #[ORM\Column(length: 2048, nullable: true)]
    private ?string $siteUrl = null;

    #[ORM\Column(length: 16, nullable: true, enumType: FeedFailure::class)]
    private ?FeedFailure $failure = null;

    public function __construct(OpmlImport $import, int $position, ?string $folder, ?string $title, string $address)
    {
        $this->import = $import;
        $this->position = $position;
        $this->folder = $folder;
        $this->title = $title;
        $this->address = $address;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getImport(): OpmlImport
    {
        return $this->import;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function getFolder(): ?string
    {
        return $this->folder;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function getAddress(): string
    {
        return $this->address;
    }

    public function getChoice(): ImportChoice
    {
        return $this->choice;
    }

    public function getState(): ImportLineState
    {
        return $this->state;
    }

    public function getRequestedAt(): ?\DateTimeImmutable
    {
        return $this->requestedAt;
    }

    public function getFeedKey(): ?string
    {
        return $this->feedKey;
    }

    public function getFeedAddress(): ?string
    {
        return $this->feedAddress;
    }

    public function getFeedTitle(): ?string
    {
        return $this->feedTitle;
    }

    public function getSiteUrl(): ?string
    {
        return $this->siteUrl;
    }

    public function getFailure(): ?FeedFailure
    {
        return $this->failure;
    }
}
