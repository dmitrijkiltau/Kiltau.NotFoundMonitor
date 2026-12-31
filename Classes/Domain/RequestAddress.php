<?php

declare(strict_types=1);

namespace Kiltau\NotFoundMonitor\Domain;

/**
 * What is stored of a request. Query strings are removed, they may contain personal data.
 */
final class RequestAddress
{
    public const int MAXIMUM_LENGTH = 500;

    /**
     * Without slashes at both ends, as redirects are stored
     *
     * @param string $path percent-encoded
     * @return string|null NULL if the path is too long to be recorded
     */
    public static function path(string $path): ?string
    {
        $path = trim(substr($path, 0, strcspn($path, '?#')), '/');
        return strlen($path) > self::MAXIMUM_LENGTH ? null : $path;
    }

    /**
     * @return string|null NULL if this cannot be a host name
     */
    public static function host(string $host): ?string
    {
        $host = strtolower($host);
        return preg_match('/^[a-z0-9._\-\[\]:]{1,255}$/D', $host) === 1 ? $host : null;
    }

    /**
     * Without user, password, query string and fragment
     *
     * @return string empty if there is no web address to keep
     */
    public static function referrer(string $referrer): string
    {
        // anything else than printable ASCII is not what a browser sends
        if (preg_match('/^[\x21-\x7e]+$/D', $referrer) !== 1) {
            return '';
        }
        $parts = parse_url($referrer);
        $scheme = strtolower($parts['scheme'] ?? '');
        if (($scheme !== 'http' && $scheme !== 'https') || empty($parts['host'])) {
            return '';
        }
        $address = $scheme . '://' . $parts['host']
            . (isset($parts['port']) ? ':' . $parts['port'] : '')
            . ($parts['path'] ?? '');
        return substr($address, 0, self::MAXIMUM_LENGTH);
    }
}
