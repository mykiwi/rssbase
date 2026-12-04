<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\OpmlImportRepository;
use App\Subscription\Import\ImportState;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * The import of an OPML file by an account, from the review of its feeds to the summary of the last import: temporary,
 * one per account. Its lines are the feeds that wait to be written in the account. Once all are written, the import
 * keeps only counters and the keys of the feeds that did not answer, whose state the summary reads in the index.
 */
// The columns of the table, which its repository reads and writes in SQL.
// @mago-expect lint:too-many-properties
#[ORM\Entity(repositoryClass: OpmlImportRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_opml_import_account', columns: ['account_id'])]
#[ORM\Index(name: 'idx_opml_import_state', columns: ['state', 'created_at'])]
class OpmlImport
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'opml_import_id')]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'account_id', referencedColumnName: 'account_id', nullable: false, onDelete: 'CASCADE')]
    private Account $account;

    #[ORM\Column(length: 8, enumType: ImportState::class)]
    private ImportState $state = ImportState::Review;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $finishedAt = null;

    /**
     * The outlines of the file whose address names no feed that RssBase follows.
     */
    #[ORM\Column]
    private int $invalidLines;

    #[ORM\Column]
    private int $followedPublic = 0;

    #[ORM\Column]
    private int $followedPrivate = 0;

    /**
     * The private feeds that RssBase keeps, as the provider of the account serves no spaces.
     */
    #[ORM\Column]
    private int $keptLocally = 0;

    /**
     * The feeds that the account followed already under the address the opening found.
     */
    #[ORM\Column]
    private int $alreadyFollowed = 0;

    /**
     * The keys of the feeds that did not answer at the opening, without their address: it may hold a secret.
     *
     * @var list<string>
     */
    #[ORM\Column(type: Types::JSON)]
    private array $failingKeys = [];

    public function __construct(Account $account, int $invalidLines, \DateTimeImmutable $createdAt)
    {
        $this->account = $account;
        $this->invalidLines = $invalidLines;
        $this->createdAt = $createdAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAccount(): Account
    {
        return $this->account;
    }

    public function getState(): ImportState
    {
        return $this->state;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getFinishedAt(): ?\DateTimeImmutable
    {
        return $this->finishedAt;
    }

    public function getInvalidLines(): int
    {
        return $this->invalidLines;
    }

    public function getFollowedPublic(): int
    {
        return $this->followedPublic;
    }

    public function getFollowedPrivate(): int
    {
        return $this->followedPrivate;
    }

    public function getKeptLocally(): int
    {
        return $this->keptLocally;
    }

    public function getAlreadyFollowed(): int
    {
        return $this->alreadyFollowed;
    }

    /**
     * @return list<string>
     */
    public function getFailingKeys(): array
    {
        return $this->failingKeys;
    }
}
