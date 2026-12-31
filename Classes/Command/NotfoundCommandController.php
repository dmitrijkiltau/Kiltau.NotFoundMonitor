<?php

declare(strict_types=1);

namespace Kiltau\NotFoundMonitor\Command;

use Kiltau\NotFoundMonitor\Service\RequestStore;
use Neos\Flow\Annotations as Flow;
use Neos\Flow\Cli\CommandController;

class NotfoundCommandController extends CommandController
{
    #[Flow\Inject]
    protected RequestStore $requests;

    #[Flow\InjectConfiguration(path: 'retentionDays')]
    protected int $retentionDays;

    /**
     * Removes the addresses that were not requested for a while
     *
     * Run this daily. The number of days is the setting Kiltau.NotFoundMonitor.retentionDays.
     *
     * @param bool $quiet print nothing
     */
    public function cleanupCommand(bool $quiet = false): void
    {
        $removed = $this->requests->removeNotSeenSince(
            new \DateTimeImmutable(sprintf('-%d days', $this->retentionDays))
        );
        if (!$quiet) {
            $this->outputLine('Removed %d addresses.', [$removed]);
        }
    }
}
