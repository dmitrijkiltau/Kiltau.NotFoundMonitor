<?php

declare(strict_types=1);

namespace Kiltau\NotFoundMonitor\Domain;

/**
 * Finds the page a path most likely meant
 */
final class Suggester
{
    /** how alike two last segments have to be, from 0 to 1 */
    private const float MINIMUM_SIMILARITY = 0.75;

    /** how many of their words two pages have to share, from 0 to 1 */
    private const float MINIMUM_SHARED_WORDS = 0.6;

    private const int MINIMUM_WORD_LENGTH = 3;

    /**
     * The pages of the language the path is in, and the rest of the path. The language is the one whose
     * addresses begin with the first segment of the path.
     *
     * @param list<list<Page>> $languages the pages of every language, the default language first
     * @return array{list<Page>, list<string>}
     */
    public static function inLanguageOf(string $path, array $languages): array
    {
        $segments = self::segments($path);
        foreach ($languages as $pages) {
            $prefix = self::prefix($pages);
            if ($prefix !== null && ($segments[0] ?? null) === $prefix) {
                return [$pages, array_slice($segments, 1)];
            }
        }
        return [$languages[0] ?? [], $segments];
    }

    /**
     * The segments of a path, without the file extension
     *
     * @return list<string>
     */
    public static function segments(string $path): array
    {
        $segments = array_values(array_filter(
            explode('/', rawurldecode($path)),
            static fn (string $segment) => $segment !== ''
        ));
        if ($segments !== []) {
            $last = array_key_last($segments);
            $segments[$last] = preg_replace('/(?<=.)\.[a-z0-9]{1,5}$/i', '', $segments[$last]);
        }
        return array_map(self::simplify(...), $segments);
    }

    /**
     * The first rule with a result wins: the same last segment in another place, a last segment that differs
     * only slightly, most words in common.
     *
     * @param list<string> $segments of the requested path, without the language
     * @param list<Page> $pages
     */
    public static function suggest(array $segments, array $pages): ?Page
    {
        $last = $segments === [] ? '' : $segments[array_key_last($segments)];
        if ($last === '') {
            return null;
        }
        // the homepage has no segment to compare
        $pages = array_values(array_filter($pages, static fn (Page $page) => $page->segments !== []));

        return self::best(
            $pages,
            static fn (Page $page) => self::lastSegment($page) === $last
                // among equals, the one with the most similar place
                ? 1 + count(array_intersect($segments, array_map(self::simplify(...), $page->segments)))
                : 0,
            1,
        ) ?? self::best(
            $pages,
            static fn (Page $page) => self::similarity($last, self::lastSegment($page)),
            self::MINIMUM_SIMILARITY,
        ) ?? self::best(
            $pages,
            static fn (Page $page) => max(
                self::sharedWords($last, self::lastSegment($page)),
                self::sharedWords($last, self::simplify($page->title)),
            ),
            self::MINIMUM_SHARED_WORDS,
        );
    }

    /**
     * @param list<Page> $pages
     * @param callable(Page): (int|float) $score
     */
    private static function best(array $pages, callable $score, int|float $minimum): ?Page
    {
        $best = null;
        $bestScore = 0;
        foreach ($pages as $page) {
            $current = $score($page);
            if ($current >= $minimum && $current > $bestScore) {
                $best = $page;
                $bestScore = $current;
            }
        }
        return $best;
    }

    /**
     * The segment all addresses of a language begin with, such as "de"
     *
     * @param list<Page> $pages
     */
    private static function prefix(array $pages): ?string
    {
        $prefix = null;
        foreach ($pages as $page) {
            // the homepage of the default language is "/", whole addresses belong to other hosts
            if ($page->segments === [] || str_contains($page->uri, '://')) {
                continue;
            }
            $first = explode('/', ltrim($page->uri, '/'))[0];
            if ($first === $page->segments[0] || ($prefix !== null && $first !== $prefix)) {
                return null;
            }
            $prefix = $first;
        }
        return $prefix;
    }

    private static function lastSegment(Page $page): string
    {
        return self::simplify($page->segments[array_key_last($page->segments)]);
    }

    /**
     * Lower case, with the spelling of URI path segments, so that "Über uns" equals "ueber-uns"
     */
    private static function simplify(string $text): string
    {
        $text = strtr(mb_strtolower(mb_scrub($text)), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
        return trim((string)preg_replace('/[^\p{L}\p{N}]+/u', '-', $text), '-');
    }

    private static function similarity(string $first, string $second): float
    {
        $length = max(strlen($first), strlen($second));
        // levenshtein() accepts no more than 255 bytes
        if ($length === 0 || $length > 255) {
            return 0;
        }
        // levenshtein() counts two swapped letters twice, although it is one slip of the fingers
        $distance = self::isSwap($first, $second) ? 1 : levenshtein($first, $second);
        return 1 - $distance / $length;
    }

    /**
     * Whether only two neighbouring letters are in the wrong order
     */
    private static function isSwap(string $first, string $second): bool
    {
        // the bytes that differ are zero where the texts are equal
        $difference = $first ^ $second;
        $start = strspn($difference, "\0");
        return strlen($first) === strlen($second)
            && $start + 1 < strlen($first)
            && $first[$start] === $second[$start + 1]
            && $first[$start + 1] === $second[$start]
            && substr($first, $start + 2) === substr($second, $start + 2);
    }

    /**
     * Twice the common words by all words of both
     */
    private static function sharedWords(string $first, string $second): float
    {
        $first = self::words($first);
        $second = self::words($second);
        if ($first === [] || $second === []) {
            return 0;
        }
        return 2 * count(array_intersect($first, $second)) / (count($first) + count($second));
    }

    /**
     * @return list<string> without the short ones, such as "of" or "im"
     */
    private static function words(string $text): array
    {
        return array_values(array_unique(array_filter(
            explode('-', $text),
            static fn (string $word) => mb_strlen($word) >= self::MINIMUM_WORD_LENGTH
        )));
    }
}
