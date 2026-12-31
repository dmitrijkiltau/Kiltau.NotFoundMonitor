<?php

declare(strict_types=1);

namespace Kiltau\NotFoundMonitor\Domain;

/**
 * An address that led nowhere
 */
final readonly class RecordedRequest
{
    public function __construct(
        public string $hash,
        public string $host,
        public string $path,
        public int $hits,
        public \DateTimeImmutable $firstSeen,
        public \DateTimeImmutable $lastSeen,
        public string $referrer,
        public Status $status,
    ) {
    }
}
