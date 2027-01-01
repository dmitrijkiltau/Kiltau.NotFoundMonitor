<?php

declare(strict_types=1);

namespace Kiltau\NotFoundMonitor\Tests\Functional;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use GuzzleHttp\Psr7\ServerRequest;
use Kiltau\NotFoundMonitor\Domain\Page;
use Kiltau\NotFoundMonitor\Domain\Suggester;
use Kiltau\NotFoundMonitor\Service\PageIndex;
use Kiltau\NotFoundMonitor\Service\SiteAccess;
use Kiltau\NotFoundMonitor\Tests\Functional\Fixtures\DomainPerLanguageResolverFactory;
use Kiltau\NotFoundMonitor\Tests\Functional\Fixtures\NodeTypeManagerFactory;
use Neos\ContentRepository\Core\ContentRepository;
use Neos\ContentRepository\Core\DimensionSpace\DimensionSpacePoint;
use Neos\ContentRepository\Core\DimensionSpace\OriginDimensionSpacePoint;
use Neos\ContentRepository\Core\Feature\NodeCreation\Command\CreateNodeAggregateWithNode;
use Neos\ContentRepository\Core\Feature\NodeModification\Command\SetNodeProperties;
use Neos\ContentRepository\Core\Feature\NodeModification\Dto\PropertyValuesToWrite;
use Neos\ContentRepository\Core\Feature\NodeVariation\Command\CreateNodeVariant;
use Neos\ContentRepository\Core\Feature\RootNodeCreation\Command\CreateRootNodeAggregateWithNode;
use Neos\ContentRepository\Core\Feature\SubtreeTagging\Command\TagSubtree;
use Neos\ContentRepository\Core\Feature\SubtreeTagging\Dto\SubtreeTag;
use Neos\ContentRepository\Core\Feature\WorkspaceCreation\Command\CreateRootWorkspace;
use Neos\ContentRepository\Core\NodeType\NodeTypeName;
use Neos\ContentRepository\Core\Service\ContentRepositoryMaintainerFactory;
use Neos\ContentRepository\Core\SharedModel\ContentRepository\ContentRepositoryId;
use Neos\ContentRepository\Core\SharedModel\Node\NodeAggregateId;
use Neos\ContentRepository\Core\SharedModel\Node\NodeName;
use Neos\ContentRepository\Core\SharedModel\Node\NodeVariantSelectionStrategy;
use Neos\ContentRepository\Core\SharedModel\Workspace\ContentStreamId;
use Neos\ContentRepository\Core\SharedModel\Workspace\WorkspaceName;
use Neos\ContentRepositoryRegistry\ContentRepositoryRegistry;
use Neos\ContentRepositoryRegistry\Factory\AuthProvider\StaticAuthProviderFactory;
use Neos\Flow\Configuration\ConfigurationManager;
use Neos\Flow\Core\Booting\Scripts;
use Neos\Flow\Mvc\ActionRequest;
use Neos\Flow\Mvc\Routing\RouterCachingService;
use Neos\Flow\Persistence\PersistenceManagerInterface;
use Neos\Flow\Security\Authorization\PrivilegeManagerInterface;
use Neos\Flow\Security\Policy\PolicyService;
use Neos\Flow\Tests\FunctionalTestCase;
use Neos\Neos\Domain\Model\Domain;
use Neos\Neos\Domain\Model\Site;
use Neos\Neos\Domain\Repository\DomainRepository;
use Neos\Neos\Domain\Repository\SiteRepository;
use Neos\Neos\Domain\Service\NodeTypeNameFactory;
use Neos\Neos\Domain\Service\UserService;
use Neos\Neos\FrontendRouting\DimensionResolution\Resolver\AutoUriPathResolverFactory;
use Neos\Neos\FrontendRouting\FrontendNodeRoutePartHandlerInterface;
use Neos\Neos\FrontendRouting\Projection\DocumentUriPathProjectionFactory;
use Neos\Neos\FrontendRouting\SiteDetection\SiteDetectionResult;
use Neos\Neos\Security\Authorization\ContentRepositoryAuthorizationService;
use Neos\Neos\Domain\Repository\WorkspaceMetadataAndRoleRepository;
use Neos\Neos\Security\Authorization\Privilege\SubtreeTagPrivilegeSubject;
use Neos\Utility\ObjectAccess;

/**
 * The hosts a user may see the entries of, and the addresses offered as targets, when the installation has several sites. Site A has the domains "a.nfm.test" (the
 * primary one) and "www.a.nfm.test" and a page "about", site B has the domain "b.nfm.test". Both are in the languages
 * "en" and "de".
 */
class SitesTest extends FunctionalTestCase
{
    private ContentRepository $contentRepository;

