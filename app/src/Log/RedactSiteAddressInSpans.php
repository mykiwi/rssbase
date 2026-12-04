<?php

declare(strict_types=1);

namespace App\Log;

use Sentry\Event;

/**
 * The span of each request of the HTTP client names its address, as its log does, and its data hold the parts of the
 * address and the headers of the request: the address of a site leaves the transactions that go to Sentry, as
 * RedactSiteAddress takes it out of the logs. The query and the fragment have no scheme for RedactSiteAddress to find:
 * they leave with the address of their site. The headers of the answers stay out (config/packages/sentry.yaml).
 */
final readonly class RedactSiteAddressInSpans
{
    private const array ADDRESS_PARTS = ['http.query', 'http.fragment'];

    public function __invoke(Event $transaction): Event
    {
        foreach ($transaction->getSpans() as $span) {
            if ('http.client' !== $span->getOp()) {
                continue;
            }

            $description = $span->getDescription() ?? '';
            $redacted = RedactSiteAddress::redact($description);
            $data = array_map(self::redact(...), $span->getData());
            if ($redacted !== $description) {
                $parts = array_intersect(self::ADDRESS_PARTS, array_keys($data));
                $data = [...$data, ...array_fill_keys($parts, RedactSiteAddress::REDACTED)];
            }

            $span->setDescription($redacted);
            $span->setData($data);
        }

        return $transaction;
    }

    /**
     * A header holds the list of its values.
     */
    private static function redact(mixed $value): mixed
    {
        return match (true) {
            \is_string($value) => RedactSiteAddress::redact($value),
            \is_array($value) => array_map(self::redact(...), $value),
            default => $value,
        };
    }
}
