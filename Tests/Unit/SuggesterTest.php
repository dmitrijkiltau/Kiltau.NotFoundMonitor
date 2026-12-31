<?php

declare(strict_types=1);

namespace Kiltau\NotFoundMonitor\Tests\Unit;

use Kiltau\NotFoundMonitor\Domain\Page;
use Kiltau\NotFoundMonitor\Domain\Suggester;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SuggesterTest extends TestCase
{
    public static function suggestions(): iterable
    {
        yield 'moved' => ['en/about.html', '/en/main-menu/about.html'];
        yield 'moved, old extension' => ['about.asp', '/en/main-menu/about.html'];
        yield 'the closer of two places' => ['en/shop/contact', '/en/shop/support/contact.html'];
        yield 'too different' => ['en/main-menu/abuot-us', null];
        yield 'swapped letters' => ['en/main-menu/abotu', '/en/main-menu/about.html'];
        yield 'small typo' => ['en/privacy-polcy', '/en/legal/privacy-policy.html'];
        yield 'words in another order' => ['en/policy-privacy', '/en/legal/privacy-policy.html'];
        yield 'words of the title' => ['en/our-team-members', '/en/people.html'];
        yield 'nothing alike' => ['en/xyz', null];
        yield 'one common word of many' => ['en/privacy-of-garden-furniture', null];
        yield 'German page' => ['de/kontakt', '/de/hauptmenue/kontakt.html'];
        yield 'German spelling' => ['de/%C3%9Cber-uns', '/de/hauptmenue/ueber-uns.html'];
        yield 'no German page from an English path' => ['en/kontakt', null];
        yield 'language only' => ['de', null];
        yield 'root' => ['', null];
    }

    #[Test]
    #[DataProvider('suggestions')]
    public function aPageIsSuggested(string $path, ?string $expected): void
    {
        $english = [
            new Page([], 'Home', '/'),
            new Page(['main-menu', 'about'], 'About', '/en/main-menu/about.html'),
            new Page(['main-menu', 'contact'], 'Contact', '/en/main-menu/contact.html'),
            new Page(['shop', 'support', 'contact'], 'Contact', '/en/shop/support/contact.html'),
            new Page(['legal', 'privacy-policy'], 'Privacy', '/en/legal/privacy-policy.html'),
            new Page(['people'], 'Our team members', '/en/people.html'),
        ];
        $german = [
            new Page([], 'Start', '/de'),
            new Page(['hauptmenue', 'kontakt'], 'Kontakt', '/de/hauptmenue/kontakt.html'),
            new Page(['hauptmenue', 'ueber-uns'], 'Über uns', '/de/hauptmenue/ueber-uns.html'),
        ];

        [$pages, $segments] = Suggester::inLanguageOf($path, [$english, $german]);

        self::assertSame($expected, Suggester::suggest($segments, $pages)?->uri);
    }
}
