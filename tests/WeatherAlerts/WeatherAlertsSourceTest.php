<?php

// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

declare(strict_types=1);

namespace LogicTapcraft\Sources\Tests\WeatherAlerts;

use InvalidArgumentException;
use LogicTapcraft\DataSources\Common\{Breaker, Feed, Refresher, Shelf, ShelvedSource};
use LogicTapcraft\DataSources\MemoryCache;
use LogicTapcraft\Exceptions\DataSourceException;
use LogicTapcraft\Sources\HttpGet;
use LogicTapcraft\Sources\WeatherAlerts\{WeatherAlertsFeed, WeatherAlertsSource};
use LogicTapcraft\Testing\DataSource\ShelvedSourceContractTestCase;
use LogicTapcraft\Testing\DataSource\Support\TestHelpers;
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use Psr\Log\NullLogger;

/** A state keyed by county, as rules read it; its life in the cache; and the data source contract. */
final class WeatherAlertsSourceTest extends ShelvedSourceContractTestCase
{
    use TestHelpers;

    private const int NOW = 1_797_440_400;

    /** Three alerts in Texas and none in Oklahoma, kept at NOW, read at $now. */
    private static function standing(int $now = self::NOW): RecordedWeather
    {
        $alert = static fn(string $event, string $severity, int $hours, array $counties): array => ['event' => $event, 'severity' => $severity, 'starts' => null,
            'ends' => gmdate('Y-m-d\TH:i:sP', self::NOW + $hours * 3600), 'counties' => $counties];
        $shelf = new Shelf(new MemoryCache(static fn(): int => self::NOW), static fn(): int => self::NOW);
        $source = new RecordedWeather($shelf, static fn(): int => $now);
        $shelf->put('weather', 'TX', ['counties' => ['48201' => 'Harris', '48283' => 'La_Salle', '48453' => 'Travis'], 'alerts' => [
            $alert('Wind Advisory', 'Moderate', 5, [48453, 48201]), $alert('Flood Warning', 'Severe', 1, [48453]), $alert('Freeze Watch', 'Extreme', 8, [48283]),
        ]], $source->tuning());
        $shelf->put('weather', 'OK', ['counties' => ['40025' => 'Cimarron'], 'alerts' => []], $source->tuning());
        return $source;
    }

    /** What is not 0, of a state or a county. */
    private static function counts(array $place): array
    {
        return array_filter($place, static fn(mixed $count): bool => is_int($count) && $count > 0);
    }

    #[Test]
    public function aStateIsCountedAndSoIsEachOfItsCounties(): void
    {
        $texas = self::standing()->fetch(['foreign_key' => 'TX'])['TX'];

        self::assertSame(['alerts' => 3, 'severe' => 2, 'mild' => 1, 'winter' => 1, 'wind' => 1, 'flood' => 1], self::counts($texas));
        self::assertSame(['alerts' => 2, 'severe' => 1, 'mild' => 1, 'wind' => 1, 'flood' => 1], self::counts($texas['Travis']));
        self::assertSame(['alerts' => 1, 'mild' => 1, 'wind' => 1], self::counts($texas['Harris']));
        self::assertSame(['alerts' => 1, 'severe' => 1, 'winter' => 1], self::counts($texas['La_Salle']));
    }

    /** @return iterable<string, array{string, list<string>}> an event as the weather service names it, and the kinds it is */
    public static function events(): iterable
    {
        yield 'winter' => ['Winter Storm Warning', ['winter']];
        yield 'winter, by the cold' => ['Extreme Cold Warning', ['winter']];
        yield 'winter, by the blizzard' => ['Blizzard Warning', ['winter']];
        yield 'wind' => ['High Wind Warning', ['wind']];
        yield 'thunderstorm' => ['Severe Thunderstorm Warning', ['thunderstorm']];
        yield 'tornado' => ['Tornado Warning', ['tornado']];
        yield 'flood' => ['Flash Flood Warning', ['flood']];
        yield 'flood, by the sea, in a storm' => ['Storm Surge Warning', ['flood']];
        yield 'tropical' => ['Tropical Storm Warning', ['tropical']];
        yield 'tropical, by its other name' => ['Hurricane Warning', ['tropical']];
        yield 'fog' => ['Dense Fog Advisory', ['fog']];
        yield 'heat' => ['Heat Advisory', ['heat']];
        yield 'fire' => ['Red Flag Warning', ['fire']];
        yield 'two at once' => ['Hurricane Force Wind Warning', ['wind', 'tropical']];
        yield 'none of them' => ['Air Quality Alert', []];
    }

