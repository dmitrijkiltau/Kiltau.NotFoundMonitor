<?php

declare(strict_types=1);

namespace Kiltau\NotFoundMonitor\Service;

use Neos\ContentRepository\Core\Projection\ContentGraph\Node;
use Neos\ContentRepository\Core\Projection\ContentGraph\VisibilityConstraints;
use Neos\ContentRepository\Core\SharedModel\Workspace\WorkspaceName;
use Neos\ContentRepositoryRegistry\ContentRepositoryRegistry;
use Neos\Flow\Annotations as Flow;
use Neos\Flow\Security\Context;
use Neos\Neos\Domain\Model\Site;
use Neos\Neos\Domain\Repository\DomainRepository;
use Neos\Neos\Domain\Repository\SiteRepository;
use Neos\Neos\Domain\Service\NodeTypeNameFactory;
use Neos\Neos\Domain\Service\UserService;
use Neos\Neos\Security\Authorization\ContentRepositoryAuthorizationService;

/**
 * Which site answers a host, and whether the current user may see what was recorded for it
 */
#[Flow\Scope('singleton')]
class SiteAccess
{
    #[Flow\Inject]
    protected ContentRepositoryRegistry $contentRepositoryRegistry;

    #[Flow\Inject]
    protected ContentRepositoryAuthorizationService $authorizationService;

    #[Flow\Inject]
    protected Context $securityContext;

    #[Flow\Inject]
    protected DomainRepository $domainRepository;

    #[Flow\Inject]
    protected SiteRepository $siteRepository;

    #[Flow\Inject]
    protected UserService $userService;

    /**
     * The same choice as the site detection of Neos
     */
    public function siteOfHost(string $host): ?Site
    {
        $site = $this->domainRepository->findOneByHost($host, true)?->getSite()
            ?? $this->siteRepository->findFirstOnline();
        return $site instanceof Site ? $site : null;
    }

    /**
     * @param list<string> $hosts
     * @return list<string> those whose site the current user may read
     */
    public function readableHosts(array $hosts): array
    {
        $readableSites = [];
        return array_values(array_filter($hosts, function (string $host) use (&$readableSites): bool {
            $site = $this->siteOfHost($host);
            return $readableSites[$site?->getNodeName()->value ?? ''] ??= $this->canReadSite($site);
        }));
    }

    public function canReadHost(string $host): bool
    {
        return $this->readableHosts([$host]) !== [];
    }

    /**
     * Who may read the site node in at least one dimension may. A site that does not exist cannot be checked, so it is
     * for administrators only.
     */
    private function canReadSite(?Site $site): bool
    {
        $roles = $this->securityContext->getRoles();
        $exists = false;
        foreach ($site === null ? [] : $this->siteNodes($site) as $siteNode) {
            if ($this->authorizationService->getNodePermissions($siteNode, $roles)->read) {
                return true;
            }
            $exists = true;
        }
        return !$exists && $this->userService->currentUserIsAdministrator();
    }

    /**
     * @return iterable<Node> the site node in each dimension that has it, hidden or not
     */
    private function siteNodes(Site $site): iterable
    {
        $contentRepository = $this->contentRepositoryRegistry->get($site->getConfiguration()->contentRepositoryId);
        // denies access if the user may not read the live workspace
        $contentGraph = $contentRepository->getContentGraph(WorkspaceName::forLive());
        $sitesRoot = $contentGraph->findRootNodeAggregateByType(NodeTypeNameFactory::forSites());
        if ($sitesRoot === null) {
            return;
        }
        foreach ($contentRepository->getVariationGraph()->getDimensionSpacePoints() as $dimensionSpacePoint) {
            $siteNode = $contentGraph->getSubgraph($dimensionSpacePoint, VisibilityConstraints::createEmpty())
                ->findNodeByPath($site->getNodeName()->toNodeName(), $sitesRoot->nodeAggregateId);
            if ($siteNode !== null) {
                yield $siteNode;
            }
        }
    }
}
