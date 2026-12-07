<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\PrivateSubscriptionRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A private subscription that RssBase keeps for an account whose provider does not serve spaces yet: data of the user,
 * held for a while, exported on demand, and moved to the library of the account once it may hold it. The fields are
 * those of the record, the date as the record writes it.
 */
#[ORM\Entity(repositoryClass: PrivateSubscriptionRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_private_subscription_account_key', columns: ['account_id', 'record_key'])]
class PrivateSubscription
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(name: 'private_subscription_id')]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'account_id', referencedColumnName: 'account_id', nullable: false, onDelete: 'CASCADE')]
    private Account $account;

    #[ORM\Column(length: 52)]
    private string $recordKey;

    /**
     * May hold a secret: the subscription is private.
     */
    #[ORM\Column(length: 2048)]
    private string $feedUrl;

    #[ORM\Column(length: 2048, nullable: true)]
    private ?string $siteUrl;

    #[ORM\Column(length: 512, nullable: true)]
    private ?string $title;

    #[ORM\Column(length: 512, nullable: true)]
    private ?string $customTitle;

    /**
     * The categories, as a JSON array of their names.
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $tags;

    /**
     * RFC 3339, as the record keeps it: the move to the library keeps the exact date.
     */
    #[ORM\Column(length: 40)]
    private string $createdAt;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAccount(): Account
    {
        return $this->account;
    }

    public function getRecordKey(): string
    {
        return $this->recordKey;
    }

    public function getFeedUrl(): string
    {
        return $this->feedUrl;
    }

    public function getSiteUrl(): ?string
    {
        return $this->siteUrl;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function getCustomTitle(): ?string
    {
        return $this->customTitle;
    }

    /**
     * @return ?list<string>
     */
    public function getTags(): ?array
    {
        /** @var ?list<string> */
        return $this->tags;
    }

    public function getCreatedAt(): string
    {
        return $this->createdAt;
    }
}
