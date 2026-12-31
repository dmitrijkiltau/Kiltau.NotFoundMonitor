<?php

declare(strict_types=1);

namespace Kiltau\NotFoundMonitor\Domain;

/**
 * Paths that are not worth recording, such as the probes of bots
 */
final class IgnoreRules
{
    /**
     * @param list<string> $patterns shell patterns. One with a slash is compared with the whole path,
     *                               one without with every segment of it
     */
    public function __construct(
        private readonly array $patterns,
    ) {
    }

    public function matches(string $path): bool
    {
        $path = strtolower(rawurldecode($path));
        $segments = explode('/', $path);
        foreach ($this->patterns as $pattern) {
            $pattern = strtolower(trim($pattern, '/'));
            foreach (str_contains($pattern, '/') ? [$path] : $segments as $subject) {
                if (fnmatch($pattern, $subject)) {
                    return true;
                }
            }
        }
        return false;
    }
}
