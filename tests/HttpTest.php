<?php

// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

declare(strict_types=1);

namespace LogicTapcraft\Sources\Tests;

use LogicTapcraft\Sources\Http;
use LogicTapcraft\Sources\HttpGet;
use LogicTapcraft\Testing\DataSource\Support\TestHelpers;
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * LogicTapcraft\Sources\Http, the one file that reaches the network: it asks over HTTPS alone. Each address here is refused by
 * curl before any connection is opened, so no test reaches a network. What it makes of an
 * answer is HttpAnswerTest's.
 */
final class HttpTest extends TestCase
{
    use TestHelpers;

    /** @return iterable<string, array{string}> */
    public static function notHttps(): iterable
    {
        yield 'plain http' => ['http://example.invalid/alerts'];
        yield 'a file on this machine' => ['file:///etc/hostname'];
        yield 'ftp' => ['ftp://example.invalid/catalog.json'];
    }

    /** Every feed asks an HttpGet: Http is the one that reaches the network, and any other is the adopter's to give. */
    #[Test]
    public function itIsTheHttpGetEveryFeedAsks(): void
    {
        self::assertInstanceOf(HttpGet::class, new Http());
        foreach (glob(__DIR__ . '/../src/*/*Feed.php') ?: [] as $feed) {
            self::assertMatchesRegularExpression('/private readonly HttpGet \$http = new Http\(\)/', (string) file_get_contents($feed), basename($feed));
        }
    }

    #[Test]
    #[DataProvider('notHttps')]
    public function anAddressThatIsNotHttpsIsRefusedBeforeAnythingIsAsked(string $url): void
    {
        $refused = self::thrown(static fn() => (new Http())->get($url, [], 1), RuntimeException::class);

        self::assertInstanceOf(RuntimeException::class, $refused);
        self::assertMatchesRegularExpression('/^The request failed: .*[Pp]rotocol/', $refused->getMessage(), 'refused for its protocol, never for want of a network');
    }
}
