<?php

declare(strict_types=1);

namespace App\AtProto\Profile;

use App\AtProto\Identity\Identity;
use App\AtProto\JsonObject;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Reads the profile and the latest posts of an account in its own PDS, not through the API of Bluesky: both
 * are public records.
 *
 * @see https://atproto.com/specs/xrpc
 */
final readonly class ProfileReader
{
    /**
     * More than shown, as replies and posts without text are left out.
     */
    private const int REQUESTED_POSTS = 10;

    /**
     * Seconds: the card waits for them.
     */
    private const float POSTS_MAX_DURATION = 2.0;

    public function __construct(
        #[Autowire(service: 'atproto.client')]
        private HttpClientInterface $client,
    ) {}

    /**
     * No profile is no reason to refuse a login: an account whose profile cannot be read has none.
     */
    public function read(Identity $identity): Profile
    {
        try {
            $response = $this->client->request(
                'GET',
                $identity->pds->url('/xrpc/com.atproto.repo.getRecord')->value,
                ['query' => [
                    'repo' => $identity->did->value,
                    'collection' => 'app.bsky.actor.profile',
                    'rkey' => 'self',
                ]],
            );
            $record = 200 === $response->getStatusCode() ? new JsonObject($response->toArray()) : new JsonObject([]);
        } catch (ExceptionInterface) {
            return new Profile();
        }

        return Profile::fromRecord($record->object('value') ?? new JsonObject([]));
    }

    /**
     * @return list<Post> the newest first, replies left out; none when the PDS does not answer
     */
    public function latestPosts(Identity $identity, int $count): array
    {
        try {
            $response = $this->client->request(
                'GET',
                $identity->pds->url('/xrpc/com.atproto.repo.listRecords')->value,
                [
                    'query' => [
                        'repo' => $identity->did->value,
                        'collection' => 'app.bsky.feed.post',
                        'limit' => self::REQUESTED_POSTS,
                    ],
                    'timeout' => self::POSTS_MAX_DURATION,
                    'max_duration' => self::POSTS_MAX_DURATION,
                ],
            );
            $answer = 200 === $response->getStatusCode() ? new JsonObject($response->toArray()) : new JsonObject([]);
        } catch (ExceptionInterface) {
            return [];
        }

        $posts = array_values(array_filter(array_map(static fn(JsonObject $record): ?Post => Post::fromRecord(
            $record->object('value') ?? new JsonObject([]),
        ), $answer->objects('records'))));
        usort($posts, static fn(Post $a, Post $b): int => $b->createdAt <=> $a->createdAt);

        return \array_slice($posts, offset: 0, length: $count);
    }
}