    /** @var array<string,mixed> */
    private array $originalSettings;

    /** @var array<string,Site> */
    private array $sites = [];

    /** @var array<string,object> */
    private array $originalServices = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        // an aborted run leaves tables without a migration history, which the migrations fail on
        (new SchemaTool(self::$bootstrap->getObjectManager()->get(EntityManagerInterface::class)))->dropDatabase();
        // sites and domains are stored in tables that only the migrations create
        $settings = self::$bootstrap->getObjectManager()->get(ConfigurationManager::class)
            ->getConfiguration(ConfigurationManager::CONFIGURATION_TYPE_SETTINGS, 'Neos.Flow');
        Scripts::executeCommand('neos.flow:doctrine:migrate', $settings, false);
    }

    protected function setUp(): void
    {
        parent::setUp();
        // the route of the frontend, which the links to pages are built with
        $route = $this->registerRoute('frontend', '{node}', [
            '@package' => 'Neos.Neos',
            '@controller' => 'Frontend\Node',
            '@action' => 'show',
            '@format' => 'html',
        ], true);
        $routeParts = ['node' => ['handler' => FrontendNodeRoutePartHandlerInterface::class]];
        $route->setRoutePartsConfiguration($routeParts);
        $this->securityContext->setRequest(ActionRequest::fromHttpRequest(new ServerRequest('GET', 'http://localhost/')));
        $this->objectManager->get(RouterCachingService::class)->flushCaches();
        $pageIndex = $this->objectManager->get(PageIndex::class);
        ObjectAccess::setProperty($pageIndex, 'pages', [], true);

        $this->setUpContentRepository();
        $this->deleteSites();
        $this->createSite('nfm-a', ['a.nfm.test', 'www.a.nfm.test']);
        $this->createSite('nfm-b', ['b.nfm.test']);
        $this->createContent();
    }

    protected function tearDown(): void
    {
        foreach ($this->originalServices as $property => $service) {
            $this->replaceService($property, $service);
        }
        $this->deleteSites();
        $registry = $this->objectManager->get(ContentRepositoryRegistry::class);
        $registry->injectSettings($this->originalSettings);
        $registry->resetFactoryInstance($this->contentRepository->id);
        $this->tearDownWithoutDroppingTheDatabase();
    }

    public function testOffersPathsForAnotherDomainOfASiteWhileTheEditorIsOnAnotherSite(): void
    {
        $addresses = $this->addresses('www.a.nfm.test', editorOn: 'b.nfm.test', siteOfTheEditor: 'nfm-b');

        self::assertSame(['/', '/en/about.html', '/de/', '/de/about.html'], $addresses);
    }

    public function testSuggestsThePageInTheLanguageOfThePath(): void
    {
        $languages = $this->pages('www.a.nfm.test', editorOn: 'b.nfm.test', siteOfTheEditor: 'nfm-b');

        [$pages, $segments] = Suggester::inLanguageOf('de/abot.html', array_values($languages));

        self::assertSame('/de/about.html', Suggester::suggest($segments, $pages)?->uri);
    }

    public function testKeepsTheDomainOfALanguageThatHasItsOwn(): void
    {
        $this->useDomainPerLanguage('nfm-a');

        $addresses = $this->addresses('a.nfm.test', editorOn: 'b.nfm.test', siteOfTheEditor: 'nfm-b');

        self::assertSame(['/', '/about', 'http://de.nfm.test/', 'http://de.nfm.test/about'], $addresses);
    }

    public function testKeepsTheDomainOfALanguageWhileTheEditorIsOnThatDomain(): void
    {
        $this->useDomainPerLanguage('nfm-a');

        $addresses = $this->addresses('a.nfm.test', editorOn: 'de.nfm.test', siteOfTheEditor: 'nfm-a');

        self::assertSame(['/', '/about', 'http://de.nfm.test/', 'http://de.nfm.test/about'], $addresses);
    }

    public function testShowsTheHostsOfTheSitesTheUserMayRead(): void
    {
        $this->restrictSite('site-b');

        $hosts = $this->objectManager->get(SiteAccess::class)
            ->readableHosts(['a.nfm.test', 'b.nfm.test', 'www.a.nfm.test']);

        self::assertSame(['a.nfm.test', 'www.a.nfm.test'], $hosts);
    }

    public function testShowsASiteWithoutANodeToAdministratorsOnly(): void
    {
        $this->createSite('nfm-c', ['c.nfm.test']);
        $siteAccess = $this->objectManager->get(SiteAccess::class);

        $this->restrictSite('site-b', administrator: false);
        self::assertFalse($siteAccess->canReadHost('c.nfm.test'));

        $this->replaceService('userService', $this->createConfiguredStub(UserService::class, ['currentUserIsAdministrator' => true]));
        self::assertTrue($siteAccess->canReadHost('c.nfm.test'));
    }

    /**
     * Nobody may read what is tagged as restricted. Stands in for the privileges of the installation and for who is
     * logged in.
     */
    private function restrictSite(string $site, bool $administrator = false): void
    {
        $this->contentRepository->handle(TagSubtree::create(
            WorkspaceName::forLive(),
            NodeAggregateId::fromString($site),
            DimensionSpacePoint::fromArray(['language' => 'en']),
            NodeVariantSelectionStrategy::STRATEGY_ALL_VARIANTS,
            SubtreeTag::fromString('restricted'),
        ));
        $privilegeManager = $this->createStub(PrivilegeManagerInterface::class);
        $privilegeManager->method('isGrantedForRoles')->willReturnCallback(
            static fn (array $roles, string $type, SubtreeTagPrivilegeSubject $subject) => !$subject->subTreeTags->contain(
                SubtreeTag::fromString('restricted')
            )
        );
        $userService = $this->createStub(UserService::class);
        $userService->method('currentUserIsAdministrator')->willReturn($administrator);

        $this->replaceService('authorizationService', new ContentRepositoryAuthorizationService(
            $this->objectManager->get(WorkspaceMetadataAndRoleRepository::class),
            $this->objectManager->get(PolicyService::class),
            $privilegeManager,
        ));
        $this->replaceService('userService', $userService);
    }

    private function replaceService(string $property, object $service): void
    {
        $siteAccess = $this->objectManager->get(SiteAccess::class);
        $this->originalServices[$property] ??= ObjectAccess::getProperty($siteAccess, $property, true);
        ObjectAccess::setProperty($siteAccess, $property, $service, true);
    }

    /**
     * @return array<string,list<Page>>
     */
    private function pages(string $recordedHost, string $editorOn, string $siteOfTheEditor): array
    {
        // as the module gets it: the site detection has noted the site of the domain the editor is on
        $request = SiteDetectionResult::create(
            $this->sites[$siteOfTheEditor]->getNodeName(),
            $this->contentRepository->id,
        )->storeInRequest(new ServerRequest('GET', 'http://' . $editorOn . '/neos/management/notFoundMonitor'));

        return $this->objectManager->get(PageIndex::class)->forHost($recordedHost, ActionRequest::fromHttpRequest($request));
    }

    /**
     * @return list<string> the English ones first
     */
    private function addresses(string $recordedHost, string $editorOn, string $siteOfTheEditor): array
    {
        $addresses = [];
        foreach ($this->pages($recordedHost, $editorOn, $siteOfTheEditor) as $pages) {
            foreach ($pages as $page) {
                $addresses[] = $page->uri;
            }
        }
        return $addresses;
    }

    private function useDomainPerLanguage(string $site): void
    {
        $this->configure($this->sites[$site], DomainPerLanguageResolverFactory::class, '');
    }

    private function configure(Site $site, string $resolverFactory, string $uriPathSuffix): void
    {
        // not the configuration of the installation
        $this->inject($site, 'sitesConfiguration', ['*' => [
            'contentRepository' => 'nfm_test',
            'uriPathSuffix' => $uriPathSuffix,
            'contentDimensions' => [
                'resolver' => ['factoryClassName' => $resolverFactory],
                'defaultDimensionSpacePoint' => ['language' => 'en'],
            ],
        ]]);
    }

    /**
     * @param non-empty-list<string> $hostnames the primary one first
     */
    private function createSite(string $nodeName, array $hostnames): void
    {
        $site = new Site($nodeName);
        $site->setName($nodeName);
        $site->setSiteResourcesPackageKey('Kiltau.NotFoundMonitor');
        $site->setState(Site::STATE_ONLINE);
        $this->configure($site, AutoUriPathResolverFactory::class, '.html');
        $this->objectManager->get(SiteRepository::class)->add($site);
        foreach ($hostnames as $index => $hostname) {
            $domain = new Domain();
            $domain->setHostname($hostname);
            $domain->setSite($site);
            if ($index === 0) {
                $site->setPrimaryDomain($domain);
            }
            $this->objectManager->get(DomainRepository::class)->add($domain);
        }
        $this->objectManager->get(PersistenceManagerInterface::class)->persistAll();
        $this->sites[$nodeName] = $site;
    }

    private function deleteSites(): void
    {
        $connection = $this->objectManager->get(Connection::class);
        $ids = "SELECT persistence_object_identifier FROM neos_neos_domain_model_site WHERE nodename IN ('nfm-a', 'nfm-b', 'nfm-c')";
        $connection->executeStatement("UPDATE neos_neos_domain_model_site SET primarydomain = NULL WHERE nodename IN ('nfm-a', 'nfm-b', 'nfm-c')");
        $connection->executeStatement('DELETE FROM neos_neos_domain_model_domain WHERE site IN (SELECT * FROM (' . $ids . ') AS ids)');
        $connection->executeStatement("DELETE FROM neos_neos_domain_model_site WHERE nodename IN ('nfm-a', 'nfm-b', 'nfm-c')");
        $this->objectManager->get(PersistenceManagerInterface::class)->clearState();
        $this->sites = [];
    }

    private function setUpContentRepository(): void
    {
        $registry = $this->objectManager->get(ContentRepositoryRegistry::class);
        $this->originalSettings = $this->objectManager->get(ConfigurationManager::class)
            ->getConfiguration(ConfigurationManager::CONFIGURATION_TYPE_SETTINGS, 'Neos.ContentRepositoryRegistry');
        $id = ContentRepositoryId::fromString('nfm_test');

        $repository = $this->originalSettings['presets']['default'];
        // only what building links needs takes part, so the tests run the same everywhere
        $repository['projections'] = [
            'Neos.Neos:DocumentUriPathProjection' => ['factoryObjectName' => DocumentUriPathProjectionFactory::class],
        ];
        $repository['commandHooks'] = [];
        $repository['contentGraphProjection']['catchUpHooks'] = [];
        $repository['nodeTypeManager'] = ['factoryObjectName' => NodeTypeManagerFactory::class];
        $repository['authProvider'] = ['factoryObjectName' => StaticAuthProviderFactory::class];
        $repository['contentDimensions'] = ['language' => ['values' => ['en' => [], 'de' => []]]];
        $settings = $this->originalSettings;
        $settings['contentRepositories'] = [$id->value => $repository];
        $registry->injectSettings($settings);
        $registry->resetFactoryInstance($id);

        $maintainer = $registry->buildService($id, new ContentRepositoryMaintainerFactory());
        $error = $maintainer->setUp() ?? $maintainer->prune();
        self::assertNull($error, $error?->getMessage() ?? '');
        $this->contentRepository = $registry->get($id);
    }

    private function createContent(): void
    {
        $live = WorkspaceName::forLive();
        $english = OriginDimensionSpacePoint::fromArray(['language' => 'en']);
        $german = OriginDimensionSpacePoint::fromArray(['language' => 'de']);
        $sites = NodeAggregateId::fromString('sites');
        $this->contentRepository->handle(CreateRootWorkspace::create($live, ContentStreamId::create()));
        $this->contentRepository->handle(CreateRootNodeAggregateWithNode::create($live, $sites, NodeTypeNameFactory::forSites()));

        foreach (['a', 'b'] as $site) {
            $siteId = NodeAggregateId::fromString('site-' . $site);
            $this->contentRepository->handle(CreateNodeAggregateWithNode::create(
                $live,
                $siteId,
                NodeTypeName::fromString('Neos.Neos:Site'),
                $english,
                $sites,
                initialPropertyValues: PropertyValuesToWrite::fromArray(['title' => 'Home ' . $site]),
            )->withNodeName(NodeName::fromString('nfm-' . $site)));
            $this->contentRepository->handle(CreateNodeVariant::create($live, $siteId, $english, $german));
        }

        $about = NodeAggregateId::fromString('about');
        $this->contentRepository->handle(CreateNodeAggregateWithNode::create(
            $live,
            $about,
            NodeTypeName::fromString(NodeTypeManagerFactory::PAGE),
            $english,
            NodeAggregateId::fromString('site-a'),
            initialPropertyValues: PropertyValuesToWrite::fromArray(['title' => 'About', 'uriPathSegment' => 'about']),
        ));
        $this->contentRepository->handle(CreateNodeVariant::create($live, $about, $english, $german));
        $this->contentRepository->handle(SetNodeProperties::create(
            $live,
            $about,
            $german,
            PropertyValuesToWrite::fromArray(['title' => 'Über uns']),
        ));
    }

    /**
     * Flow drops the whole database after each test if a "path" is set, which is meant for SQLite. The tables of the
     * migrations would have to be created again every time.
     */
    private function tearDownWithoutDroppingTheDatabase(): void
    {
        $persistenceManager = $this->objectManager->get(PersistenceManagerInterface::class);
        $settings = ObjectAccess::getProperty($persistenceManager, 'settings', true);
        $withoutPath = $settings;
        $withoutPath['backendOptions']['path'] = null;
        ObjectAccess::setProperty($persistenceManager, 'settings', $withoutPath, true);
        try {
            parent::tearDown();
        } finally {
            ObjectAccess::setProperty($persistenceManager, 'settings', $settings, true);
        }
    }
}
