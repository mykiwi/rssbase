<?php

declare(strict_types=1);

namespace App\Controller;

use App\AtProto\Cid;
use App\AtProto\Identity\Did;
use App\Security\VisitorAddress;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\EventListener\AbstractSessionListener;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The avatar of an account, relayed from the CDN of Bluesky so that the browser of a visitor never reaches
 * it. The address on the CDN is built here from a DID and a CID: no visitor can make RssBase fetch another.
 */
final class AvatarController extends AbstractController
{
    private const array IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    /**
     * A CID names its content: the thumbnail of a CID never changes.
     */
    private const string THUMBNAIL_CACHE = 'public, max-age=604800, immutable';

    /**
     * Short, so that a CDN that failed for a moment does not leave the neutral image for a week.
     */
    private const string NEUTRAL_CACHE = 'public, max-age=300';

    /**
     * The image cannot be sniffed as another type, nor run anything when opened on its own. It is the same
     * for every visitor: the session listener, which makes any response private once the firewall has
     * looked at the session, keeps its cache headers.
     */
    private const array IMAGE_HEADERS = [
        'X-Content-Type-Options' => 'nosniff',
        'Content-Security-Policy' => "default-src 'none'; sandbox",
        AbstractSessionListener::NO_AUTO_CACHE_CONTROL_HEADER => 'true',
    ];

    /**
     * Seconds: a thumbnail is a few kilobytes, and a slow CDN must not hold the workers.
     */
    private const float MAX_DURATION = 3.0;

    public function __construct(
        #[Autowire(service: 'atproto.client')]
        private readonly HttpClientInterface $client,
        #[Autowire(param: 'app.atproto.avatar_cdn_url')]
        private readonly string $cdnUrl,
        #[Target('avatars')]
        private readonly RateLimiterFactoryInterface $limiter,
    ) {}

    #[Route(
        '/avatars/{did}/{cid}',
        name: 'avatar',
        requirements: ['did' => 'did:[a-z]+:[a-zA-Z0-9._:%-]+', 'cid' => '[a-z0-9]+'],
        methods: ['GET'],
    )]
    public function show(string $did, string $cid, Request $request): Response
    {
        $account = Did::tryFrom($did);
        $blob = Cid::tryFrom($cid);

        if (null === $account || null === $blob) {
            throw $this->createNotFoundException();
        }

        if (!$this->limiter->create(VisitorAddress::of($request))->consume()->isAccepted()) {
            return $this->neutral();
        }

        try {
            $response = $this->client->request(
                'GET',
                "{$this->cdnUrl}/img/avatar_thumbnail/plain/{$account->value}/{$blob->value}",
                ['timeout' => self::MAX_DURATION, 'max_duration' => self::MAX_DURATION],
            );
            $type = $response->getHeaders(throw: false)['content-type'][0] ?? '';

            if (200 !== $response->getStatusCode() || !\in_array($type, self::IMAGE_TYPES, strict: true)) {
                return $this->neutral();
            }

            $image = $response->getContent();
        } catch (ExceptionInterface) {
            return $this->neutral();
        }

        return new Response($image, headers: [
            'Content-Type' => $type,
            'Cache-Control' => self::THUMBNAIL_CACHE,
            ...self::IMAGE_HEADERS,
        ]);
    }

    private function neutral(): Response
    {
        return $this->render('avatar/neutral.svg.twig', response: new Response(headers: [
            'Content-Type' => 'image/svg+xml',
            'Cache-Control' => self::NEUTRAL_CACHE,
            ...self::IMAGE_HEADERS,
        ]));
    }
}
