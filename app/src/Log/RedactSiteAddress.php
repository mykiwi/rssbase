<?php

declare(strict_types=1);

namespace App\Log;

use Monolog\Attribute\AsMonologProcessor;
use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

/**
 * The HTTP client logs the address of each request, response and redirection, in the message and in the context. The
 * address of a feed or of a page may hold a secret, and a private subscription must not show which sites an account
 * reads: the address of a site leaves the logs. The calls of AT Protocol stay, so that a failure of a provider can be
 * followed: their paths are fixed by the specifications.
 *
 * A site that serves a feed under one of these paths keeps its address in the logs.
 */
#[AsMonologProcessor(channel: 'http_client')]
final class RedactSiteAddress implements ProcessorInterface
{
    public const string REDACTED = '[site address]';

    private const string ADDRESS = '~\bhttps?://[^\s"\'<>]+~i';

    private const string PROTOCOL_PATH = '~^https?://[^/?#\s]+/(xrpc|\.well-known|oauth)/~i';

    private const string PLC_DIRECTORY = 'https://plc.directory/';

    public function __invoke(LogRecord $record): LogRecord
    {
        return $record->with(
            message: self::redact($record->message),
            context: array_map(static fn(mixed $value): mixed => \is_string($value)
                ? self::redact($value)
                : $value, $record->context),
        );
    }

    private static function redact(string $text): string
    {
        return (string) preg_replace_callback(
            self::ADDRESS,
            static fn(array $match): string => self::isProtocol($match[0]) ? $match[0] : self::REDACTED,
            $text,
        );
    }

    private static function isProtocol(string $address): bool
    {
        return 1 === preg_match(self::PROTOCOL_PATH, $address) || str_starts_with($address, self::PLC_DIRECTORY);
    }
}