    /** Each kind is counted by the service's own words, and no other kind with it. */
    #[Test]
    #[DataProvider('events')]
    public function anEventIsCountedAsItsKindsAndNoOther(string $event, array $kinds): void
    {
        $clock = static fn(): int => self::NOW;
        $shelf = new Shelf(new MemoryCache($clock), $clock);
        $source = new RecordedWeather($shelf, $clock);
        $shelf->put('weather', 'TX', ['counties' => ['48453' => 'Travis'], 'alerts' => [
            ['event' => $event, 'severity' => 'Severe', 'starts' => null, 'ends' => null, 'counties' => [48453]],
        ]], $source->tuning());

        self::assertSame(['alerts' => 1, 'severe' => 1] + array_fill_keys($kinds, 1), self::counts($source->fetch(['foreign_key' => 'TX'])['TX']['Travis']));
    }

    /** 0, never missing: a rule on a quiet county decides. */
    #[Test]
    public function aQuietPlaceHasEveryCountAtZero(): void
    {
        $oklahoma = self::standing()->fetch(['foreign_key' => 'OK'])['OK'];
        $texas = self::standing()->fetch(['foreign_key' => 'TX'])['TX'];

        self::assertSame(array_keys($texas['Travis']), array_keys($oklahoma['Cimarron']));
        self::assertSame([0], array_values(array_unique($oklahoma['Cimarron'])));
        self::assertSame(0, $oklahoma['alerts']);
    }

    #[Test]
    public function oneTapMayAskForSeveralStates(): void
    {
        $weather = self::standing()->fetch(['foreign_key' => 'TX,OK']);

        self::assertSame(['updated_at', 'is_stale', 'TX', 'OK'], array_keys($weather));
        self::assertSame('no_record', self::reason(static fn() => self::standing()->fetch(['foreign_key' => 'TX,OH'])));
    }

    /** A week's real alerts: the counties named are there, the others of Texas's 254 are not, and the state counts them all. */
    #[Test]
    public function theCountiesNamedAreThereFromTheServicesOwnAnswers(): void
    {
        $now = (int) strtotime('2026-12-16T12:00:00-06:00');
        $cache = new MemoryCache(static fn(): int => $now);
        $shelf = new Shelf($cache, static fn(): int => $now);
        $source = new RecordedWeather($shelf, static fn(): int => $now);
        (new Refresher($shelf, new Breaker($cache), new NullLogger()))->refresh($source, RecordedWeather::feed());

        $texas = $source->fetch(['foreign_key' => 'TX'])['TX'];
        $counties = array_filter($texas, is_array(...));
        self::assertSame(['Childress', 'Harris', 'Hays', 'La_Salle', 'Travis', 'Williamson'], array_keys($counties));
        self::assertArrayNotHasKey('Dallas', $texas, 'a county not named is not read');
        self::assertGreaterThan(0, $texas['Childress']['severe']);
        self::assertSame([0, 0], [$texas['Travis']['alerts'], $texas['Harris']['alerts']]);
        self::assertLessThanOrEqual($texas['alerts'], max(array_column($counties, 'alerts')));
    }

