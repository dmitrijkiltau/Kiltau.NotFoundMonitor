<?php

declare(strict_types=1);

namespace Kiltau\NotFoundMonitor\Http;

use Kiltau\NotFoundMonitor\Domain\IgnoreRules;
use Kiltau\NotFoundMonitor\Domain\RequestAddress;
use Kiltau\NotFoundMonitor\Service\RequestStore;
use Neos\Flow\Annotations as Flow;
use Neos\Flow\Http\ServerRequestAttributes;
use Neos\Flow\Log\ThrowableStorageInterface;
use Neos\Flow\Log\Utility\LogEnvironment;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;

/**
 * Counts the requests that lead nowhere and passes them on unchanged.
 * Has to run after the middleware of Neos.RedirectHandler, which answers the redirected ones itself.
 */
class RecordingMiddleware implements MiddlewareInterface
{
    #[Flow\Inject]
    protected RequestStore $requests;

    #[Flow\Inject]
    protected ThrowableStorageInterface $throwableStorage;

    #[Flow\Inject]
    protected LoggerInterface $logger;

    /**
     * @var array<string,bool>
     */
    #[Flow\InjectConfiguration(path: 'ignoredPaths')]
    protected array $ignoredPaths;

    #[Flow\InjectConfiguration(path: 'maximumRequests')]
    protected int $maximumRequests;

    public function process(ServerRequestInterface $request, RequestHandlerInterface $next): ResponseInterface
    {
        if (in_array($request->getMethod(), ['GET', 'HEAD'], true)
            && $request->getAttribute(ServerRequestAttributes::ROUTING_RESULTS) === null
        ) {
            try {
                $this->record($request);
            } catch (\Throwable $throwable) {
                $this->logger->error(
                    $this->throwableStorage->logThrowable($throwable),
                    LogEnvironment::fromMethodName(__METHOD__)
                );
            }
        }
        return $next->handle($request);
    }

    private function record(ServerRequestInterface $request): void
    {
        $host = RequestAddress::host($request->getUri()->getHost());
        $path = RequestAddress::path($request->getUri()->getPath());
        if ($host === null || $path === null
            || (new IgnoreRules(array_keys(array_filter($this->ignoredPaths))))->matches($path)
        ) {
            return;
        }
        $this->requests->record(
            $host,
            $path,
            RequestAddress::referrer($request->getHeaderLine('Referer')),
            new \DateTimeImmutable(),
            $this->maximumRequests,
        );
    }
}
