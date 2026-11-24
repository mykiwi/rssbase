<?php

declare(strict_types=1);

namespace App\AtProto\Profile;

use App\AtProto\Cid;
use App\AtProto\Identity\Identity;
use App\AtProto\JsonObject;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Reads the profile of an account in its own PDS, not through the API of Bluesky: the profile record is
 * public.
 *
 * @see https://atproto.com/specs/xrpc
 */
final readonly class ProfileReader
{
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

        $value = $record->object('value') ?? new JsonObject([]);
        $displayName = trim($value->string('displayName') ?? '');
        $avatar = $value->object('avatar')?->object('ref')?->string('$link');

        return new Profile('' === $displayName ? null : $displayName, Cid::tryFrom($avatar ?? ''));
    }
}
