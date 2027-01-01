<?php

declare(strict_types=1);

namespace Kiltau\NotFoundMonitor\Service;

use Kiltau\NotFoundMonitor\Domain\Page;
use Neos\ContentRepository\Core\ContentRepository;
use Neos\ContentRepository\Core\DimensionSpace\DimensionSpacePoint;
use Neos\ContentRepository\Core\Projection\ContentGraph\Filter\FindChildNodesFilter;
use Neos\ContentRepository\Core\Projection\ContentGraph\Filter\FindSubtreeFilter;
use Neos\ContentRepository\Core\Projection\ContentGraph\Subtree;
use Neos\ContentRepository\Core\SharedModel\Workspace\WorkspaceName;
use Neos\ContentRepositoryRegistry\ContentRepositoryRegistry;
use Neos\Flow\Annotations as Flow;
use Neos\Flow\Mvc\ActionRequest;
use Neos\Flow\Security\Context;
use Neos\Neos\Domain\Model\Site;
use Neos\Neos\Domain\Repository\DomainRepository;
use Neos\Neos\Domain\Repository\SiteRepository;
use Neos\Neos\Domain\Service\NodeTypeNameFactory;
use Neos\Neos\Domain\SubtreeTagging\NeosVisibilityConstraints;
use Neos\ContentRepository\Core\SharedModel\Node\NodeAddress;
use Neos\Neos\FrontendRouting\NodeUriBuilder;
use Neos\Neos\FrontendRouting\NodeUriBuilderFactory;
use Neos\Neos\FrontendRouting\SiteDetection\SiteDetectionResult;
use Neos\Neos\Security\Authorization\ContentRepositoryAuthorizationService;
use Neos\Neos\Domain\NodeLabel\NodeLabelGeneratorInterface;

/**
 * The pages of the live site that can be the target of a redirect
 */
#[Flow\Scope('singleton')]
class PageIndex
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
    protected NodeUriBuilderFactory $nodeUriBuilderFactory;

    #[Flow\Inject]
    protected NodeLabelGeneratorInterface $nodeLabelGenerator;

    /**
     * @var array<string,array<string,list<Page>>> by host
     */
    private array $pages = [];

    /**
     * The pages of the site that answers the host, as far as the current user may read them
     *
     * @return array<string,list<Page>> by dimension space point hash, the default one first
     */
    public function forHost(string $host, ActionRequest $request): array
    {
        return $this->pages[$host] ??= $this->collect($host, $request);
    }

    /**
     * @return array<string,list<Page>>
     */
    private function collect(string $host, ActionRequest $request): array
    {
        // the same choice as the site detection of Neos
        $site = $this->domainRepository->findOneByHost($host, true)?->getSite()
            ?? $this->siteRepository->findFirstOnline();
        if (!$site instanceof Site) {
            return [];
        }
        $contentRepository = $this->contentRepositoryRegistry->get($site->getConfiguration()->contentRepositoryId);
        $dimensionSpacePoints = [$site->getConfiguration()->defaultDimensionSpacePoint];
        foreach ($contentRepository->getVariationGraph()->getDimensionSpacePoints() as $dimensionSpacePoint) {
            $dimensionSpacePoints[] = $dimensionSpacePoint;
        }

        $uriBuilder = $this->nodeUriBuilderFactory->forActionRequest($this->requestOn($host, $site, $request));
        $languages = [];
        foreach ($dimensionSpacePoints as $dimensionSpacePoint) {
            $languages[$dimensionSpacePoint->hash] ??= $this->pagesOf($contentRepository, $dimensionSpacePoint, $site, $host, $uriBuilder);
        }
        return $languages;
    }

    /**
     * The request as if it were made on the recorded host, so the links are the ones of that host. Built for the
     * request of the editor, who may be on another site, Neos would add the primary domain of the site to them.
     */
    private function requestOn(string $host, Site $site, ActionRequest $request): ActionRequest
    {
        $httpRequest = $request->getHttpRequest();
        return ActionRequest::fromHttpRequest(
            SiteDetectionResult::create($site->getNodeName(), $site->getConfiguration()->contentRepositoryId)
                ->storeInRequest($httpRequest->withUri($httpRequest->getUri()->withHost($host), true))
        );
    }

    /**
     * @return list<Page>
     */
    private function pagesOf(
        ContentRepository $contentRepository,
        DimensionSpacePoint $dimensionSpacePoint,
        Site $site,
        string $host,
        NodeUriBuilder $uriBuilder,
    ): array {
        // hidden, deleted and protected pages are left out, together with everything below them
        $constraints = $this->authorizationService
            ->getVisibilityConstraints($contentRepository->id, $this->securityContext->getRoles())
            ->merge(NeosVisibilityConstraints::excludeDisabled());
        $subgraph = $contentRepository->getContentGraph(WorkspaceName::forLive())->getSubgraph($dimensionSpacePoint, $constraints);

        $sitesRoot = $subgraph->findRootNodeByType(NodeTypeNameFactory::forSites());
        if ($sitesRoot === null) {
            return [];
        }
        foreach ($subgraph->findChildNodes($sitesRoot->aggregateId, FindChildNodesFilter::create()) as $siteNode) {
            if ($siteNode->name?->value !== $site->getNodeName()->value) {
                continue;
            }
            $subtree = $subgraph->findSubtree(
                $siteNode->aggregateId,
                FindSubtreeFilter::create(nodeTypes: NodeTypeNameFactory::NAME_DOCUMENT),
            );
            $pages = [];
            if ($subtree !== null) {
                $this->addPages($contentRepository, $subtree, [], $host, $uriBuilder, $pages);
            }
            return $pages;
        }
        return [];
    }

    /**
     * @param list<string> $segments
     * @param list<Page> $pages
     */
    private function addPages(
        ContentRepository $contentRepository,
        Subtree $subtree,
        array $segments,
        string $host,
        NodeUriBuilder $uriBuilder,
        array &$pages,
    ): void {
        $node = $subtree->node;
        $options = $contentRepository->getNodeTypeManager()->getNodeType($node->nodeTypeName)?->getOptions();
        if (($options['notFoundMonitor']['suggest'] ?? true) !== false) {
            $uri = $uriBuilder->uriFor(NodeAddress::fromNode($node));
            $pages[] = new Page(
                $segments,
                trim(html_entity_decode(strip_tags($this->nodeLabelGenerator->getLabel($node)), ENT_QUOTES | ENT_HTML5)),
                in_array($uri->getHost(), ['', $host], true) ? '/' . ltrim($uri->getPath(), '/') : (string)$uri,
            );
        }
        foreach ($subtree->children as $child) {
            $segment = $child->node->getProperty('uriPathSegment');
            $this->addPages(
                $contentRepository,
                $child,
                is_string($segment) && $segment !== '' ? [...$segments, $segment] : $segments,
                $host,
                $uriBuilder,
                $pages,
            );
        }
    }
}
