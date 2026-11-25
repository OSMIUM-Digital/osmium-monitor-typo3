<?php

declare(strict_types=1);

namespace OsmiumDigital\Monitor\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use OsmiumDigital\Monitor\Service\RequestAuthenticator;
use OsmiumDigital\Monitor\Service\StatusCollector;
use OsmiumDigital\Monitor\Service\TokenProvider;
use TYPO3\CMS\Core\Http\JsonResponse;
use TYPO3\CMS\Core\Http\NormalizedParams;

/**
 * Answers GET /.well-known/osmium-digital-monitor for the Domain-Tool; every other request passes through untouched.
 * Only over HTTPS and with a valid signature; there is no fallback.
 */
final class StatusMiddleware implements MiddlewareInterface
{
    public const PATH = '/.well-known/osmium-digital-monitor';

    public function __construct(
        private readonly TokenProvider $tokenProvider,
        private readonly RequestAuthenticator $authenticator,
        private readonly StatusCollector $collector,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (rtrim($request->getUri()->getPath(), '/') !== self::PATH) {
            return $handler->handle($request);
        }

        if ($request->getMethod() !== 'GET') {
            return $this->json(['error' => 'method_not_allowed'], 405);
        }

        if (!$this->isHttps($request)) {
            return $this->json(['error' => 'https_required'], 403);
        }

        $token = $this->tokenProvider->getToken();
        if ($token === '') {
            return $this->json(['error' => 'not_configured'], 503);
        }

        $valid = $this->authenticator->isValid(
            $token,
            $request->getHeaderLine('X-Osmium-Digital-Timestamp'),
            $request->getHeaderLine('X-Osmium-Digital-Signature'),
            $request->getUri()->getHost(),
            time()
        );

        if (!$valid) {
            return $this->json(['error' => 'invalid_signature'], 401);
        }

        return $this->json($this->collector->collect(), 200);
    }

    /**
     * NormalizedParams respects TYPO3's reverse proxy configuration (SSL termination in front of the web server).
     */
    private function isHttps(ServerRequestInterface $request): bool
    {
        $normalizedParams = $request->getAttribute('normalizedParams');
        if ($normalizedParams instanceof NormalizedParams) {
            return $normalizedParams->isHttps();
        }

        return $request->getUri()->getScheme() === 'https';
    }

    /**
     * @param array<string, mixed> $data
     */
    private function json(array $data, int $status): ResponseInterface
    {
        return (new JsonResponse($data, $status))
            ->withHeader('Cache-Control', 'no-store')
            ->withHeader('X-Robots-Tag', 'noindex');
    }
}