    /** An alert that gave no end is kept with its message's expiry: past it, a copy that can't be refreshed can't confirm it, and says it is old. */
    #[Test]
    public function anAlertACopyCanNoLongerConfirmIsNotReportedAndTheCopySaysItIsOld(): void
    {
        $now = self::NOW;
        $clock = static function () use (&$now): int {
            return $now;
        };
        $shelf = new Shelf(new MemoryCache($clock), $clock);
        $source = new RecordedWeather($shelf, $clock);
        $feed = new WeatherAlertsFeed('Test', new class (gmdate('Y-m-d\TH:i:sP', self::NOW + 1800)) implements HttpGet {
            public function __construct(private readonly string $expires)
            {
            }

            public function get(string $url, array $headers, int $timeout): string
            {
                return str_contains($url, 'zones?')
                    ? '{"features": [{"properties": {"id": "TXC453", "name": "Travis"}}]}'
                    : (string) json_encode(['features' => [['properties' => ['id' => 'a', 'event' => 'Hurricane Warning', 'status' => 'Actual', 'severity' => 'Extreme',
                        'ends' => null, 'expires' => $this->expires, 'geocode' => ['SAME' => ['048453']]]]]]);
            }
        });
        $shelf->put('weather', 'TX', $feed->download('TX', 5), $source->tuning());
        $read = static function () use ($source): array {
            $weather = $source->fetch(['foreign_key' => 'TX']);
            return [$weather['is_stale'], $weather['TX']['Travis']['severe']];
        };

        self::assertSame([false, 1], $read());
        $now = self::NOW + 1740;
        self::assertSame([true, 1], $read(), 'old, and its message still stands');
        $now = self::NOW + 1860;
        self::assertSame([true, 0], $read(), 'its message has expired, and no newer one could be had');
    }

    /** Pulled, kept two hours in the cache, deleted, pulled again: each step as the rules see it. */
    #[Test]
    public function itsCopyIsKeptTwoHoursCanBeDeletedAndIsRefreshed(): void
    {
        $now = self::NOW;
        $clock = static function () use (&$now): int {
            return $now;
        };
        $cache = new MemoryCache($clock);
        $shelf = new Shelf($cache, $clock);
        $source = new RecordedWeather($shelf, $clock);
        $refresh = static fn(): array => (new Refresher($shelf, new Breaker($cache, $clock), new NullLogger()))->refresh($source, RecordedWeather::feed());
        $read = static function () use ($source): string {
            try {
                $weather = $source->fetch(['foreign_key' => 'TX']);
            } catch (DataSourceException $e) {
                return $e->reason;
            }
            return $weather['updated_at'] . ($weather['is_stale'] ? ' stale' : ' fresh');
        };
        $key = Shelf::cacheKey('shelf', 'weather', 'TX');

        self::assertSame('fetch_failed', $read(), 'nothing pulled yet');
        self::assertSame(['TX' => 'refreshed', 'OK' => 'refreshed'], $refresh());
        $first = gmdate('Y-m-d H:i:s', self::NOW);
        self::assertSame("$first fresh", $read());

        $now = self::NOW + 599;
        self::assertSame("$first fresh", $read(), 'fresh for ten minutes');
        $now = self::NOW + 600;
        self::assertSame("$first stale", $read());
        $now = self::NOW + 7199;
        self::assertSame([true, "$first stale"], [$cache->has($key), $read()], 'kept two hours');
        $now = self::NOW + 7200;
        self::assertSame([false, 'fetch_failed'], [$cache->has($key), $read()], 'and the cache itself lets it go');

        $refresh();
        $second = gmdate('Y-m-d H:i:s', self::NOW + 7200);
        self::assertSame("$second fresh", $read());
        self::assertTrue($shelf->forget('weather', 'TX'));
        self::assertSame([false, 'fetch_failed'], [$cache->has($key), $read()], 'deleted on request');

        $now = self::NOW + 7260;
        self::assertSame(['TX' => 'refreshed', 'OK' => 'refreshed'], $refresh());
        self::assertSame(gmdate('Y-m-d H:i:s', self::NOW + 7260) . ' fresh', $read(), 'and pulled again');
    }

    /** A refresh over a copy still there replaces it, and its two hours start again. */
    #[Test]
    public function aRefreshReplacesTheCopyAndStartsItsTimeAgain(): void
    {
        $now = self::NOW;
        $clock = static function () use (&$now): int {
            return $now;
        };
        $cache = new MemoryCache($clock);
        $shelf = new Shelf($cache, $clock);
        $source = new RecordedWeather($shelf, $clock);
        $refresher = new Refresher($shelf, new Breaker($cache, $clock), new NullLogger());
        $refresher->refresh($source, RecordedWeather::feed());
        $now += 300;
        $refresher->refresh($source, RecordedWeather::feed());
        $now += 7199;

        self::assertSame(gmdate('Y-m-d H:i:s', self::NOW + 300), $source->fetch(['foreign_key' => 'TX'])['updated_at']);
    }

