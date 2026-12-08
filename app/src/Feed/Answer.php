<?php

declare(strict_types=1);

namespace App\Feed;

use App\AtProto\Exception\AnswerTooLarge;
use App\Feed\Exception\FeedNotFound;
use App\Feed\Exception\FeedTooLarge;
use App\Feed\Exception\FeedUnreachable;
use Symfony\Contracts\HttpClient\ChunkInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * What the answer to a request of a Fetch means for its document: its content, no change, a redirection or a failure.
 *
 * @internal
 */
final readonly class Answer
{
    private const array GONE = [404, 410];

    /**
     * What a chunk of the answer tells: nothing until the status, then the whole content of a 200. The answer that its
     * status settles is cancelled, as nobody reads its content.
     */
    public static function of(
        ResponseInterface $response,
        ChunkInterface $chunk,
        Fetch $fetch,
    ): FetchedDocument|Redirection|FeedNotFound|FeedTooLarge|FeedUnreachable|null {
        try {
            if ($chunk->isFirst() ? 200 === $response->getStatusCode() : !$chunk->isLast()) {
                return null;
            }

            $status = $response->getStatusCode();
            $headers = $response->getHeaders(throw: false);
            if (200 === $status) {
                return new FetchedDocument(
                    $fetch->kept(),
                    $fetch->address(),
                    $response->getContent(),
                    new Validators($headers['etag'][0] ?? null, $headers['last-modified'][0] ?? null),
                );
            }
        } catch (ExceptionInterface $exception) {
            return self::failure($exception, $fetch->address());
        }

        $response->cancel();

        return self::status($status, $headers['location'][0] ?? null, $fetch);
    }

    public static function failure(ExceptionInterface $exception, FeedAddress $address): FeedTooLarge|FeedUnreachable
    {
        if ($exception->getPrevious() instanceof AnswerTooLarge) {
            return new FeedTooLarge(\sprintf('"%s" is too large.', $address), previous: $exception);
        }

        return new FeedUnreachable(
            \sprintf('"%s" does not answer.', $address),
            FailureCause::ofTransport($exception->getMessage()),
            $exception,
        );
    }

    /**
     * An answer other than a 200: the document did not change, it is gone, or it is elsewhere.
     */
    private static function status(
        int $status,
        ?string $location,
        Fetch $fetch,
    ): FetchedDocument|Redirection|FeedNotFound|FeedUnreachable {
        $address = $fetch->address();
        if (304 === $status && !$fetch->validators->none()) {
            return new FetchedDocument(
                $fetch->kept(),
                $address,
                content: '',
                validators: $fetch->validators,
                modified: false,
            );
        }

        if (\in_array($status, self::GONE, strict: true)) {
            return new FeedNotFound(\sprintf('"%s" answered %d.', $address, $status), $status);
        }

        return (
            Redirection::of($status, $location, $address) ?? new FeedUnreachable(
                \sprintf('"%s" answered %d.', $address, $status),
                $status,
            )
        );
    }
}
