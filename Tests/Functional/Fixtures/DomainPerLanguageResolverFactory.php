<?php

declare(strict_types=1);

namespace Kiltau\NotFoundMonitor\Tests\Functional\Fixtures;

use Neos\ContentRepository\Core\SharedModel\ContentRepository\ContentRepositoryId;
use Neos\Neos\Domain\Model\SiteConfiguration;
use Neos\Neos\FrontendRouting\DimensionResolution\DimensionResolverFactoryInterface;
use Neos\Neos\FrontendRouting\DimensionResolution\DimensionResolverInterface;

class DomainPerLanguageResolverFactory implements DimensionResolverFactoryInterface
{
    public function create(ContentRepositoryId $contentRepositoryId, SiteConfiguration $siteConfiguration): DimensionResolverInterface
    {
        return new DomainPerLanguageResolver();
    }
}
