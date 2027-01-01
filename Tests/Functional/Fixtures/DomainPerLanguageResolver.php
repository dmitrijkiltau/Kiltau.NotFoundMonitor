<?php

declare(strict_types=1);

namespace Kiltau\NotFoundMonitor\Tests\Functional\Fixtures;

use Neos\ContentRepository\Core\DimensionSpace\DimensionSpacePoint;
use Neos\Flow\Annotations as Flow;
use Neos\Flow\Mvc\Routing\Dto\UriConstraints;
use Neos\Neos\Domain\Model\Site;
use Neos\Neos\FrontendRouting\DimensionResolution\DimensionResolverInterface;
use Neos\Neos\FrontendRouting\DimensionResolution\RequestToDimensionSpacePointContext;
use Neos\Neos\FrontendRouting\Projection\DocumentNodeInfo;

/**
 * German is on a domain of its own, English on "a.nfm.test"
 */
#[Flow\Proxy(false)]
final class DomainPerLanguageResolver implements DimensionResolverInterface
{
    public function fromRequestToDimensionSpacePoint(RequestToDimensionSpacePointContext $context): RequestToDimensionSpacePointContext
    {
        return $context;
    }

    public function fromDimensionSpacePointToUriConstraints(
        DimensionSpacePoint $filteredDimensionSpacePoint,
        DocumentNodeInfo $targetNodeInfo,
        Site $targetSite,
        UriConstraints $uriConstraints,
    ): UriConstraints {
        return $uriConstraints->withHost($filteredDimensionSpacePoint->coordinates['language'] === 'de' ? 'de.nfm.test' : 'a.nfm.test');
    }
}
