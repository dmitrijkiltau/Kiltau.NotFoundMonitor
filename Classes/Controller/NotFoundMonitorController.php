<?php

declare(strict_types=1);

namespace Kiltau\NotFoundMonitor\Controller;

use Kiltau\NotFoundMonitor\Domain\RecordedRequest;
use Kiltau\NotFoundMonitor\Domain\Status;
use Kiltau\NotFoundMonitor\Domain\Suggester;
use Kiltau\NotFoundMonitor\Service\PageIndex;
use Kiltau\NotFoundMonitor\Service\Redirects;
use Kiltau\NotFoundMonitor\Service\RequestStore;
use Kiltau\NotFoundMonitor\Service\SiteAccess;
use Neos\Flow\Annotations as Flow;
use Neos\Flow\Security\Authorization\PrivilegeManagerInterface;
use Neos\Fusion\View\FusionView;
use Neos\Neos\Controller\Module\AbstractModuleController;
use Neos\Neos\Domain\Service\UserService;

/**
 * Lists the addresses that led nowhere and creates redirects for them
 */
#[Flow\Scope('singleton')]
class NotFoundMonitorController extends AbstractModuleController
{
    private const int PAGE_SIZE = 50;

    /** the value of the status filter that lists every address */
    private const string ALL = 'all';

    private const string MANAGE_PRIVILEGE = 'Kiltau.NotFoundMonitor:Manage';

    protected $defaultViewObjectName = FusionView::class;

    #[Flow\Inject]
    protected RequestStore $requests;

    #[Flow\Inject]
    protected Redirects $redirects;

    #[Flow\Inject]
    protected PageIndex $pageIndex;

    #[Flow\Inject]
    protected SiteAccess $siteAccess;

    #[Flow\Inject]
    protected UserService $userService;

    #[Flow\Inject]
    protected PrivilegeManagerInterface $privilegeManager;

    /**
     * @param string $status open, redirected, ignored or all
     * @param string $host empty for all
     * @param string $text part of the path or the referrer
     * @param string $referrer with, without or empty for both
     */
    public function indexAction(string $status = 'open', string $host = '', string $text = '', string $referrer = '', int $page = 1): void
    {
        $status = $status === self::ALL || Status::tryFrom($status) !== null ? $status : Status::Open->value;
        // entries of sites the user may not read are left out of everything
        $hosts = $this->siteAccess->readableHosts($this->requests->hosts());
        $host = in_array($host, $hosts, true) ? $host : '';
        $text = trim($text);
        $referrer = in_array($referrer, ['with', 'without'], true) ? $referrer : '';

        $statusFilter = Status::tryFrom($status);
        $hostFilter = $host === '' ? null : $host;
        $referrerFilter = $referrer === '' ? null : $referrer === 'with';
        $filter = [$hosts, $statusFilter, $hostFilter, $text, $referrerFilter];
        $count = $this->requests->count(...$filter);
        $pageCount = max(1, (int)ceil($count / self::PAGE_SIZE));
        $page = min(max(1, $page), $pageCount);

        // what each choice would list, with the other filters as they are
        $byStatus = $this->requests->countByStatus($hosts, $hostFilter, $text, $referrerFilter);
        $statusCounts = [self::ALL => array_sum($byStatus)];
        foreach (Status::cases() as $case) {
            $statusCounts[$case->value] = $byStatus[$case->value] ?? 0;
        }
        $byHost = $this->requests->countByHost($hosts, $statusFilter, $text, $referrerFilter);
        $byReferrer = $this->requests->countByReferrer($hosts, $statusFilter, $hostFilter, $text);

        $this->view->assignMultiple([
            'statusCounts' => $statusCounts,
            'hostCounts' => ['' => array_sum($byHost)]
                + array_map(static fn (string $name) => $byHost[$name] ?? 0, array_combine($hosts, $hosts)),
            'referrerCounts' => ['' => array_sum($byReferrer)] + $byReferrer,
            'requests' => array_map(
                $this->row(...),
                $this->requests->find(...$filter, limit: self::PAGE_SIZE, offset: ($page - 1) * self::PAGE_SIZE)
            ),
            'status' => $status,
            'host' => $host,
            'hosts' => $hosts,
            'text' => $text,
            'referrer' => $referrer,
            'page' => $page,
            'pageCount' => $pageCount,
            'count' => $count,
            'canManage' => $this->canManage(),
        ]);
    }

