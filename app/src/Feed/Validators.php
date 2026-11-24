<?php

declare(strict_types=1);

namespace App\Feed;

/**
 * The validators of a document, which a conditional request sends back: the server answers 304 when the document did
 * not change, without sending it again.
 *
 * @see https://www.rfc-editor.org/rfc/rfc9110#section-13.1
 */
final readonly class Validators
{
    private const int MAX_LENGTH = 255;

    public ?string $etag;

    public ?string $lastModified;

    public function __construct(?string $etag = null, ?string $lastModified = null)
    {
        $this->etag = self::kept($etag);
        $this->lastModified = self::kept($lastModified);
    }

    public function none(): bool
    {
        return null === $this->etag && null === $this->lastModified;
    }

    /**
     * @return array<string, string>
     */
    public function headers(): array
    {
        return array_filter(
            ['If-None-Match' => $this->etag, 'If-Modified-Since' => $this->lastModified],
            static fn(?string $value): bool => null !== $value,
        );
    }

    private static function kept(?string $value): ?string
    {
        return null === $value || '' === $value || \strlen($value) > self::MAX_LENGTH ? null : $value;
    }
}
