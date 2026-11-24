<?php

declare(strict_types=1);

namespace App\Tests\Fake;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The subscription to the hub in the tests in a browser: the updates of the fake hub for the topic the page matches,
 * as an event stream that ends at once. The browser reconnects to a stream that ended: it waits ten minutes first.
 */
final class FakeMercureStream
{
    public function __invoke(Request $request): Response
    {
        $topic = $request->query->getString('match');
        $events = "retry: 600000\n\n";

        foreach (FakeHub::updates() as $number => $update) {
            if (!\in_array($topic, $update->getTopics(), strict: true)) {
                continue;
            }

            $events .= \sprintf("id: urn:uuid:fake-update-%d\ndata: %s\n\n", $number + 1, $update->getData());
        }

        return new Response($events, headers: ['Content-Type' => 'text/event-stream']);
    }
}
