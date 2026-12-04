<?php

declare(strict_types=1);

namespace App\Log;

use Monolog\Attribute\AsMonologProcessor;
use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

/**
 * The router logs the URL of each request with its query: the OAuth callback carries the authorization code, and the
 * image relay the address of an image on the site of a feed. The URL keeps its path, and the entry keeps its route
 * and the parameters of the route.
 */
#[AsMonologProcessor(channel: 'request')]
final class RedactRequestQuery implements ProcessorInterface
{
    public function __invoke(LogRecord $record): LogRecord
    {
        $uri = \is_string($record->context['request_uri'] ?? null) ? $record->context['request_uri'] : '';
        if (!str_contains($uri, needle: '?')) {
            return $record;
        }

        return $record->with(context: [
            ...$record->context,
            'request_uri' => preg_replace('/\?.*/s', replacement: '', subject: $uri),
        ]);
    }
}
