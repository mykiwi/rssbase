<?php

declare(strict_types=1);

namespace App\Feed;

use App\AtProto\Deadline;
use App\Feed\Exception\FeedTooLarge;
use App\Feed\Exception\FeedUnreachable;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * A document that FeedFetcher is fetching: the requests to its address, then to each address that it redirects to,
 * until its deadline.
 *
 * @internal
 */
final readonly class Fetch
{
    private const int MAX_REDIRECTS = 5;

    private const string ACCEPT = 'application/rss+xml, application/atom+xml, application/xml;q=0.9, text/html;q=0.8';

    /**
     * @param Validators        $validators   of the previous answer, which make the requests conditional
     * @param list<Redirection> $redirections the redirections followed so far
     */
    public function __construct(
        private FeedAddress $from,
        public Validators $validators,
        private Deadline $deadline,
        private array $redirections = [],
    ) {}

    public function address(): FeedAddress
    {
        return array_last($this->redirections)->to ?? $this->from;
    }

    /**
     * The address to read next time: the one at the end of the permanent redirections, or the one before the first
     * temporary redirection.
     */
    public function kept(): FeedAddress
    {
        $kept = $this->from;
        foreach ($this->redirections as $redirection) {
            if (!$redirection->permanent) {
                break;
            }

            $kept = $redirection->to;
        }

        return $kept;
    }

    /**
     * Sends the request to the current address, with the time left.
     */
    public function request(HttpClientInterface $client): ResponseInterface|FeedTooLarge|FeedUnreachable
    {
        $left = $this->deadline->left();
        if ($left <= 0) {
            return new FeedUnreachable(\sprintf('"%s" took too long.', $this->address()), FailureCause::Timeout);
        }

        try {
            return $client->request('GET', $this->address()->value, [
                'headers' => ['Accept' => self::ACCEPT, ...$this->validators->headers()],
                'max_duration' => $left,
            ]);
        } catch (ExceptionInterface $exception) {
            return Answer::failure($exception, $this->address());
        }
    }

    public function redirected(Redirection $redirection): self|FeedUnreachable
    {
        if (\count($this->redirections) >= self::MAX_REDIRECTS) {
            return new FeedUnreachable(
                \sprintf('"%s" redirects more than %d times.', $redirection->to, self::MAX_REDIRECTS),
                FailureCause::Redirects,
            );
        }

        return new self($this->from, $this->validators, $this->deadline, [...$this->redirections, $redirection]);
    }
}