    /**
     * The form of one address, loaded by htmx
     */
    public function formAction(string $hash): void
    {
        $this->assertCanManage();
        $recorded = $this->recorded($hash);
        $languages = array_values($this->pageIndex->forHost($recorded->host, $this->request));
        $targets = [];
        foreach ($languages as $pages) {
            foreach ($pages as $page) {
                $targets[$page->uri] = $page->title;
            }
        }
        ksort($targets);

        $this->view->assignMultiple([
            'hash' => $recorded->hash,
            'suggestion' => $this->suggestion($recorded),
            'targets' => $targets,
        ]);
    }

    public function createRedirectAction(string $hash, string $target = '', int $statusCode = 301): void
    {
        $this->assertPost();
        $this->assertCanManage();
        $result = $this->redirects->create(
            $this->recorded($hash),
            $target,
            $statusCode,
            $this->userService->getCurrentUser()?->getLabel(),
        );
        if ($result === 'created') {
            // beside the form, which disappears with its row
            $this->response->setHttpHeader('HX-Retarget', '#ui-message');
            $this->response->setHttpHeader('HX-Trigger', 'notFoundChanged');
        }
        $this->view->assign('result', $result);
    }

    public function ignoreAction(string $hash): void
    {
        $this->assertPost();
        $this->assertCanManage();
        $this->requests->setStatus($this->recorded($hash)->hash, Status::Ignored);
        $this->response->setHttpHeader('HX-Trigger', 'notFoundChanged');
        $this->view->assign('result', 'ignored');
    }

    public function deleteAction(string $hash): void
    {
        $this->assertPost();
        $this->assertCanManage();
        $this->requests->delete($this->recorded($hash)->hash);
        $this->response->setHttpHeader('HX-Trigger', 'notFoundChanged');
        $this->view->assign('result', 'deleted');
    }

    /**
     * @return array<string,mixed>
     */
    private function row(RecordedRequest $recorded): array
    {
        $canRedirect = $this->redirects->canRedirect($recorded);
        return [
            'hash' => $recorded->hash,
            'host' => $recorded->host,
            'path' => '/' . $recorded->path,
            'hits' => $recorded->hits,
            'lastSeen' => $recorded->lastSeen
                ->setTimezone(new \DateTimeZone(date_default_timezone_get()))
                ->format('Y-m-d H:i'),
            'referrer' => $recorded->referrer,
            'status' => $recorded->status->value,
            'canRedirect' => $canRedirect,
            'suggestion' => $canRedirect && $recorded->status === Status::Open ? $this->suggestion($recorded) : null,
        ];
    }

    /**
     * @return string|null the address of the page the path most likely meant
     */
    private function suggestion(RecordedRequest $recorded): ?string
    {
        [$pages, $segments] = Suggester::inLanguageOf(
            $recorded->path,
            array_values($this->pageIndex->forHost($recorded->host, $this->request)),
        );
        $suggestion = Suggester::suggest($segments, $pages)?->uri;
        // the page of this address exists again
        return $suggestion === '/' . $recorded->path ? null : $suggestion;
    }

    /**
     * Not found as well if it is of a site the user may not read
     */
    private function recorded(string $hash): RecordedRequest
    {
        $recorded = $this->requests->get($hash);
        if ($recorded === null || !$this->siteAccess->canReadHost($recorded->host)) {
            $this->throwStatus(404);
        }
        return $recorded;
    }

    private function canManage(): bool
    {
        return $this->privilegeManager->isPrivilegeTargetGranted(self::MANAGE_PRIVILEGE);
    }

    /**
     * The method privilege alone denies nothing: Neos grants every controller action to everybody
     */
    private function assertCanManage(): void
    {
        if (!$this->canManage()) {
            $this->throwStatus(403);
        }
    }

    private function assertPost(): void
    {
        // Flow protects only unsafe methods against CSRF
        if ($this->request->getHttpRequest()->getMethod() !== 'POST') {
            $this->throwStatus(405);
        }
    }
}
