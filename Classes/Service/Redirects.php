<?php

declare(strict_types=1);

namespace Kiltau\NotFoundMonitor\Service;

use Kiltau\NotFoundMonitor\Domain\RecordedRequest;
use Kiltau\NotFoundMonitor\Domain\RedirectRules;
use Kiltau\NotFoundMonitor\Domain\Status;
use Neos\Flow\Annotations as Flow;
use Neos\Flow\Persistence\PersistenceManagerInterface;
use Neos\RedirectHandler\RedirectInterface;
use Neos\RedirectHandler\Storage\RedirectStorageInterface;

/**
 * Creates the redirect of a recorded address, in the storage of Neos.RedirectHandler
 */
#[Flow\Scope('singleton')]
class Redirects
{
    public const array STATUS_CODES = [301, 302];

    #[Flow\Inject]
    protected RedirectStorageInterface $redirectStorage;

    #[Flow\Inject]
    protected PersistenceManagerInterface $persistenceManager;

    #[Flow\Inject]
    protected RequestStore $requests;

    #[Flow\InjectConfiguration(package: 'Neos.RedirectHandler', path: 'validation.sourceUriPath')]
    protected string $sourcePattern;

    public function canRedirect(RecordedRequest $request): bool
    {
        return RedirectRules::isSourceAllowed($request->path, $this->sourcePattern);
    }

    /**
     * It takes effect at once, for the host the address was requested on
     *
     * @param string $target a path or a web address, as typed
     * @return string created, invalidSource or invalidTarget
     */
    public function create(RecordedRequest $request, string $target, int $statusCode, ?string $creator): string
    {
        if (!$this->canRedirect($request)) {
            return 'invalidSource';
        }
        $target = RedirectRules::target($target, $request->host, $request->path);
        if ($target === null || !in_array($statusCode, self::STATUS_CODES, true)) {
            return 'invalidTarget';
        }
        $this->redirectStorage->addRedirect(
            $request->path,
            $target,
            $statusCode,
            [$request->host],
            $creator,
            null,
            RedirectInterface::REDIRECT_TYPE_MANUAL,
        );
        $this->persistenceManager->persistAll();
        $this->requests->setStatus($request->hash, Status::Redirected);
        return 'created';
    }
}
