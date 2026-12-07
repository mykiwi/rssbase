<?php

declare(strict_types=1);

namespace App\Subscription;

use App\AtProto\JsonObject;
use App\AtProto\Repo\Record;
use App\AtProto\Repo\RecordDatetime;
use App\Feed\FeedAddress;
use App\Feed\FeedTitle;

/**
 * The record io.rssbase.feed.subscription of a subscription. A field that RssBase does not know stays in the record
 * when RssBase writes it again: another client wrote it.
 *
 * @see ../../../lexicons/README.md
 */
final class SubscriptionRecord
{
    private const array FIELDS = ['$type', 'feedUrl', 'siteUrl', 'title', 'customTitle', 'tags', 'createdAt'];

    public static function read(Record $record, Place $place): ?Subscription
    {
        return self::fromValue($record->value, $place, $record->key);
    }

    /**
     * @param ?string $key the key of the record, or else the key that RssBase derives from its address
     */
    public static function fromValue(JsonObject $value, Place $place, ?string $key = null): ?Subscription
    {
        $feed = FeedAddress::tryFrom($value->string('feedUrl') ?? '');
        $createdAt = RecordDatetime::read($value->string('createdAt'));

        if (null === $feed || null === $createdAt) {
            return null;
        }

        /** @var array<string, mixed> $extra */
        $extra = array_diff_key(
            array_filter($value->all(), \is_string(...), \ARRAY_FILTER_USE_KEY),
            array_flip(self::FIELDS),
        );

        return new Subscription(
            $feed,
            FeedTitle::of($value->string('title')),
            FeedAddress::tryFrom($value->string('siteUrl') ?? '')?->value,
            $createdAt,
            Copies::one($place, $key ?? $feed->recordKey()),
            FeedTitle::of($value->string('customTitle')),
            Categories::of($value->strings('tags')),
            $extra,
        );
    }

    /**
     * @return array<string, mixed> the value of the record, without "$type"
     */
    public static function value(Subscription $subscription): array
    {
        return [
            ...$subscription->extra,
            ...array_filter(
                [
                    'feedUrl' => $subscription->feed->value,
                    'siteUrl' => $subscription->siteUrl,
                    'title' => $subscription->title,
                    'customTitle' => $subscription->customTitle,
                    'tags' => $subscription->categories->names(),
                    'createdAt' => RecordDatetime::write($subscription->createdAt),
                ],
                static fn(string|array|null $value): bool => null !== $value && [] !== $value,
            ),
        ];
    }
}