    /** A county named that the service does not list is left out: a rule on it drops out, never reads as quiet. */
    #[Test]
    public function aCountyTheServiceDoesNotListIsLeftOut(): void
    {
        $shelf = new Shelf(new MemoryCache(static fn(): int => self::NOW), static fn(): int => self::NOW);
        $source = new class ($shelf, static fn(): int => self::NOW) extends WeatherAlertsSource {
            public const array COUNTIES = ['TX' => ['Travis', 'Travs']];
        };
        $shelf->put('weather', 'TX', ['counties' => ['48201' => 'Harris', '48453' => 'Travis'], 'alerts' => [
            ['event' => 'Wind Advisory', 'severity' => 'Moderate', 'starts' => null, 'ends' => null, 'counties' => [48201]],
        ]], $source->tuning());
        $texas = $source->fetch(['foreign_key' => 'TX'])['TX'];

        self::assertSame(['Travis'], array_keys(array_filter($texas, is_array(...))));
        self::assertSame([0, 1], [$texas['Travis']['alerts'], $texas['alerts']], 'an alert outside the counties named still counts for the state');
    }

    #[Test]
    public function anAlertThatEndedSinceItWasKeptIsNotCounted(): void
    {
        self::assertSame(['alerts' => 1, 'mild' => 1, 'wind' => 1], self::counts(self::standing(self::NOW + 3600)->fetch(['foreign_key' => 'TX'])['TX']['Travis']));
    }

    /** @return array<string, mixed> Travis's counts $after seconds past NOW, of one alert that starts an hour past it, or names no start */
    private static function travis(int $after, bool $starts = true): array
    {
        $shelf = new Shelf(new MemoryCache(static fn(): int => self::NOW), static fn(): int => self::NOW);
        $source = new RecordedWeather($shelf, static fn(): int => self::NOW + $after);
        $at = static fn(int $hours): string => (new \DateTimeImmutable('@' . (self::NOW + $hours * 3600)))->setTimezone(new \DateTimeZone('-06:00'))->format('c');
        $shelf->put('weather', 'TX', ['counties' => ['48453' => 'Travis'], 'alerts' => [
            ['event' => 'Winter Storm Warning', 'severity' => 'Severe', 'starts' => $starts ? $at(1) : null, 'ends' => $at(2), 'counties' => [48453]],
        ]], $source->tuning());
        return self::counts($source->fetch(['foreign_key' => 'TX'])['TX']['Travis']);
    }

    /** One copy on the Shelf, read as time goes by: the alert counts from its very start, with no refresh between, until its end; before that it is upcoming alone. */
    #[Test]
    public function anAlertIsUpcomingThenCountsFromItsStartToItsEnd(): void
    {
        $coming = ['upcoming' => 1];
        $storm = ['alerts' => 1, 'severe' => 1, 'winter' => 1];

        self::assertSame([$coming, $coming, $storm, $storm, []], array_map(self::travis(...), [0, 3599, 3600, 7199, 7200]));
    }

    #[Test]
    public function anAlertThatNamesNoStartCountsAtOnce(): void
    {
        self::assertSame(1, self::travis(0, starts: false)['alerts']);
    }

    /** An adopter changes a constant, and nothing else. */
    #[Test]
    public function itsConstantsAreTheAdoptersToSet(): void
    {
        $slower = new class (new Shelf(new MemoryCache())) extends WeatherAlertsSource {
            public const array COUNTIES = ['OH' => ['Franklin']];
            public const int KEEP_FOR = 10800;
        };

        self::assertSame([['OH'], 600, 10800], [$slower->keys(), $slower->tuning()->freshFor, $slower->tuning()->keepFor]);
        self::assertSame(7200, self::standing()->tuning()->keepFor);
    }

