<?php

declare(strict_types=1);

namespace Kiltau\NotFoundMonitor\Tests\Unit;

use Kiltau\NotFoundMonitor\Domain\IgnoreRules;
use Kiltau\NotFoundMonitor\Domain\RedirectRules;
use Kiltau\NotFoundMonitor\Domain\RequestAddress;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RulesTest extends TestCase
{
    public static function paths(): iterable
    {
        yield 'slashes at the ends' => ['/en/about/', 'en/about'];
        yield 'query and fragment' => ['/en/about?mail=a@b.c#top', 'en/about'];
        yield 'root' => ['/', ''];
        yield 'encoded' => ['/de/%C3%BCber', 'de/%C3%BCber'];
        yield 'longest' => ['/' . str_repeat('a', 500), str_repeat('a', 500)];
        yield 'too long' => ['/' . str_repeat('a', 501), null];
    }

    #[Test]
    #[DataProvider('paths')]
    public function pathsAreNormalized(string $path, ?string $expected): void
    {
        self::assertSame($expected, RequestAddress::path($path));
    }

    public static function referrers(): iterable
    {
        yield 'query, fragment and user' => ['https://user:secret@example.com/a?q=x#y', 'https://example.com/a'];
        yield 'port' => ['http://example.com:8080/', 'http://example.com:8080/'];
        yield 'script' => ['javascript:alert(1)', ''];
        yield 'app' => ['android-app://com.example/', ''];
        yield 'no address' => ['nonsense', ''];
        yield 'control character' => ["https://example.com/\n", ''];
        yield 'empty' => ['', ''];
    }

    #[Test]
    #[DataProvider('referrers')]
    public function referrersAreCleaned(string $referrer, string $expected): void
    {
        self::assertSame($expected, RequestAddress::referrer($referrer));
    }

    #[Test]
    public function hostsAreChecked(): void
    {
        self::assertSame('example.com', RequestAddress::host('Example.COM'));
        self::assertNull(RequestAddress::host('<script>'));
        self::assertNull(RequestAddress::host(''));
    }

    public static function ignored(): iterable
    {
        yield ['index.php', true];
        yield ['en/shell.PHP', true];
        yield ['wp-admin/setup', true];
        yield ['blog/wp-includes/x', true];
        yield ['.env', true];
        yield ['app/.env.local', true];
        yield ['.git/config', true];
        yield ['%2Egit/config', true];
        yield ['neos/anything', true];
        yield ['en/neos/anything', false];
        yield ['en/about.html', false];
        yield ['en/environment', false];
        yield ['en/php', false];
    }

    #[Test]
    #[DataProvider('ignored')]
    public function probesAreIgnored(string $path, bool $expected): void
    {
        $rules = new IgnoreRules(['*.php', 'wp-*', '.env*', '.git', 'neos/*']);

        self::assertSame($expected, $rules->matches($path));
    }

    #[Test]
    public function sourcesFollowTheValidationOfTheRedirectHandler(): void
    {
        $pattern = '/^[a-z0-9_\-\/\.%]+$/i';

        self::assertTrue(RedirectRules::isSourceAllowed('en/old_page-2.html', $pattern));
        self::assertFalse(RedirectRules::isSourceAllowed('en/a(1)', $pattern));
        self::assertFalse(RedirectRules::isSourceAllowed('', $pattern));
    }

    public static function targets(): iterable
    {
        yield 'path' => [' /en/about.html ', 'en/about.html'];
        yield 'homepage' => ['/', ''];
        yield 'with query and fragment' => ['en/about?a=1#b', 'en/about?a=1#b'];
        yield 'other site' => ['https://example.com/x', 'https://example.com/x'];
        yield 'nothing' => ['  ', null];
        yield 'script' => ['javascript:alert(1)', null];
        yield 'line break' => ["en/a\r\nSet-Cookie: x", null];
        yield 'itself' => ['/old/', null];
        yield 'itself with query' => ['old?x=1', null];
        yield 'itself as address' => ['http://LOCALHOST/old', null];
        yield 'too long' => [str_repeat('a', 501), null];
    }

    #[Test]
    #[DataProvider('targets')]
    public function targetsAreChecked(string $input, ?string $expected): void
    {
        self::assertSame($expected, RedirectRules::target($input, 'localhost', 'old'));
    }
}
