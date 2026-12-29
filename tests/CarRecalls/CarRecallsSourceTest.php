<?php

// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

declare(strict_types=1);

namespace LogicTapcraft\Sources\Tests\CarRecalls;

use InvalidArgumentException;
use LogicTapcraft\DataSources\Common\{Breaker, Feed, Refresher, Shelf, ShelvedSource};
use LogicTapcraft\DataSources\MemoryCache;
use LogicTapcraft\Exceptions\DataSourceException;
use LogicTapcraft\Sources\CarRecalls\CarRecallsSource;
use LogicTapcraft\Testing\DataSource\ShelvedSourceContractTestCase;
use LogicTapcraft\Testing\DataSource\Support\TestHelpers;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;

/** The cars an adopter names, as rules read them; their life in the cache; and the data source contract. */
final class CarRecallsSourceTest extends ShelvedSourceContractTestCase
{
    use TestHelpers;

    private const int NOW = 1_797_440_400;

    #[Test]
    public function eachCarIsThereByItsKeyRecalledOrNot(): void
    {
        $shelf = new Shelf($cache = new MemoryCache());
        $source = new RecordedRecalls($shelf);
        (new Refresher($shelf, new Breaker($cache), new NullLogger()))->refresh($source, RecordedRecalls::feed());
        $recalls = $source->fetch(['foreign_key' => 'Toyota_bZ4X_2023,Subaru_Outback_2024']);

        self::assertSame(['updated_at', 'is_stale', 'Toyota_bZ4X_2023', 'Subaru_Outback_2024'], array_keys($recalls));
        self::assertSame(['all' => 4, 'do_not_drive' => 1, 'park_outside' => 0], $recalls['Toyota_bZ4X_2023']);
        self::assertSame(['all' => 0, 'do_not_drive' => 0, 'park_outside' => 0], $recalls['Subaru_Outback_2024']);
    }

    #[Test]
    public function aKeyIsTheMakeModelAndYearWithAnUnderscoreForAnyMark(): void
    {
        self::assertSame(['Ford_F_150_2021', 'Mercedes_Benz_GLC_300_2022', 'Land_Rover_Range_Rover_2020'],
            array_map(RecordedRecalls::keyOf(...), ['Ford | F-150 | 2021', 'Mercedes-Benz | GLC 300 | 2022', 'Land Rover | Range Rover | 2020']));
    }

    /** Two cars refreshed a day apart: the answer is as old as the older, and stale when either is. */
    #[Test]
    public function aCopyIsFreshForADayAndGoneAtThree(): void
    {
        $now = self::NOW;
        $clock = static function () use (&$now): int {
            return $now;
        };
        $shelf = new Shelf(new MemoryCache($clock), $clock);
        $source = new RecordedRecalls($shelf);
        $counts = ['all' => 0, 'do_not_drive' => 0, 'park_outside' => 0];
        $shelf->put('recalls', 'Toyota | bZ4X | 2023', $counts, $source->tuning());
        $now += 86399;
        $shelf->put('recalls', 'Subaru | Outback | 2024', $counts, $source->tuning());
        $both = ['foreign_key' => 'Subaru_Outback_2024,Toyota_bZ4X_2023'];

        self::assertSame([gmdate('Y-m-d H:i:s', self::NOW), false], array_values(array_slice($source->fetch($both), 0, 2)));
        $now++;
        self::assertTrue($source->fetch($both)['is_stale']);
        self::assertFalse($source->fetch(['foreign_key' => 'Subaru_Outback_2024'])['is_stale']);
        $now = self::NOW + 259200;
        $refused = self::thrown(static fn() => $source->fetch($both), DataSourceException::class);
        self::assertSame('fetch_failed', $refused instanceof DataSourceException ? $refused->reason : null);
    }

    #[Test]
    public function itsConstantsAreTheAdoptersToSet(): void
    {
        $slower = new class (new Shelf(new MemoryCache())) extends CarRecallsSource {
            public const array CARS = ['Ford | F-150 | 2021'];
            public const int KEEP_FOR = 604800;
        };

        self::assertSame([['Ford | F-150 | 2021'], 86400, 604800], [$slower->keys(), $slower->tuning()->freshFor, $slower->tuning()->keepFor]);
    }

    /** A car given where it is made is read as one in CARS is, with no class of the adopter's; it goes before the constant. */
    #[Test]
    public function itsCarsAreGivenAsValuesToo(): void
    {
        $shelf = new Shelf(new MemoryCache());
        $source = new CarRecallsSource($shelf, cars: ['Ford | F-150 | 2021']);
        $shelf->put('recalls', 'Ford | F-150 | 2021', ['all' => 7], $source->tuning());

        self::assertSame([['Ford | F-150 | 2021'], 'Ford_F_150_2021'], [$source->keys(), $source->sampleKey()]);
        self::assertSame(['all' => 7], $source->fetch(['foreign_key' => 'Ford_F_150_2021'])['Ford_F_150_2021']);
        self::assertSame(['Ford | F-150 | 2021'], (new RecordedRecalls($shelf, cars: ['Ford | F-150 | 2021']))->keys());
    }

    #[Test]
    public function carsGivenWrongAreRefusedAndTheMessageSaysWhere(): void
    {
        $shelf = new Shelf(new MemoryCache());
        $given = 'the cars given to ' . CarRecallsSource::class;
        foreach ([[[], "Name at least one car in $given."], [[7], 'Name a car by its make, model and year, such as "Ford | F-150 | 2021": 7 is not one.'],
            [['Ford | F-150 | 2021', 'Ford | F 150 | 2021'], "Two cars in $given are both Ford_F_150_2021 to a rule."]] as [$cars, $message]) {
            self::assertSame($message, self::thrown(static fn() => new CarRecallsSource($shelf, cars: $cars), InvalidArgumentException::class)?->getMessage());
        }
        self::assertSame('Name at least one car in ' . CarRecallsSource::class . '::CARS.', self::thrown(static fn() => new CarRecallsSource($shelf), InvalidArgumentException::class)?->getMessage());
    }

    #[Test]
    public function aSourceThatNamesNoCarNotOneOrTwoAlikeIsRefused(): void
    {
        $shelf = new Shelf(new MemoryCache());
        $make = [
            static fn() => new class ($shelf) extends CarRecallsSource {
            },
            static fn() => new class ($shelf) extends CarRecallsSource {
                public const array CARS = ['Ford | F-150'];
            },
            static fn() => new class ($shelf) extends CarRecallsSource {
                public const array CARS = ['Ford | F-150 | 2021', 'Ford | F 150 | 2021'];
            },
        ];
        foreach ($make as $source) {
            self::assertInstanceOf(InvalidArgumentException::class, self::thrown($source));
        }
    }

    protected function shelvedSource(Shelf $shelf): ShelvedSource
    {
        return new RecordedRecalls($shelf);
    }

    protected function feed(): Feed
    {
        return RecordedRecalls::feed();
    }

    protected function answeredCriteria(): array
    {
        return ['foreign_key' => 'Toyota_bZ4X_2023'];
    }

    protected function otherAnsweredCriteria(): array
    {
        return ['foreign_key' => 'Subaru_Outback_2024'];
    }

    protected function noRecordCriteria(): array
    {
        return ['foreign_key' => 'Ford_F_150_2021'];
    }

    protected function refusedCriteria(): array
    {
        return ['foreign_key' => '../Ford'];
    }
}
