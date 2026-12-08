<?php

declare(strict_types=1);

namespace App\Controller;

use App\Security\AtProtoUser;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\SessionUtils;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The images of the articles and the icons of the feeds, relayed from their sites: the browser of a reader never
 * reaches a site, and a site sees RssBase, never the reader. The relay fetches only an address that RssBase signed
 * (App\Article\ImageAddress), for a signed-in reader, and only answers images.
 */
final class ImageController extends AbstractController
{
    private const array IMAGE_TYPES = [
        'image/avif',
        'image/gif',
        'image/jpeg',
        'image/png',
        'image/svg+xml',
        'image/vnd.microsoft.icon',
        'image/webp',
        'image/x-icon',
    ];

    /**
     * Private: the relay serves signed-in readers. A day, as an image of an article rarely changes.
     */
    private const string IMAGE_CACHE = 'private, max-age=86400';

    /**
     * Short, so that a site that failed for a moment does not leave the neutral icon for a day.
     */
    private const string NEUTRAL_CACHE = 'private, max-age=300';

    /**
     * The image cannot be sniffed as another type, nor run anything when opened on its own: an SVG keeps its scripts
     * to itself.
     */
    private const array IMAGE_HEADERS = [
        'X-Content-Type-Options' => 'nosniff',
        'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; sandbox",
    ];

    /**
     * Seconds, and redirections, for an image: a slow site must not hold the workers of FrankenPHP, which serve every
     * reader while the relay waits.
     */
    private const float MAX_DURATION = 4.0;
    private const int MAX_REDIRECTS = 3;

    public function __construct(
        #[Autowire(service: 'image.client')]
        private readonly HttpClientInterface $client,
        private readonly UriSigner $signer,
        #[Target('images')]
        private readonly RateLimiterFactoryInterface $limiter,
    ) {}

    #[Route('/images', name: 'image', methods: ['GET'])]
    public function show(Request $request): Response
    {
        $user = $this->getUser();
        // The address is signed without its host: the pages hold it relative, as the sanitizer of articles allows.
        if (!$this->signer->check($request->getRequestUri()) || !$user instanceof AtProtoUser) {
            throw $this->createNotFoundException('The address of the image is not signed.');
        }

        self::releaseSession($request);

        $icon = $request->query->has('icon');
        if (!$this->limiter->create($user->did->value)->consume()->isAccepted()) {
            return $icon ? $this->neutralIcon() : self::noImage(Response::HTTP_TOO_MANY_REQUESTS);
        }

        try {
            $response = $this->client->request('GET', $request->query->getString('url'), [
                'headers' => ['Accept' => 'image/avif,image/webp,image/*;q=0.8'],
                'max_redirects' => self::MAX_REDIRECTS,
                'max_duration' => self::MAX_DURATION,
            ]);
            $type = strtolower(explode(';', $response->getHeaders(throw: false)['content-type'][0] ?? '')[0]);

            if (200 !== $response->getStatusCode() || !\in_array(trim($type), self::IMAGE_TYPES, strict: true)) {
                return $icon ? $this->neutralIcon() : self::noImage(Response::HTTP_NOT_FOUND);
            }

            $image = $response->getContent();
        } catch (ExceptionInterface) {
            return $icon ? $this->neutralIcon() : self::noImage(Response::HTTP_NOT_FOUND);
        }

        return new Response($image, headers: [
            'Content-Type' => trim($type),
            'Cache-Control' => self::IMAGE_CACHE,
            ...self::IMAGE_HEADERS,
        ]);
    }

    /**
     * PHP locks the session file of a reader until the response, and the site may take seconds: the other images of
     * the page and the next page of the reader would wait for it. The relay writes nothing in the session, so it saves
     * the session before the site answers.
     *
     * The firewall would store the token again at the response, which opens the session again: the reader may have
     * signed out meanwhile, and the token would sign them in again. Symfony skips that step the same way in
     * Security::persistTokenInTargetFirewall(). A session that changed its id in this request, as a refresh of the
     * tokens does, stays open: only an open session sends its new id to the browser.
     *
     * PHP adds a cookie of its own to the answer, with the id that the request gave, and AbstractSessionListener removes
     * it only from a session still open. Left there, it would give the browser back the id that a refresh of the tokens
     * in another request of the page has just replaced: that id is refused 5 minutes later.
     */
    private static function releaseSession(Request $request): void
    {
        $session = $request->getSession();
        if ($session->getId() !== $request->cookies->get($session->getName())) {
            return;
        }

        $session->save();
        SessionUtils::popSessionCookie($session->getName(), $session->getId());
        $request->attributes->remove('_security_firewall_run');
    }

    /**
     * An image that the relay does not serve stays out: the browser shows its text instead.
     */
    private static function noImage(int $status): Response
    {
        return new Response('', $status, ['Cache-Control' => self::NEUTRAL_CACHE, ...self::IMAGE_HEADERS]);
    }

    private function neutralIcon(): Response
    {
        return $this->render('image/neutral_icon.svg.twig', response: new Response(headers: [
            'Content-Type' => 'image/svg+xml',
            'Cache-Control' => self::NEUTRAL_CACHE,
            ...self::IMAGE_HEADERS,
        ]));
    }
}
