<?php

// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

declare(strict_types=1);

namespace LogicTapcraft\Sources\Tests;

use LogicTapcraft\DataSources\Common\{Shelf, ShelvedSource};
use LogicTapcraft\Exceptions\DataSourceException;
use LogicTapcraft\Sources\Tests\CarRecalls\RecordedRecalls;
use LogicTapcraft\Sources\Tests\DrugShortages\RecordedShortages;
use LogicTapcraft\Sources\Tests\KnownExploited\RecordedExploited;
use LogicTapcraft\Sources\Tests\WeatherAlerts\RecordedWeather;
use LogicTapcraft\Testing\DataSource\Support\TestHelpers;
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PHPUnit\Framework\TestCase;
use Psr\SimpleCache\CacheInterface;
use RuntimeException;

/** The adopter's cache fails while a tap reads (Redis is down): the source could not be read, and nothing is ever answered in its place. */
final class BrokenCacheTest extends TestCase
{
    use TestHelpers;

    /** @return iterable<string, array{class-string<ShelvedSource>, string}> */
    public static function sources(): iterable
    {
        yield 'weather' => [RecordedWeather::class, 'TX'];
        yield 'shortages' => [RecordedShortages::class, 'Amoxicillin_Capsule'];
        yield 'recalls' => [RecordedRecalls::class, 'Subaru_Outback_2024'];
        yield 'exploited' => [RecordedExploited::class, 'php@8.5.14'];
    }

    /** @param class-string<ShelvedSource> $source */
    #[Test]
    #[DataProvider('sources')]
    public function aCacheThatFailsIsASourceThatCouldNotBeRead(string $source, string $key): void
    {
        $down = new RuntimeException('Connection refused');
        $cache = self::createStub(CacheInterface::class);
        $cache->method('get')->willThrowException($down);

        $refused = self::thrown(static fn() => new $source(new Shelf($cache))->fetch(['foreign_key' => $key]), DataSourceException::class);

        self::assertSame('fetch_failed', $refused instanceof DataSourceException ? $refused->reason : null);
        self::assertSame($down, $refused?->getPrevious(), 'the cause is kept, for the log');
    }
}
