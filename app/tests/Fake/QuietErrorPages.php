<?php

declare(strict_types=1);

namespace App\Tests\Fake;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;

/**
 * The tests render the error pages of production. In debug, which the test environment is, each 404, 403 or 500
 * rendered the exception page of Symfony, with the stack trace and the source of each frame: about 150 ms each. The
 * error renderers read this attribute from the request of the error controller, a sub-request.
 */
#[AsEventListener]
final class QuietErrorPages
{
    public function __invoke(RequestEvent $event): void
    {
        $event->getRequest()->attributes->set('showException', value: false);
    }
}