    /** A county given where it is made is read as one in COUNTIES is, with no class of the adopter's; it goes before the constant. */
    #[Test]
    public function itsCountiesAreGivenAsValuesToo(): void
    {
        $shelf = new Shelf(new MemoryCache(static fn(): int => self::NOW), static fn(): int => self::NOW);
        $source = new WeatherAlertsSource($shelf, static fn(): int => self::NOW, counties: ['OK' => ['Tulsa'], 'TX' => ['Travis']]);
        $shelf->put('weather', 'TX', ['counties' => ['48201' => 'Harris', '48453' => 'Travis'], 'alerts' => []], $source->tuning());

        self::assertSame([['OK', 'TX'], 'OK,TX'], [$source->keys(), $source->sampleKey()]);
        self::assertSame(['Travis'], array_keys(array_filter($source->fetch(['foreign_key' => 'TX'])['TX'], is_array(...))));
        self::assertSame(['OK'], (new RecordedWeather($shelf, counties: ['OK' => ['Tulsa']]))->keys());
    }

    #[Test]
    public function countiesGivenWrongAreRefusedAndTheMessageSaysWhere(): void
    {
        $shelf = new Shelf(new MemoryCache());
        $given = 'Name at least one county in at least one state in the counties given to ' . WeatherAlertsSource::class . ", such as ['TX' => ['Travis']].";
        foreach ([[[], $given], [['TX' => []], "$given TX names none."], [['TX' => 'Travis'], "$given TX names none."],
            [['Travis'], 'Name a US state by its postal code, such as "TX": 0 is not one.'],
            [['TX' => [7]], 'Name a county as the weather service names it, _ for a space or a mark, such as "La_Salle": 7 in TX is not one.']] as [$counties, $message]) {
            self::assertSame($message, self::thrown(static fn() => new WeatherAlertsSource($shelf, counties: $counties), InvalidArgumentException::class)?->getMessage());
        }
        self::assertStringContainsString(WeatherAlertsSource::class . '::COUNTIES', (string) self::thrown(static fn() => new WeatherAlertsSource($shelf), InvalidArgumentException::class)?->getMessage());
    }

    #[Test]
    public function aSourceThatNamesNoCountyInAStateIsRefused(): void
    {
        $shelf = new Shelf(new MemoryCache());
        $make = [
            'nothing named' => static fn() => new class ($shelf) extends WeatherAlertsSource {
            },
            'a state alone' => static fn() => new class ($shelf) extends WeatherAlertsSource {
                public const array COUNTIES = ['TX'];
            },
            'a state with no county' => static fn() => new class ($shelf) extends WeatherAlertsSource {
                public const array COUNTIES = ['TX' => []];
            },
            'not a state' => static fn() => new class ($shelf) extends WeatherAlertsSource {
                public const array COUNTIES = ['Texas' => ['Travis']];
            },
            'a county as one word' => static fn() => new class ($shelf) extends WeatherAlertsSource {
                public const array COUNTIES = ['TX' => 'Travis'];
            },
            'a county keyed' => static fn() => new class ($shelf) extends WeatherAlertsSource {
                public const array COUNTIES = ['TX' => ['a' => 'Travis']];
            },
            'a county with a space' => static fn() => new class ($shelf) extends WeatherAlertsSource {
                public const array COUNTIES = ['TX' => ['La Salle']];
            },
        ];
        foreach ($make as $what => $source) {
            self::assertInstanceOf(InvalidArgumentException::class, self::thrown($source), $what);
        }
    }

    private static function reason(callable $ask): ?string
    {
        $refused = self::thrown($ask, DataSourceException::class);
        return $refused instanceof DataSourceException ? $refused->reason : null;
    }

    protected function shelvedSource(Shelf $shelf): ShelvedSource
    {
        return new RecordedWeather($shelf);
    }

    protected function feed(): Feed
    {
        return RecordedWeather::feed();
    }

    protected function answeredCriteria(): array
    {
        return ['foreign_key' => 'TX'];
    }

    protected function otherAnsweredCriteria(): array
    {
        return ['foreign_key' => 'OK'];
    }

    protected function noRecordCriteria(): array
    {
        return ['foreign_key' => 'OH'];
    }

    protected function refusedCriteria(): array
    {
        return ['foreign_key' => '../TX'];
    }
}
