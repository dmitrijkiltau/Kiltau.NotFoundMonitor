<?php

declare(strict_types=1);

namespace Kiltau\NotFoundMonitor\Tests\Functional\Fixtures;

use Neos\ContentRepository\Core\NodeType\NodeTypeManager;
use Neos\ContentRepository\Core\SharedModel\ContentRepository\ContentRepositoryId;
use Neos\ContentRepositoryRegistry\Factory\NodeTypeManager\NodeTypeManagerFactoryInterface;

/**
 * The node types of the test repository, independent of those of the installation
 */
class NodeTypeManagerFactory implements NodeTypeManagerFactoryInterface
{
    public const string PAGE = 'Kiltau.NotFoundMonitor:Test.Page';

    public function build(ContentRepositoryId $contentRepositoryId, array $options): NodeTypeManager
    {
        $string = ['type' => 'string'];
        return NodeTypeManager::createFromArrayConfiguration([
            'Neos.ContentRepository:Root' => [],
            'Neos.Neos:Sites' => ['superTypes' => ['Neos.ContentRepository:Root' => true]],
            'Neos.Neos:Document' => ['properties' => ['title' => $string, 'uriPathSegment' => $string]],
            'Neos.Neos:Site' => ['superTypes' => ['Neos.Neos:Document' => true]],
            self::PAGE => ['superTypes' => ['Neos.Neos:Document' => true]],
        ]);
    }
}
