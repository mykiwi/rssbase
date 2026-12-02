<?php

declare(strict_types=1);

namespace App\AtProto\Space;

/**
 * A request to an XRPC method: a query, with its parameters, or a procedure, with its body.
 */
final readonly class XrpcCall
{
    /**
     * @param array<string, int|string|null> $parameters the parameters of a query, a null one left out
     * @param ?array<string, mixed>          $body       the body of a procedure
     * @param ?float                         $maxDuration seconds that the request may take, below the limit of the client
     */
    private function __construct(
        public string $method,
        public string $nsid,
        public array $parameters = [],
        public ?array $body = null,
        public ?float $maxDuration = null,
    ) {}

    /**
     * @param array<string, int|string|null> $parameters
     */
    public static function query(string $nsid, array $parameters, ?float $maxDuration = null): self
    {
        return new self('GET', $nsid, $parameters, maxDuration: $maxDuration);
    }

    /**
     * @param array<string, mixed> $body
     */
    public static function procedure(string $nsid, array $body): self
    {
        return new self('POST', $nsid, body: $body);
    }
}
