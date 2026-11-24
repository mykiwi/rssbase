<?php

declare(strict_types=1);

namespace App\AtProto\Directory;

use App\AtProto\Identity\Handle;
use App\AtProto\JsonObject;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Finds the accounts whose handle or name starts with what a visitor typed, in the directory of Bluesky:
 * the only index of the whole network. The suggestions help, nothing depends on them: a failure gives none.
 *
 * @see https://docs.bsky.app/docs/api/app-bsky-actor-search-actors-typeahead
 */
final readonly class AccountDirectory
{
    public const int MIN_TERM_LENGTH = 2;
    private const int MAX_TERM_LENGTH = 253;
    private const int MAX_SUGGESTIONS = 5;

    /**
     * More than shown, as some accounts are left out.
     */
    private const int REQUESTED = 10;

    /**
     * Seconds: past them, the visitor has typed on and the list would come too late.
     */
    private const float MAX_DURATION = 1.5;

    public function __construct(
        #[Autowire(service: 'atproto.client')]
        private HttpClientInterface $client,
        #[Autowire(param: 'app.atproto.directory_url')]
        private string $directoryUrl,
    ) {}

    /**
     * @return ?list<Suggestion> at most 5, in the order of the directory, or null when it did not answer
     */
    public function search(string $input): ?array
    {
        $term = Handle::normalizeInput($input);

        if (\strlen($term) < self::MIN_TERM_LENGTH || \strlen($term) > self::MAX_TERM_LENGTH) {
            return [];
        }

        try {
            $response = $this->client->request(
                'GET',
                "{$this->directoryUrl}/xrpc/app.bsky.actor.searchActorsTypeahead",
                [
                    'query' => ['q' => $term, 'limit' => self::REQUESTED],
                    'timeout' => self::MAX_DURATION,
                    'max_duration' => self::MAX_DURATION,
                ],
            );
            if (200 !== $response->getStatusCode()) {
                return null;
            }

            $answer = new JsonObject($response->toArray());
        } catch (ExceptionInterface) {
            return null;
        }

        $suggestions = array_values(array_filter(array_map(Suggestion::fromActor(...), $answer->objects('actors'))));

        return \array_slice($suggestions, offset: 0, length: self::MAX_SUGGESTIONS);
    }
}
