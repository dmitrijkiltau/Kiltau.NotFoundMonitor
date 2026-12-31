<?php

declare(strict_types=1);

namespace Kiltau\NotFoundMonitor\Domain;

/**
 * What may become a redirect
 */
final class RedirectRules
{
    /** as long as the column of the redirect storage */
    private const int MAXIMUM_TARGET_LENGTH = 500;

    /**
     * @param string $pattern the validation of Neos.RedirectHandler
     */
    public static function isSourceAllowed(string $path, string $pattern): bool
    {
        return preg_match($pattern, $path) === 1;
    }

    /**
     * A target is a path on the same host or a whole web address
     *
     * @return string|null the target as redirects store it, empty for the homepage, NULL if it cannot be used
     */
    public static function target(string $input, string $host, string $sourcePath): ?string
    {
        $input = trim($input);
        if ($input === '' || preg_match('/[\x00-\x20\x7f\\\\]/', $input) === 1) {
            return null;
        }
        if (preg_match('/^[a-z][a-z0-9+.\-]*:/i', $input) === 1) {
            $parts = parse_url($input);
            $scheme = strtolower($parts['scheme'] ?? '');
            if (($scheme !== 'http' && $scheme !== 'https') || empty($parts['host'])) {
                return null;
            }
            $target = $input;
            $isLoop = strtolower($parts['host']) === $host && trim($parts['path'] ?? '', '/') === $sourcePath;
        } else {
            $target = ltrim($input, '/');
            $isLoop = trim(substr($target, 0, strcspn($target, '?#')), '/') === $sourcePath;
        }
        return $isLoop || strlen($target) > self::MAXIMUM_TARGET_LENGTH ? null : $target;
    }
}
