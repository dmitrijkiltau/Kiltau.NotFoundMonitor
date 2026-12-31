<?php

declare(strict_types=1);

namespace Kiltau\NotFoundMonitor\Domain;

/**
 * A page of the live site in one language, as a possible target
 */
final readonly class Page
{
    /**
     * @param list<string> $segments the URI path segments from below the site, none for the homepage
     * @param string $uri the path of its address, or the whole address if it is on another host
     */
    public function __construct(
        public array $segments,
        public string $title,
        public string $uri,
    ) {
    }
}
